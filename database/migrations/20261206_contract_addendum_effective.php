<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query("ALTER TABLE rab_paket_neo
    ADD COLUMN IF NOT EXISTS khusus_addendum TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS urutan_addendum INT UNSIGNED DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS vol_addendum DECIMAL(36,12) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS harga_sat_addendum DECIMAL(36,12) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS jumlah_addendum DECIMAL(36,12) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS pajak_addendum DECIMAL(8,2) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS bobot_addendum DECIMAL(8,4) DEFAULT NULL");
$db->query("CREATE TABLE IF NOT EXISTS kontrak_addendum_berlaku_neo (
    kontrak_id BIGINT NOT NULL PRIMARY KEY,
    addendum_id BIGINT UNSIGNED NOT NULL,
    CONSTRAINT fk_addendum_berlaku FOREIGN KEY (addendum_id) REFERENCES kontrak_addendum_neo(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "Penyimpanan nilai dan RAB addendum berlaku tersedia.\n";
