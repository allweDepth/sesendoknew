<?php
require_once __DIR__ . '/../app/Services/MessageCryptoService.php';
$assert = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ', $label, "\n";
};
$oldKey = base64_encode(random_bytes(32));
$newKey = base64_encode(random_bytes(32));
$old = new MessageCryptoService($oldKey);
$current = new MessageCryptoService($newKey, [$oldKey]);
$oldMessage = $old->encrypt('Pesan lama');
$assert($current->decrypt($oldMessage['ciphertext'], $oldMessage['nonce']) === 'Pesan lama', 'kunci lama tetap dapat dibaca');
$newMessage = $current->encrypt('Pesan baru');
$assert((new MessageCryptoService($newKey))->decrypt($newMessage['ciphertext'], $newMessage['nonce']) === 'Pesan baru', 'pesan baru memakai kunci aktif');
$assert($old->decrypt($newMessage['ciphertext'], $newMessage['nonce']) === '[Pesan tidak dapat dibuka]', 'kunci lama tidak dipakai untuk menulis');
$cipher = base64_decode($oldMessage['ciphertext']);
$cipher[0] = chr(ord($cipher[0]) ^ 1);
$assert($current->decrypt(base64_encode($cipher), $oldMessage['nonce']) === '[Pesan tidak dapat dibuka]', 'ciphertext rusak ditolak');
$assert($current->decrypt($oldMessage['ciphertext'], base64_encode('short')) === '[Pesan tidak dapat dibuka]', 'nonce salah tidak menyebabkan halaman error');
$assert($current->decrypt(null, null, 'Legacy') === 'Legacy', 'pesan lama tanpa enkripsi tetap terbaca');
$assert($current->decrypt($oldMessage['ciphertext'], null, 'Legacy') === '[Pesan tidak dapat dibuka]', 'metadata enkripsi tidak lengkap tidak membuka fallback plaintext');
try {
    new MessageCryptoService('invalid');
    throw new LogicException('invalid key accepted');
} catch (RuntimeException $e) {
    $assert(true, 'kunci invalid ditolak tanpa fallback diam-diam');
}
