<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query("CREATE TABLE IF NOT EXISTS kontrak_addendum_neo (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kontrak_id BIGINT NOT NULL,
    urutan INT UNSIGNED NOT NULL,
    nomor VARCHAR(150) NOT NULL,
    tanggal DATE NOT NULL,
    status ENUM('DRAF','FINAL') NOT NULL DEFAULT 'DRAF',
    versi INT UNSIGNED NOT NULL DEFAULT 1,
    nilai_awal DECIMAL(20,2) NOT NULL,
    nilai_sebelum DECIMAL(20,2) NOT NULL,
    nilai_final DECIMAL(20,2) DEFAULT NULL,
    profil JSON NOT NULL,
    rab_awal JSON NOT NULL,
    rab_sebelum JSON NOT NULL,
    rab_usulan JSON NOT NULL,
    rab_negosiasi JSON DEFAULT NULL,
    perubahan JSON NOT NULL,
    username_insert VARCHAR(100) NOT NULL,
    username_update VARCHAR(100) NOT NULL,
    tgl_insert DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tgl_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tgl_final DATETIME DEFAULT NULL,
    UNIQUE KEY uq_addendum_urutan (kontrak_id,urutan),
    UNIQUE KEY uq_addendum_nomor (kontrak_id,nomor),
    CONSTRAINT fk_addendum_kontrak FOREIGN KEY (kontrak_id) REFERENCES kontrak_neo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$db->query("CREATE TABLE IF NOT EXISTS kontrak_addendum_file_neo (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    addendum_id BIGINT UNSIGNED NOT NULL,
    kategori VARCHAR(40) NOT NULL,
    judul VARCHAR(180) NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    mime VARCHAR(120) NOT NULL,
    ukuran INT UNSIGNED NOT NULL,
    isi MEDIUMBLOB NOT NULL,
    username_update VARCHAR(100) NOT NULL,
    tgl_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_addendum_file (addendum_id,kategori),
    CONSTRAINT fk_addendum_file FOREIGN KEY (addendum_id) REFERENCES kontrak_addendum_neo(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "Tabel addendum tersedia.\n";
