<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$column = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_detail_neo LIKE 'anggaran'")->fetch();
if ($column && $column['Null'] === 'NO') {
    $db->query('ALTER TABLE perjanjian_kinerja_detail_neo MODIFY anggaran DECIMAL(20,2) NULL DEFAULT NULL');
}
