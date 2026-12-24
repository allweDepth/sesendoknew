<?php
require_once __DIR__.'/../app/Core/DB.php';
require_once __DIR__.'/../app/Services/SakipReportService.php';

$ok = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
};

$catalog = require __DIR__.'/../database/seeds/pupr_renstra_indicator_catalog.php';
$counts = [];
foreach ($catalog as $indicator) $counts[$indicator['jenis']] = ($counts[$indicator['jenis']] ?? 0) + 1;
$ok($counts === ['utama' => 7, 'kunci' => 11, 'geografi_demografi' => 2], 'katalog Renstra memuat 7 IKU, 11 IKK, dan 2 aspek geografi-demografi');
$ok($catalog[0]['target_2025'] === 3.45 && $catalog[0]['targets'] === [3.86, 4.27, 4.68, 5.09, 5.5], 'target 2025 dan target 2026-2030 terpisah dan berurutan');

$db = DB::getInstance();
$indicatorColumns = array_column($db->query('SHOW COLUMNS FROM iku_opd_neo')->fetchAll(), 'Field');
$ok(in_array('jenis_indikator', $indicatorColumns, true), 'skema IKU menyimpan jenis indikator');
$section = $db->query("SHOW COLUMNS FROM perjanjian_kinerja_detail_neo LIKE 'bagian'")->fetch();
$ok(str_contains((string)($section['Type'] ?? ''), 'geografi_demografi') && str_contains((string)($section['Type'] ?? ''), 'lainnya'), 'skema detail PK menerima aspek gabungan dan indikator lainnya');

$profiles = require __DIR__.'/../app/Config/table_profiles.php';
$ok(in_array('iku_opd_neo.jenis_indikator', $profiles['iku_opd']['modes']['default']['select'], true), 'daftar indikator menampilkan kategorinya');
$ok(($profiles['iku_utama_dropdown']['where']['iku_opd_neo.jenis_indikator'] ?? null) === 'utama', 'pohon kinerja hanya dapat memilih IKU utama');
$ui = file_get_contents(__DIR__.'/../public/assets/js/config/ui-config.js');
foreach (['utama', 'kunci', 'tambahan', 'geografi_demografi', 'lainnya'] as $type) {
    $ok(str_contains($ui, '"'.$type.'"'), 'form menyediakan kategori '.$type);
}

$agreement = $db->query(
    'SELECT id FROM perjanjian_kinerja_neo
     WHERE kd_wilayah=? AND kd_opd=? AND tahun=2026 AND is_deleted=0 ORDER BY id DESC LIMIT 1',
    ['76.01', '1.03.0.00.0.00.01.0000']
)->fetch();
$ok((bool)$agreement, 'data uji memiliki Perjanjian Kinerja tahun 2026');
$workspace = (new SakipReportService([
    'kd_wilayah' => '76.01',
    'kd_opd' => '1.03.0.00.0.00.01.0000',
    'tahun' => 2026,
]))->agreementWorkspaceData((int)$agreement['id']);
$workspaceIndicators = [];
foreach ($workspace['ikus'] as $indicator) $workspaceIndicators[$indicator['kode_iku']] = $indicator;
$ok(count($workspaceIndicators) === 20, 'workspace memuat seluruh indikator Renstra aktif');
$ok(($workspaceIndicators['IKU-01']['jenis_indikator'] ?? null) === 'utama', 'workspace memuat jenis indikator untuk pemetaan kategori');
$ok((float)($workspaceIndicators['IKU-01']['target_tahun_ini'] ?? 0) === 3.86, 'workspace memilih target tahun 2026 dari Renstra');

$scope = ['76.TEST', 'OPD.TEST', 2099];
$db->begin();
try {
    $indicatorId = (int)$db->insert('iku_opd_neo', [
        'kd_wilayah' => $scope[0], 'kd_opd' => $scope[1], 'kode_iku' => 'GEO.TEST',
        'jenis_indikator' => 'geografi_demografi', 'nama_indikator' => 'Aspek geografi-demografi uji',
        'satuan' => '%', 'target_t1' => 95.83, 'status' => 'draft', 'username_insert' => 'SAKIP_INDICATOR_TEST',
    ]);
    $stored = $db->query('SELECT jenis_indikator,target_t1 FROM iku_opd_neo WHERE id=?', [$indicatorId])->fetch();
    $ok($stored['jenis_indikator'] === 'geografi_demografi' && (float)$stored['target_t1'] === 95.83, 'kategori dan target tahunan tersimpan');

    $agreementId = (int)$db->insert('perjanjian_kinerja_neo', [
        'kd_wilayah' => $scope[0], 'kd_opd' => $scope[1], 'tahun' => $scope[2],
        'nomor_dokumen' => 'PK/INDICATOR/TEST', 'tanggal_dokumen' => '2099-01-01',
        'pihak_pertama_pegawai_id' => 1, 'pihak_pertama_jabatan' => 'Kepala OPD',
        'pihak_kedua_pegawai_id' => 2, 'pihak_kedua_jabatan' => 'Atasan',
        'username_insert' => 'SAKIP_INDICATOR_TEST',
    ]);
    $detailId = (int)$db->insert('perjanjian_kinerja_detail_neo', [
        'perjanjian_kinerja_id' => $agreementId, 'kd_wilayah' => $scope[0], 'kd_opd' => $scope[1],
        'tahun' => $scope[2], 'nomor_urut' => 1, 'bagian' => 'geografi_demografi',
        'iku_id' => $indicatorId, 'sasaran_kinerja' => 'Aspek uji',
        'indikator_kinerja' => 'Aspek geografi-demografi uji', 'satuan' => '%',
        'target' => 95.83, 'username_insert' => 'SAKIP_INDICATOR_TEST',
    ]);
    $storedSection = $db->query('SELECT bagian FROM perjanjian_kinerja_detail_neo WHERE id=?', [$detailId])->fetch();
    $ok($storedSection['bagian'] === 'geografi_demografi', 'kategori gabungan dapat dipakai pada detail PK');
    $db->rollback();
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}

echo "SAKIP INDICATOR TYPES TEST PASSED\n";
