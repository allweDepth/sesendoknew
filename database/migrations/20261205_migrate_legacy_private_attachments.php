<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__ . '/../../app/Core/DB.php';
require_once __DIR__ . '/../../app/Services/LegacyPrivateAttachmentMigration.php';

$root = dirname(__DIR__, 2);
$result = (new LegacyPrivateAttachmentMigration(
    DB::getInstance(), new MessageCryptoService(), $root . '/storage/uploads/messages'
))->run();

printf("Lampiran pribadi dipindahkan: %d. File lama dihapus: %d. File bersama Wall dipertahankan: %d.\n",
    $result['moved'], $result['removed_files'], $result['shared_files']);
foreach ($result['errors'] as $error) fwrite(STDERR, $error . PHP_EOL);
exit($result['errors'] ? 1 : 0);
