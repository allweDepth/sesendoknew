<?php

require_once __DIR__.'/../app/Services/AnggaranDocumentService.php';
require_once __DIR__.'/../app/Services/DynamicTableService.php';

function confirmBudgetAccess(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function deniesBudgetAccess(callable $operation): bool
{
    try {
        $operation();
        return false;
    } catch (RuntimeException) {
        return true;
    }
}

$managers = ['super_admin','admin_wilayah','admin_opd','kepala_opd','pa_kpa'];
$writers = [...$managers,'ppk','pptk','staf_opd','editor','ppk_skpd','bendahara','pejabat_pengadaan','pokja_ulp'];
foreach (Auth::allowedRoles() as $role) {
    foreach (BudgetDetailAccess::TABLES as $profile => $table) {
        foreach (['view', 'add', 'edit', 'delete'] as $action) {
            $allowed = match ($action) {
                'view' => true,
                'delete' => in_array($role, [...$managers, 'pptk'], true),
                default => in_array($role, $writers, true),
            };
            $denied = deniesBudgetAccess(fn() => OpdMenuAccess::authorizeTable(['type_user'=>$role],$action,$table,$profile));
            confirmBudgetAccess($allowed !== $denied, "Matriks $role $profile $action tidak sesuai.");
        }
    }
}

$db = DB::getInstance();
$sample = $db->query(
    "SELECT kd_wilayah,kd_opd,tahun,kd_sub_keg FROM dpa_neo
     WHERE is_deleted=0 AND tahun=YEAR(CURDATE()) AND kd_opd<>'' AND kd_sub_keg<>'' ORDER BY id LIMIT 1"
)->fetch();
confirmBudgetAccess((bool)$sample, 'Fixture DPA aktif diperlukan.');
$scope = [$sample['kd_wilayah'], $sample['kd_opd'], (int)$sample['tahun']];
$code = $sample['kd_sub_keg'];
$employee = $db->query(
    'SELECT id,nama,nip FROM db_asn_pemda_neo e WHERE kd_wilayah=? AND kd_opd=? AND is_deleted=0 AND disable=0
     AND COALESCE(aktif,1)=1 AND NOT EXISTS
     (SELECT 1 FROM pejabat_tahunan_neo p WHERE p.pegawai_id=e.id AND p.is_deleted=0 AND p.jenis_pejabat IN ("PPK","PPTK"))
     LIMIT 1',
    array_slice($scope,0,2)
)->fetch();
confirmBudgetAccess((bool)$employee, 'Fixture ASN aktif diperlukan.');

$now = new DateTimeImmutable($db->query('SELECT CURDATE()')->fetchColumn());
$yesterday = $now->modify('-1 day')->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');
$today = $now->format('Y-m-d');
$nonce = bin2hex(random_bytes(6));
$service = new UserSubActivityAssignments($db);
$session = $_SESSION ?? [];
ob_start();

$db->begin();
try {
    $user = [
        'kd_wilayah'=>$scope[0], 'kd_opd'=>$scope[1], 'tahun'=>$scope[2], 'type_user'=>'pptk',
        'pegawai_id'=>$employee['id'], 'nama'=>$employee['nama'], 'nama_org'=>'Fixture',
        'username'=>"qa_pptk_$nonce", 'email'=>"qa_$nonce@example.test",
        'password'=>password_hash($nonce,PASSWORD_DEFAULT),'disable'=>0,'disable_login'=>0,'tgl_daftar'=>"$today 00:00:00",
    ];
    $user['id'] = $db->insert('user_sesendok_biila',$user);
    unset($user['password']);
    $_SESSION['user'] = $user;
    $budget = new AnggaranDocumentService($user);
    confirmBudgetAccess(deniesBudgetAccess(fn()=>$budget->details('dpa',$code)), 'Detail tanpa penugasan harus ditolak.');

    $official = [
        'kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'tahun'=>$scope[2],
        'pegawai_id'=>$employee['id'],'nama_pegawai'=>$employee['nama'],'nip'=>$employee['nip'],
        'jenis_pejabat'=>'PPTK','kd_sub_keg'=>$code,'nomor_sk'=>'UJI','berlaku_mulai'=>$today,'berlaku_sampai'=>$today,
    ];
    $officialId = $db->insert('pejabat_tahunan_neo',$official);
    confirmBudgetAccess(!$service->rows($user['id'],$scope), 'Sumber resmi tidak menyalin baris manual.');
    confirmBudgetAccess(count($service->officialRows($employee['id'],$scope,'pptk'))===1, 'Editor akun menampilkan penetapan resmi.');
    foreach (['view','add','edit','delete'] as $action) {
        BudgetDetailAccess::assertAssignment($db,$user,$code,$action);
        confirmBudgetAccess(deniesBudgetAccess(fn() => BudgetDetailAccess::assertAssignment($db,$user,'BUKAN_PENUGASAN',$action)), "Di luar scope diterima: $action.");
    }
    $visibleGroups = $budget->groups('dpa');
    confirmBudgetAccess(array_column($visibleGroups,'kd_sub_keg')===[$code], 'Daftar anggaran lintas subkegiatan bocor.');
    confirmBudgetAccess((bool)$budget->details('dpa',$code) && (bool)$budget->recapRows('dpa'), 'Detail dan rekap harus bisa dibaca.');
    $dynamic = new DynamicTableService();
    $listing = json_decode($dynamic->handle(['action'=>'list','tbl'=>'dpa','rows'=>100]),true);
    confirmBudgetAccess(!empty($listing['success']) && $listing['data'] && array_unique(array_column($listing['data'],'kd_sub_keg'))===[$code], 'Tabel umum mengikuti penugasan resmi.');
    $itemId = (int)$budget->details('dpa',$code)[0]['id'];
    confirmBudgetAccess((int)$budget->monthlyPlan('dpa',$itemId)['item']['id']===$itemId, 'Rencana bulanan dapat dibaca di subkegiatan sendiri.');
    confirmBudgetAccess($budget->capabilities($code)['can_delete'], 'PPTK aktif dapat menghapus rincian selama belum terkunci.');
    confirmBudgetAccess(ContractAccessService::canInput($user,$sample), 'Kontrak pada subkegiatan yang ditugaskan harus terjangkau.');
    foreach (['kd_wilayah'=>'WILAYAH_LAIN','kd_opd'=>'OPD_LAIN','tahun'=>$scope[2]-1,'type_user'=>'ppk'] as $key=>$other) {
        confirmBudgetAccess(!$service->permits(array_replace($user,[$key=>$other]),$code), "Penugasan bocor melalui $key.");
    }

    $filter = 'kd_wilayah=? AND kd_opd=? AND tahun=? AND kd_sub_keg=? AND is_deleted=0';
    $db->update('dpa_neo',['kunci'=>0,'setujui'=>0],"WHERE $filter",[...$scope,$code]);
    BudgetDetailAccess::assertUnlocked($db,'dpa_neo',$scope,$code,true);
    foreach (['kunci','setujui'] as $flag) {
        $db->update('dpa_neo',[$flag=>1],"WHERE $filter",[...$scope,$code]);
        confirmBudgetAccess(deniesBudgetAccess(fn() => BudgetDetailAccess::assertUnlocked($db,'dpa_neo',$scope,$code,true)), "Status $flag harus memblokir penulisan.");
        $db->update('dpa_neo',[$flag=>0],"WHERE $filter",[...$scope,$code]);
    }
    confirmBudgetAccess(deniesBudgetAccess(fn()=>$budget->setApproval('dpa',$code,true)), 'PPTK tidak berwenang menyetujui dokumen.');
    $settings = BudgetScheduleService::settings($db,$user);
    $window = ['awal_rkpd'=>"$yesterday 00:00:00",'akhir_rkpd'=>"$tomorrow 23:59:59",'kunci'=>0,'kunci_rkpd'=>0];
    if ($settings) {
        $db->update('pengaturan_neo',$window,'WHERE id=?',[$settings['id']]);
    } else {
        $db->insert('pengaturan_neo',$window+[
            'kd_wilayah'=>$scope[0],'tahun'=>$scope[2],'tahun_renstra'=>$scope[2],
            'aturan_anggaran'=>'UJI','aturan_pengadaan'=>'UJI','aturan_akun'=>0,
        ]);
    }
    $db->query(
        "INSERT INTO batas_pagu_opd_neo (kd_wilayah,kd_opd,tahun,dokumen,pagu_maksimal)
         VALUES (?,?,?,'rkpd',100000000000000) ON DUPLICATE KEY UPDATE pagu_maksimal=VALUES(pagu_maksimal),is_deleted=0",
        $scope
    );
    $db->update('rkpd_neo',['kunci'=>0,'setujui'=>0],"WHERE $filter",[...$scope,$code]);
    $payload = ['tbl'=>'rkpd','action'=>'add','kd_sub_keg'=>$code,'indikator'=>"Uji PPTK $nonce",'target'=>1,'pagu'=>'0.01','kunci'=>1,'setujui'=>1];
    $added = json_decode($dynamic->handle($payload),true);
    confirmBudgetAccess(!empty($added['success']), 'PPTK tidak dapat menambah rincian RKPD yang ditugaskan: '.json_encode($added));
    $rkpdId = (int)$added['meta']['insert_id'];
    $created = $db->query('SELECT kunci,setujui FROM rkpd_neo WHERE id=?',[$rkpdId])->fetch();
    confirmBudgetAccess(!(int)$created['kunci'] && !(int)$created['setujui'], 'Input rincian tidak boleh sekaligus menyetujui atau mengunci.');
    $edit = ['tbl'=>'rkpd','action'=>'edit','mode'=>'update','id_row'=>$rkpdId,'target'=>2];
    $updated = json_decode($dynamic->handle($edit),true);
    confirmBudgetAccess(!empty($updated['success']), 'PPTK tidak dapat mengubah rincian RKPD: '.json_encode($updated));
    $outside = json_decode($dynamic->handle($edit+['kd_sub_keg'=>'DI_LUAR_PENUGASAN']),true);
    confirmBudgetAccess(empty($outside['success']), 'Rincian dapat dipindah di luar penugasan.');
    $delete = ['tbl'=>'rkpd','action'=>'delete','id_row'=>$rkpdId];
    $db->update('rkpd_neo',['setujui'=>1],'WHERE id=?',[$rkpdId]);
    confirmBudgetAccess(empty(json_decode($dynamic->handle($delete),true)['success']), 'Rincian yang sudah disetujui masih bisa dihapus.');
    $db->update('rkpd_neo',['setujui'=>0],'WHERE id=?',[$rkpdId]);
    $deleted = json_decode($dynamic->handle($delete),true);
    confirmBudgetAccess(!empty($deleted['success']) && (int)$db->query('SELECT is_deleted FROM rkpd_neo WHERE id=?',[$rkpdId])->fetchColumn()===1, 'PPTK tidak dapat menghapus rincian RKPD terbuka.');

    $db->update('pejabat_tahunan_neo',['berlaku_mulai'=>$yesterday,'berlaku_sampai'=>$yesterday],'WHERE id=?',[$officialId]);
    confirmBudgetAccess(!$service->permits($user,$code), 'Penetapan berakhir masih memberikan hak.');
    $db->update('pejabat_tahunan_neo',['berlaku_mulai'=>$tomorrow,'berlaku_sampai'=>$tomorrow],'WHERE id=?',[$officialId]);
    confirmBudgetAccess(!$service->permits($user,$code), 'Penetapan terjadwal memberikan hak sebelum waktunya.');
    $db->update('pejabat_tahunan_neo',['berlaku_mulai'=>$today,'berlaku_sampai'=>$today],'WHERE id=?',[$officialId]);
    $db->update('user_sesendok_biila',['disable_login'=>1],'WHERE id=?',[$user['id']]);
    confirmBudgetAccess(!$service->permits($user,$code), 'Akun nonaktif masih mendapatkan hak turunan.');
    $db->update('user_sesendok_biila',['disable_login'=>0,'pegawai_id'=>null],'WHERE id=?',[$user['id']]);
    confirmBudgetAccess(!$service->permits($user,$code), 'Akun tanpa ASN memperoleh penugasan orang lain.');
    $db->update('user_sesendok_biila',['pegawai_id'=>$employee['id']],'WHERE id=?',[$user['id']]);
    $db->update('pejabat_tahunan_neo',['is_deleted'=>1],'WHERE id=?',[$officialId]);
    confirmBudgetAccess(!$service->permits($user,$code), 'Pencabutan penetapan belum mengakhiri hak.');
    $db->update('user_sesendok_biila',['type_user'=>'ppk'],'WHERE id=?',[$user['id']]);
    $user['type_user']='ppk';
    $db->update('pejabat_tahunan_neo',['jenis_pejabat'=>'PPK','is_deleted'=>0],'WHERE id=?',[$officialId]);
    confirmBudgetAccess($service->permits($user,$code,'dapat_input'), 'PPK aktif tidak memperoleh izin input.');
    confirmBudgetAccess(deniesBudgetAccess(fn()=>BudgetDetailAccess::assertAssignment($db,$user,$code,'delete')), 'PPK tidak memiliki aksi hapus.');
} finally {
    $db->rollback();
    $_SESSION = $session;
}
ob_end_flush();
echo "PASS: seluruh matriks role anggaran, penetapan PPK/PPTK, scope, masa berlaku, pencabutan, kunci dan persetujuan\n";
