<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$column = $db->query("SHOW COLUMNS FROM pimpinan_wilayah_neo LIKE 'tanggal_sk_pengangkatan'")->fetch();
if (!$column) throw new RuntimeException('Kolom tanggal SK pimpinan wilayah tidak ditemukan.');
if ($column['Null'] === 'NO') {
    $db->query('ALTER TABLE pimpinan_wilayah_neo MODIFY tanggal_sk_pengangkatan DATE NULL DEFAULT NULL');
}
