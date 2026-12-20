<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../app/Core/DB.php';

DB::getInstance()->query("CREATE TABLE IF NOT EXISTS sakip_alur_kerja_neo (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kd_wilayah VARCHAR(25) NOT NULL,
    kd_opd VARCHAR(50) NOT NULL,
    tahun SMALLINT UNSIGNED NOT NULL,
    nama VARCHAR(180) NOT NULL,
    deskripsi VARCHAR(1000) NOT NULL DEFAULT '',
    model MEDIUMBLOB NOT NULL,
    versi INT UNSIGNED NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    username_insert VARCHAR(100) NOT NULL,
    username_update VARCHAR(100) NOT NULL,
    tgl_insert DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tgl_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_alur_kerja_scope (kd_wilayah, kd_opd, tahun, is_deleted, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "Tabel Alur Kerja tersedia.\n";
