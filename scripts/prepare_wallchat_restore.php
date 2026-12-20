<?php
// Run on the destination after verifying the staged dump and before attaching triggers.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../app/Core/DB.php';

function prepareWallchatRestore(DB $db, string $prefix): int
{
    if (!preg_match('/^[a-z][a-z0-9_]{0,30}_$/D', $prefix)) {
        throw new InvalidArgumentException('Gunakan awalan tabel sementara yang diakhiri garis bawah.');
    }
    $table = $prefix.'user_sesendok_biila';
    if ($db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
          WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?", [$table])->fetchColumn()) {
        throw new RuntimeException('Siapkan tabel sebelum trigger dipasang.');
    }
    // Keep an existing destination device only for the same trusted identity.
    // Never map a local message epoch to an unrelated key or reinstate a disabled account.
    return $db->query("UPDATE `$table` dst JOIN user_sesendok_biila src ON src.id=dst.id
        SET dst.message_public_key=src.message_public_key,
            dst.message_device_epoch=src.message_device_epoch,
            dst.message_secondary_key=src.message_secondary_key,
            dst.message_secondary_epoch=src.message_secondary_epoch,
            dst.message_epoch_counter=src.message_epoch_counter
        WHERE BINARY src.username=BINARY dst.username AND BINARY src.email=BINARY dst.email
          AND BINARY src.password=BINARY dst.password
          AND src.disable=0 AND dst.disable=0 AND src.disable_login=0 AND dst.disable_login=0
          AND src.private_messages_enabled=1 AND dst.private_messages_enabled=1
          AND src.message_trusted_key<>'' AND BINARY src.message_trusted_key=BINARY dst.message_trusted_key
          AND src.message_trusted_epoch=dst.message_trusted_epoch
          AND BINARY src.message_public_key=BINARY src.message_secondary_key
          AND src.message_device_epoch=src.message_secondary_epoch
          AND src.message_device_epoch>dst.message_epoch_counter
          AND src.message_epoch_counter>=src.message_device_epoch
          AND dst.message_secondary_key IS NULL AND dst.message_secondary_epoch IS NULL
          AND dst.message_device_epoch=dst.message_trusted_epoch
          AND BINARY dst.message_public_key=BINARY dst.message_trusted_key")->rowCount();
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $changed = prepareWallchatRestore(DB::getInstance(), $argv[1] ?? '');
    echo "Perangkat aktif yang dipertahankan: $changed\n";
}
