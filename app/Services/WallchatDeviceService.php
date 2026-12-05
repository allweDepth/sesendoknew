<?php

final class WallchatDeviceService
{
    public function __construct(private DB $db)
    {
    }

    public function account(int $id, bool $lock = false): ?array
    {
        return $this->db->query(
            'SELECT id,message_public_key,private_messages_enabled,message_device_epoch,
                    message_trusted_key,message_trusted_epoch,message_epoch_counter,message_secondary_key,message_secondary_epoch
             FROM user_sesendok_biila WHERE id=? AND disable=0 AND disable_login=0' . ($lock ? ' FOR UPDATE' : ''), [$id]
        )->fetch() ?: null;
    }

    public function verifiedEpoch(array $account): ?int
    {
        $proof = $_SESSION['wallchat_device'] ?? [];
        if (($proof[0] ?? null) !== (int)$account['id']) return null;
        $epoch = $proof[1] ?? null;
        return $epoch === (int)$account['message_device_epoch']
            || ($account['message_trusted_epoch'] !== null && $epoch === (int)$account['message_trusted_epoch'])
            ? $epoch : null;
    }

    public function isTrusted(array $account): bool
    {
        return $account['message_trusted_epoch'] !== null
            && $this->verifiedEpoch($account) === (int)$account['message_trusted_epoch'];
    }

    public function verified(array $account): bool
    {
        return (bool)$account['private_messages_enabled'] && $this->verifiedEpoch($account) !== null;
    }

    public static function matchEpochs(DB $db, array $ids, $epochs, bool $lock = false): bool
    {
        if (!is_array($epochs) || count($epochs) !== count($ids)) return false;
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $accounts = $db->query(
            "SELECT id,message_device_epoch FROM user_sesendok_biila WHERE id IN ($placeholders)
             AND disable=0 AND disable_login=0 AND private_messages_enabled=1
             AND message_public_key IS NOT NULL AND message_public_key<>'' ORDER BY id" . ($lock ? ' FOR UPDATE' : ''),
            $ids
        )->fetchAll();
        if (count($accounts) !== count($ids)) return false;
        foreach ($accounts as $account) {
            if (($epochs[$account['id']] ?? null) !== (int)$account['message_device_epoch']) return false;
        }
        return true;
    }

