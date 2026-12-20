<?php

use phpseclib3\Crypt\RSA;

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
        return is_int($epoch) && self::matchesBinding($account, $epoch, $proof[2] ?? null) ? $epoch : null;
    }

    // Restores may reuse an epoch for a different device. Never trust an epoch alone.
    private static function matchesBinding(array $account, int $epoch, ?string $binding): bool
    {
        if ($binding === null) return false;
        foreach (['message_device_epoch' => 'message_public_key', 'message_trusted_epoch' => 'message_trusted_key'] as $field => $key) {
            if ($account[$field] === null || (int)$account[$field] !== $epoch) continue;
            $stored = json_decode($account[$key] ?? '', true);
            return isset($stored['n']) && hash_equals(hash('sha256', $stored['n']), $binding);
        }
        return false;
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
            'binding' => hash('sha256', $key['n']),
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
            || !self::matchesBinding($account, $challenge['epoch'], $challenge['binding'] ?? null)) return false;

        $_SESSION['wallchat_device'] = [$user, $challenge['epoch'], $challenge['binding']];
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
        // Same WebCrypto-compatible OAEP parameters on CLI and Web Station, without shell access.
        require_once __DIR__ . '/../../vendor/autoload.php';
        $public = RSA::loadFormat('JWK', json_encode($key, JSON_THROW_ON_ERROR));
        return $public->withPadding(RSA::ENCRYPTION_OAEP)
            ->withHash('sha256')->withMGFHash('sha256')->encrypt($nonce);
    }
}
