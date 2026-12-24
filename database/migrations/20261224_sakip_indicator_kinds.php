<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();

$indicatorType = $db->query("SHOW COLUMNS FROM iku_opd_neo LIKE 'jenis_indikator'")->fetch();
if (!$indicatorType) {
    $db->query("ALTER TABLE iku_opd_neo
        ADD COLUMN jenis_indikator VARCHAR(40) NOT NULL DEFAULT 'utama' AFTER kode_iku");
}

$detailSection = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_detail_neo LIKE 'bagian'")->fetch();
if (!$detailSection) {
    throw new RuntimeException('Kolom bagian Perjanjian Kinerja belum tersedia. Jalankan migrasi bagian PK terlebih dahulu.');
}
$sectionType = (string)($detailSection['Type'] ?? '');
if (!str_contains($sectionType, 'geografi_demografi') || !str_contains($sectionType, 'lainnya')) {
    $db->query("ALTER TABLE perjanjian_kinerja_detail_neo
        MODIFY COLUMN bagian ENUM(
            'utama',
            'indikator_tambahan',
            'ikk',
            'geografi',
            'demografi',
            'geografi_demografi',
            'lainnya'
        ) NOT NULL DEFAULT 'utama'");
}

echo "Jenis indikator SAKIP dan kategori bagian PK tersedia.\n";