    public static function publicKey($input): array
    {
        $key = is_string($input) && strlen($input) < 2048 ? json_decode($input, true) : null;
        if (($key['kty'] ?? '') !== 'RSA' || ($key['e'] ?? '') !== 'AQAB'
            || !is_string($key['n'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{512}$/D', $key['n'])) {
            throw new InvalidArgumentException('Kunci perangkat tidak valid');
        }
        $binary = base64_decode(strtr($key['n'], '-_', '+/'), true);
        if ($binary === false || strlen($binary) !== 384 || ord($binary[0]) < 128 || !(ord($binary[383]) & 1)) {
            throw new InvalidArgumentException('Kunci perangkat tidak valid');
        }
        return ['kty' => 'RSA', 'n' => $key['n'], 'e' => 'AQAB'];
    }

    public function challenge(int $user, array $key): ?string
    {
        $encoded = json_encode($key);
        $this->db->query(
            "UPDATE user_sesendok_biila SET message_public_key=?, message_trusted_key=?, message_trusted_epoch=message_device_epoch
             WHERE id=? AND disable=0 AND disable_login=0 AND private_messages_enabled=1
             AND (message_public_key IS NULL OR message_public_key='')",
            [$encoded, $encoded, $user]
        );
        $account = $this->account($user);
        if (!$account) return null;
        $epoch = null;
        foreach (['message_device_epoch' => 'message_public_key', 'message_trusted_epoch' => 'message_trusted_key'] as $epochField => $keyField) {
            $stored = json_decode($account[$keyField] ?? '', true);
            if (($stored['n'] ?? null) === $key['n'] && ($stored['e'] ?? null) === $key['e']) {
                $epoch = (int)$account[$epochField];
                break;
            }
        }
        if ($epoch === null) return null;
        if ($this->verifiedEpoch($account) === $epoch) return '';

        $nonce = bin2hex(random_bytes(32));
        $encrypted = $this->encryptChallenge($key, $nonce);
        $pending = array_filter($_SESSION['wallchat_challenge'] ?? [], static fn(array $entry): bool => $entry['expires'] >= time());
        $pending[hash('sha256', $nonce)] = [
            'user' => $user, 'epoch' => $epoch, 'expires' => time() + 120,
        ];
        $_SESSION['wallchat_challenge'] = array_slice($pending, -8, null, true);
        return base64_encode($encrypted);
    }

    public function verify(int $user, $nonce): bool
    {
        if (!is_string($nonce) || !preg_match('/^[a-f0-9]{64}$/D', $nonce)) return false;
        $fingerprint = hash('sha256', $nonce);
        $challenge = $_SESSION['wallchat_challenge'][$fingerprint] ?? null;
        unset($_SESSION['wallchat_challenge'][$fingerprint]);
        $account = $this->account($user);
        if (!$challenge || !$account || $challenge['user'] !== $user || $challenge['expires'] < time()
            || ($challenge['epoch'] !== (int)$account['message_device_epoch']
                && ($account['message_trusted_epoch'] === null || $challenge['epoch'] !== (int)$account['message_trusted_epoch']))) return false;

        $_SESSION['wallchat_device'] = [$user, $challenge['epoch']];
        return true;
    }

    public function configure(int $user, bool $enabled): bool
    {
        $account = $this->account($user);
        if (!$account || !$this->isTrusted($account)) return false;
        $this->db->begin();
        try {
            $this->db->query('UPDATE user_sesendok_biila SET private_messages_enabled=? WHERE id=?', [(int)$enabled, $user]);
            if (!$enabled) $this->terminateCalls($user);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function activateNew(int $user, array $key): bool
    {
        $this->db->begin();
        try {
            $account = $this->account($user, true);
            if (empty($account['private_messages_enabled']) || empty($account['message_trusted_key'])
                || $this->isTrusted($account)) {
                $this->db->rollback();
                return false;
            }
            $active = json_decode($account['message_public_key'] ?? '', true);
            $trusted = json_decode($account['message_trusted_key'], true);
            if (($trusted['n'] ?? null) === $key['n']) {
                $this->db->rollback();
                return false;
            }
            if (($active['n'] ?? null) !== $key['n']) {
                $secondary = json_decode($account['message_secondary_key'] ?? '', true);
                $counter = (int)$account['message_epoch_counter'];
                $epoch = ($secondary['n'] ?? null) === $key['n'] ? (int)$account['message_secondary_epoch'] : ++$counter;
                $encoded = json_encode($key);
                $this->db->query(
                    'UPDATE user_sesendok_biila SET message_public_key=?,message_device_epoch=?,message_epoch_counter=?,
                     message_secondary_key=?,message_secondary_epoch=? WHERE id=?',
                    [$encoded, $epoch, $counter, $encoded, $epoch, $user]
                );
                $this->terminateCalls($user);
            }
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function restoreTrusted(int $user): bool
    {
        $this->db->begin();
        try {
            $account = $this->account($user, true);
            if (!$account || !$this->isTrusted($account)) {
                $this->db->rollback();
                return false;
            }
            if ((int)$account['message_device_epoch'] !== (int)$account['message_trusted_epoch']) {
                $this->db->query(
                    'UPDATE user_sesendok_biila SET message_public_key=message_trusted_key, message_device_epoch=message_trusted_epoch WHERE id=?',
                    [$user]
                );
                $this->terminateCalls($user);
            }
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function terminateCalls(int $user): void
    {
        $this->db->query('DELETE FROM wallchat_call WHERE caller_id=? OR receiver_id=?', [$user, $user]);
    }

    private function encryptChallenge(array $key, #[SensitiveParameter] string $nonce): string
    {
        $modulus = base64_decode(strtr($key['n'], '-_', '+/'), true);
        $der = "\x30\x82\x01\x8a\x02\x82\x01\x81\x00" . $modulus . "\x02\x03\x01\x00\x01";
        $pem = "-----BEGIN RSA PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END RSA PUBLIC KEY-----\n";
        if (PHP_VERSION_ID >= 80500 && function_exists('openssl_public_encrypt')) {
            if (openssl_public_encrypt($nonce, $encrypted, $pem, OPENSSL_PKCS1_OAEP_PADDING, 'sha256')) return $encrypted;
            throw new RuntimeException('Kunci perangkat tidak dapat digunakan');
        }

        // Older Web Station PHP versions do not expose the OAEP digest parameter.
        if (!function_exists('proc_open')) throw new RuntimeException('Verifikasi perangkat memerlukan OpenSSL SHA-256');
        $public = tmpfile();
        if (!$public) throw new RuntimeException('Verifikasi perangkat tidak tersedia');
        try {
            fwrite($public, $pem);
            fflush($public);
            $process = proc_open([
                'openssl', 'pkeyutl', '-encrypt', '-pubin', '-inkey', stream_get_meta_data($public)['uri'],
                '-pkeyopt', 'rsa_padding_mode:oaep', '-pkeyopt', 'rsa_oaep_md:sha256',
                '-pkeyopt', 'rsa_mgf1_md:sha256',
            ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('OpenSSL tidak dapat dijalankan');
            fwrite($pipes[0], $nonce);
            fclose($pipes[0]);
            $encrypted = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            if (proc_close($process) !== 0 || !is_string($encrypted) || strlen($encrypted) !== 384) {
                throw new RuntimeException('Kunci perangkat tidak dapat digunakan');
            }
            return $encrypted;
        } finally {
            fclose($public);
        }
    }
}
