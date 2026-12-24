<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../../app/Core/DB.php';

$db = DB::getInstance();

$headerColumns = array_column($db->query('SHOW COLUMNS FROM perjanjian_kinerja_neo')->fetchAll(), 'Field');
if (!in_array('jenis_anggaran', $headerColumns, true)) {
    $db->query("ALTER TABLE perjanjian_kinerja_neo
        ADD COLUMN jenis_anggaran ENUM('dpa','dppa') NOT NULL DEFAULT 'dpa' AFTER jenis");
}
$secondPartyEmployee = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_neo LIKE 'pihak_kedua_pegawai_id'")->fetch();
if ($secondPartyEmployee && $secondPartyEmployee['Null'] !== 'YES') {
    $db->query("ALTER TABLE perjanjian_kinerja_neo
        MODIFY COLUMN pihak_kedua_pegawai_id BIGINT(20) NULL DEFAULT NULL");
}
$secondPartyOfficial = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_neo LIKE 'pihak_kedua_pimpinan_id'")->fetch();
if (!$secondPartyOfficial) {
    $db->query("ALTER TABLE perjanjian_kinerja_neo
        ADD COLUMN pihak_kedua_pimpinan_id BIGINT(20) UNSIGNED NULL DEFAULT NULL AFTER pihak_kedua_struktur_id");
}
$secondPartyRole = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_neo LIKE 'pihak_kedua_pimpinan_jenis'")->fetch();
if (!$secondPartyRole) {
    $db->query("ALTER TABLE perjanjian_kinerja_neo
        ADD COLUMN pihak_kedua_pimpinan_jenis VARCHAR(20) NULL DEFAULT NULL AFTER pihak_kedua_pimpinan_id");
}

$detailColumns = array_column($db->query('SHOW COLUMNS FROM perjanjian_kinerja_detail_neo')->fetchAll(), 'Field');
if (!in_array('bagian', $detailColumns, true)) {
    $db->query("ALTER TABLE perjanjian_kinerja_detail_neo
        ADD COLUMN bagian ENUM('utama','indikator_tambahan','ikk','geografi','demografi') NOT NULL DEFAULT 'utama' AFTER nomor_urut");
}
$db->query("ALTER TABLE perjanjian_kinerja_detail_neo
    MODIFY COLUMN sumber_anggaran ENUM('renja','rka','dpa','dppa','manual') NOT NULL DEFAULT 'dpa'");

echo "Skema Perjanjian Kinerja DPA/DPPA dan bagian lembar 2-4 tersedia.\n";
