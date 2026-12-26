<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$column = $db->query("SHOW COLUMNS FROM pimpinan_wilayah_neo LIKE 'sumber_verifikasi'")->fetch();
if (!$column) {
    $db->query('ALTER TABLE pimpinan_wilayah_neo ADD COLUMN sumber_verifikasi TEXT NULL');
}
