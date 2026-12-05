<?php

/** Authenticated encryption for message bodies stored in the database. */
final class MessageCryptoService
{
    private string $key;
    /** @var list<string> Binary keys retained only for reading older messages. */
    private array $readKeys;

    public function __construct(?string $encodedKey = null, array $previousKeys = [])
    {
        if (!extension_loaded('sodium')) {
            throw new RuntimeException('Ekstensi sodium wajib tersedia untuk pesan aman');
        }
        if ($encodedKey === null) {
            $file = __DIR__ . '/../../config/messages.local.php';
            $hasConfig = is_file($file);
            $config = $hasConfig ? require $file : null;
            if ($hasConfig && (!is_array($config) || !isset($config['active_key'])
                || !is_array($config['previous_keys'] ?? []))) {
                throw new RuntimeException('Konfigurasi kunci pesan tidak valid');
            }
            $environmentKey = getenv('APP_MESSAGE_KEY');
            if ($environmentKey !== false && $environmentKey !== '') {
                $encodedKey = $environmentKey;
                if ($config !== null) $previousKeys[] = $config['active_key'];
            } elseif ($config !== null) {
                $encodedKey = $config['active_key'];
            } else {
                // Compatibility for installations not yet provisioned with a key file.
                // Once provisioned, database credentials never participate in encryption.
                $database = require __DIR__ . '/../../config/database.php';
                $seed = implode('|', [$database['dbname'] ?? '', $database['username'] ?? '', $database['password'] ?? '']);
                $encodedKey = base64_encode(sodium_crypto_generichash('sesendok-message-v1|' . $seed, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
            }
            $previousKeys = array_merge($previousKeys, $config['previous_keys'] ?? []);
        }
        $this->key = self::decodeKey($encodedKey);
        $this->readKeys = array_values(array_unique(array_merge(
            [$this->key], array_map([self::class, 'decodeKey'], $previousKeys)
        )));
    }

    private static function decodeKey($encodedKey): string
    {
        $decoded = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Kunci pesan harus berupa base64 dari 32 byte');
        }
        return $decoded;
    }

    public function encrypt(string $plainText): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return [
            'ciphertext' => base64_encode(sodium_crypto_secretbox($plainText, $nonce, $this->key)),
            'nonce' => base64_encode($nonce),
        ];
    }

    public function decrypt(?string $ciphertext, ?string $nonce, string $legacy = ''): string
    {
        if (!$ciphertext && !$nonce) return $legacy;
        if (!$ciphertext || !$nonce) return '[Pesan tidak dapat dibuka]';
        return $this->decryptAuthenticated($ciphertext, $nonce) ?? '[Pesan tidak dapat dibuka]';
    }

    public function decryptAuthenticated(string $ciphertext, string $nonce): ?string
    {
        $cipher = base64_decode($ciphertext, true);
        $nonceBytes = base64_decode($nonce, true);
        if ($cipher === false || $nonceBytes === false
            || strlen($nonceBytes) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
            || strlen($cipher) < SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
        foreach ($this->readKeys as $key) {
            $plain = sodium_crypto_secretbox_open($cipher, $nonceBytes, $key);
            if ($plain !== false) return $plain;
        }
        return null;
    }
}
