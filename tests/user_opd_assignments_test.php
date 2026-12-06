<?php

require_once __DIR__.'/../app/Core/DB.php';
require_once __DIR__.'/../app/Services/KontrakRealisasiService.php';
require_once __DIR__.'/../app/Services/LaporanKeuanganService.php';
require_once __DIR__.'/../app/Services/OpdMenuAccess.php';

function expectOpd(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$matrix = OpdMenuAccess::matrix(['kepala_opd', 'pptk', 'ppk', 'pejabat_pengadaan', 'viewer', 'tapd']);
expectOpd($matrix['kepala_opd']['Kepegawaian']['Data ASN'] === ['view','add','edit','delete'], 'Kepala OPD mengelola ASN.');
expectOpd($matrix['tapd']['Kepegawaian']['Data ASN'] === ['view'], 'TAPD memperoleh akses baca ASN.');
expectOpd($matrix['pptk']['Kepegawaian']['Data ASN'] === [], 'Menu ASN tersembunyi untuk PPTK.');
foreach (['view', 'add', 'edit', 'delete'] as $action) {
    $denied = false;
    try {
        OpdMenuAccess::authorizeTable(['type_user'=>'pptk'], $action, 'db_asn_pemda_neo', 'asn');
    } catch (RuntimeException) {
        $denied = true;
    }
    expectOpd($denied, 'Backend ASN menolak akses PPTK yang tidak diizinkan.');
}
expectOpd($matrix['pptk']['Kontrak & Realisasi']['Dokumen Pengadaan'] === ['view'], 'PPTK membaca dokumen pengadaan.');
expectOpd($matrix['pejabat_pengadaan']['Kontrak & Realisasi']['Dokumen Pengadaan'] === ['view','add','edit','delete'], 'Pejabat Pengadaan mengelola dokumen pengadaan.');

$db = DB::getInstance();
$service = new UserSubActivityAssignments($db);
$scope = $db->query(
    "SELECT kd_wilayah,kd_opd,tahun FROM group_sub_kegiatan
     WHERE COALESCE(disable,0)=0 AND kd_wilayah<>'' AND kd_opd<>'' AND tahun IS NOT NULL AND kd_sub_keg<>'' LIMIT 1"
)->fetch(PDO::FETCH_NUM);
expectOpd((bool)$scope, 'Diperlukan fixture subkegiatan aktif.');
$scope[2] = (int)$scope[2];
$options = $service->options($scope);
expectOpd(count($options) > 0, 'Subkegiatan OPD/tahun tersedia.');
$code = $options[0]['code'];
[$region,$opd,$year] = $scope;
$contract = ['kd_wilayah'=>$region, 'kd_opd'=>$opd, 'tahun'=>$year, 'kd_sub_keg'=>$code];
$userId = random_int(1000000000, 2000000000);
$user = ['id'=>$userId, 'type_user'=>'pptk'];
$entry = ['code'=>$code, 'start'=>date('Y-m-d', strtotime('-1 day')), 'end'=>date('Y-m-d', strtotime('+1 day')), 'view'=>true, 'input'=>false];

$db->begin();
try {
    $service->replace($userId, $scope, 'pptk', [$entry], [], 'test_user_opd');
    $rows = $service->rows($userId, $scope);
    expectOpd(count($rows) === 1 && $rows[0]['peran'] === 'PPTK', 'Penugasan tersimpan sekali sebagai PPTK.');
    ContractAccessService::assert($user, $contract);
    expectOpd(!ContractAccessService::canInput($user, $contract), 'Penugasan baca tidak memberi izin input.');

    $entry['id'] = $rows[0]['id'];
    $entry['input'] = true;
    $service->replace($userId, $scope, 'pptk', [$entry], $rows, 'test_user_opd');
    $updated = $service->rows($userId, $scope);
    expectOpd(count($updated) === 1 && $updated[0]['id'] === $rows[0]['id'], 'Edit memperbarui penugasan lama.');
    expectOpd($service->revision($rows) !== $service->revision($updated), 'Revisi berubah setelah hak input diperbarui.');
    expectOpd(ContractAccessService::canInput($user, $contract), 'Izin input mengikuti penugasan.');
    expectOpd(!ContractAccessService::canInput($user, array_replace($contract, ['kd_opd'=>'OPD_LAIN'])), 'Penugasan tidak berlaku di OPD lain.');

    $invalid = false;
    try {
        $service->replace($userId, $scope, 'pptk', [array_replace($entry, ['code'=>'KODE_TIDAK_TERDAFTAR'])], $updated, 'test_user_opd');
    } catch (InvalidArgumentException) {
        $invalid = true;
    }
    expectOpd($invalid && $service->rows($userId, $scope) === $updated, 'Kode di luar OPD/tahun ditolak tanpa mengubah data.');
    $service->replace($userId, $scope, 'pptk', [], $updated, 'test_user_opd');
    expectOpd(!$service->rows($userId, $scope) && !ContractAccessService::canInput($user, $contract), 'Pencabutan segera menarik akses input.');

    unset($entry['id']);
    $service->replace($userId, $scope, 'viewer', [$entry], [], 'test_user_opd');
    $viewer = $service->rows($userId, $scope)[0];
    expectOpd($viewer['peran'] === 'VIEWER' && !(int)$viewer['dapat_input'], 'Viewer hanya memperoleh hak baca.');
} finally {
    $db->rollback();
}
echo "PASS: matriks menu, penyimpanan, cakupan, izin input, dan pencabutan penugasan OPD\n";
