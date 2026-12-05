<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query('ALTER TABLE user_sesendok_biila
    ADD COLUMN IF NOT EXISTS private_messages_enabled TINYINT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS message_device_epoch INT UNSIGNED NOT NULL DEFAULT 0');
$db->query('ALTER TABLE wallchat
    ADD COLUMN IF NOT EXISTS sender_device_epoch INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS receiver_device_epoch INT UNSIGNED NOT NULL DEFAULT 0');
$db->query('ALTER TABLE user_sesendok_biila
    ADD COLUMN IF NOT EXISTS message_trusted_key LONGTEXT NULL,
    ADD COLUMN IF NOT EXISTS message_trusted_epoch INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS message_secondary_key LONGTEXT NULL,
    ADD COLUMN IF NOT EXISTS message_secondary_epoch INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS message_epoch_counter INT UNSIGNED NOT NULL DEFAULT 0');
$db->query('UPDATE user_sesendok_biila
    SET message_trusted_key=message_public_key, message_trusted_epoch=message_device_epoch,
        message_epoch_counter=GREATEST(message_epoch_counter,message_device_epoch)
    WHERE message_trusted_key IS NULL AND message_public_key IS NOT NULL AND message_public_key<>\'\'');
$db->query('UPDATE user_sesendok_biila
    SET message_secondary_key=message_public_key, message_secondary_epoch=message_device_epoch
    WHERE message_secondary_key IS NULL AND message_trusted_epoch<>message_device_epoch');
echo "Pengaturan perangkat Pesan Pribadi siap.\n";
