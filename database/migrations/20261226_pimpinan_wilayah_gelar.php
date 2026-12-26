<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$columns = $db->query('SHOW COLUMNS FROM pimpinan_wilayah_neo')->fetchAll(PDO::FETCH_COLUMN);
$missing = array_diff(['gelar_depan', 'gelar_belakang'], $columns);
if ($missing) {
    $definitions = array_map(static fn(string $column): string => "ADD COLUMN `$column` VARCHAR(100) NOT NULL DEFAULT ''", $missing);
    $db->query('ALTER TABLE pimpinan_wilayah_neo '.implode(', ', $definitions));
}

