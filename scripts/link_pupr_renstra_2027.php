<?php
/** Tautkan padanan nomenklatur yang telah diperiksa ke Renstra Pasangkayu dan buka jadwal 2027. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../app/Core/DB.php';
require_once __DIR__.'/../app/Services/BudgetScheduleService.php';
require_once __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$input = $argv[1] ?? '';
if (!is_file($input)) throw new RuntimeException('Sertakan file Nomenklatur RKPD Tahun 2027.');
$map = [
    '1.03.05.2.01.0046'=>'1.03.05.2.01.0020',
    '1.03.05.2.01.0049'=>'1.03.05.2.01.0023',
    '1.03.05.2.01.0051'=>'1.03.05.2.01.0044',
];
$nomenclature = [];
$sheet = IOFactory::load($input)->getActiveSheet();
if (trim((string)$sheet->getCell('C3')->getValue()) !== 'Kode' || trim((string)$sheet->getCell('J3')->getValue()) !== 'Indikator') {
    throw new RuntimeException('Header nomenklatur tidak cocok.');
}
for ($row=4,$last=$sheet->getHighestDataRow();$row<=$last;$row++) {
    $code = trim((string)$sheet->getCell("C$row")->getValue());
    if (!isset($map[$code])) continue;
    if (isset($nomenclature[$code])) throw new RuntimeException("Kode $code muncul lebih dari sekali.");
    $nomenclature[$code] = [
        'uraian'=>trim((string)$sheet->getCell("H$row")->getValue()),
        'kinerja'=>trim((string)$sheet->getCell("I$row")->getValue()),
        'indikator'=>trim((string)$sheet->getCell("J$row")->getValue()),
        'satuan'=>trim((string)$sheet->getCell("K$row")->getValue()),
    ];
    if (in_array('',$nomenclature[$code],true)) throw new RuntimeException("Nomenklatur $code belum lengkap.");
}
if (count($nomenclature)!==count($map)) throw new RuntimeException('Tiga padanan belum ditemukan dalam Excel.');

$db = DB::getInstance();
[$region,$opd,$year] = $scope = ['76.01','1.03.0.00.0.00.01.0000',2027];
$actor = 'PADANAN_RENSTRA_PUPR_2027';
$condition = 'kd_wilayah=? AND kd_opd=? AND tahun=? AND kd_sub_keg=? AND is_deleted=0';
$db->begin();
try {
    $settings = BudgetScheduleService::settings($db,['kd_wilayah'=>$region,'tahun'=>$year]);
    $prior = BudgetScheduleService::settings($db,['kd_wilayah'=>$region,'tahun'=>2026]);
    if (!$settings || !$prior || !BudgetScheduleService::evaluate('renstra',$prior)['enabled']) {
        throw new RuntimeException('Jadwal Renstra yang berlaku belum ditemukan.');
    }
    if (!$settings['awal_renstra'] && !$settings['akhir_renstra'] && !$settings['kunci']) {
        $changes = ['awal_renstra'=>$prior['awal_renstra'],'akhir_renstra'=>$prior['akhir_renstra'],
            'kunci_renstra'=>0,'username_update'=>$actor];
        $db->update('pengaturan_neo',$changes,'WHERE id=?',[$settings['id']]);
        $settings = array_replace($settings,$changes);
    }
    $status = BudgetScheduleService::evaluate('renstra',$settings);
    if (!$status['enabled']) throw new RuntimeException($status['message']);

    $period = $db->query(
        "SELECT r.id,p.periode_mulai,p.periode_selesai FROM renstra_neo r
         JOIN periode_rpjmd p ON p.id=r.periode_id
         WHERE r.kd_wilayah=? AND r.kd_opd=? AND ? BETWEEN p.periode_mulai AND p.periode_selesai
           AND r.status='aktif' AND r.is_deleted=0 AND p.status_aktif=1 FOR UPDATE",$scope
    )->fetchAll(PDO::FETCH_ASSOC);
    if (count($period)!==1 || (int)$period[0]['periode_mulai']!==2026 || (int)$period[0]['periode_selesai']!==2030) {
        throw new RuntimeException('Renstra aktif 2026–2030 tidak ditemukan secara unik.');
    }
    $renstraId = (int)$period[0]['id'];
    $result = [];
    foreach ($map as $new=>$old) {
        $newRef = $nomenclature[$new];
        $parentCode = substr($new,0,strrpos($new,'.'));
        $parent = $db->query(
            'SELECT sk.kegiatan_renstra_id FROM sub_kegiatan_renstra_neo sk
             JOIN rekening_kegiatan rr ON rr.id=sk.master_sub_kegiatan_id AND rr.kode=?
             JOIN kegiatan_renstra_neo k ON k.id=sk.kegiatan_renstra_id AND k.kode_kegiatan=? AND k.is_deleted=0
             JOIN program_renstra_neo p ON p.id=k.program_id AND p.is_deleted=0
             JOIN sasaran_renstra_neo s ON s.id=p.sasaran_id AND s.is_deleted=0
             JOIN tujuan_renstra_neo t ON t.id=s.tujuan_id AND t.is_deleted=0
             JOIN misi_renstra_neo m ON m.id=t.misi_id AND m.is_deleted=0
             WHERE m.renstra_id=? AND sk.is_deleted=0',[$old,$parentCode,$renstraId]
        )->fetchAll(PDO::FETCH_COLUMN);
        if (count($parent)!==1) throw new RuntimeException("Induk Renstra $old tidak ditemukan secara unik.");
        $parentId = (int)$parent[0];
        $params = [...$scope,$new];
        $target = $db->query("SELECT * FROM renja_sub_kegiatan_kinerja_neo WHERE $condition FOR UPDATE",$params)->fetchAll(PDO::FETCH_ASSOC);
        $meta = $db->query("SELECT * FROM sub_keg_renja_neo WHERE $condition FOR UPDATE",$params)->fetchAll(PDO::FETCH_ASSOC);
        if (count($target)!==1 || count($meta)!==1 || !is_numeric($target[0]['target'])
            || $target[0]['indikator_keluaran']!==$newRef['indikator'] || $target[0]['satuan']!==$newRef['satuan']) {
            throw new RuntimeException("Indikator atau satuan target RKA 2027 tidak cocok dengan nomenklatur $new.");
        }
        $master = $db->query('SELECT * FROM rekening_kegiatan WHERE kode=? AND kd_wilayah=? FOR UPDATE',[$new,$region])->fetchAll(PDO::FETCH_ASSOC);
        if (count($master)>1 || ($master && ($master[0]['level']!=='sub_kegiatan' || $master[0]['parent_kode']!==$parentCode
            || $master[0]['uraian']!==$newRef['uraian'] || (int)$master[0]['status']!==1))) {
            throw new RuntimeException("Master nomenklatur $new berkonflik.");
        }
        $masterId = $master ? (int)$master[0]['id'] : $db->insert('rekening_kegiatan',$newRef+[
            'kode'=>$new,'parent_kode'=>$parentCode,'level'=>'sub_kegiatan','kd_wilayah'=>$region,
            'status'=>1,'username_insert'=>$actor,
        ]);
        $entry = $db->query('SELECT id FROM sub_kegiatan_renstra_neo WHERE kegiatan_renstra_id=? AND master_sub_kegiatan_id=? AND is_deleted=0',
            [$parentId,$masterId])->fetchAll(PDO::FETCH_COLUMN);
        if (count($entry)>1) throw new RuntimeException("Padanan Renstra $new ganda.");
        $id = $entry ? (int)$entry[0] : $db->insert('sub_kegiatan_renstra_neo',[
            'kegiatan_renstra_id'=>$parentId,'master_sub_kegiatan_id'=>$masterId,
            'lokasi'=>$target[0]['lokasi'],'kelompok_sasaran'=>$target[0]['kelompok_sasaran'],
            'indikator_keluaran'=>$newRef['indikator'],'satuan'=>$newRef['satuan'],
            'baseline'=>null,'target_t1'=>null,'target_t2'=>$target[0]['target'],'target_t3'=>null,'target_t4'=>null,
            'target_t5'=>null,'target_akhir'=>null,
            'anggaran_t1'=>null,'anggaran_t2'=>null,'anggaran_t3'=>null,'anggaran_t4'=>null,'anggaran_t5'=>null,
            'keterangan'=>"Padanan nomenklatur 2027 untuk $old. Nama, indikator, dan satuan dari Nomenklatur RKPD 2027. Target 2027 dari RKA SIPD; pagu tercatat di dokumen tahunan.",
            'username_insert'=>$actor,
        ]);
        if ($target[0]['sub_kegiatan_renstra_id'] && (int)$target[0]['sub_kegiatan_renstra_id']!==$id) {
            throw new RuntimeException("Target Renja $new sudah tertaut ke padanan lain.");
        }
        $db->update('renja_sub_kegiatan_kinerja_neo',['sub_kegiatan_renstra_id'=>$id,'username_update'=>$actor],'WHERE id=?',[$target[0]['id']]);
        $json = json_decode($meta[0]['keterangan_json'],true,512,JSON_THROW_ON_ERROR);
        $json['padanan_renstra'] = ['kode_lama'=>$old,'kode_2027'=>$new,'renstra_sub_kegiatan_id'=>$id,'sumber'=>'Nomenklatur RKPD Tahun 2027'];
        $db->update('sub_keg_renja_neo',[
            'keterangan_json'=>json_encode($json,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'username_update'=>$actor,
        ],'WHERE id=?',[$meta[0]['id']]);
        foreach (['renja_neo','rka_neo','dpa_neo'] as $table) {
            $total = $db->query("SELECT COALESCE(SUM(jumlah),0) FROM `$table` WHERE $condition",$params)->fetchColumn();
            if ((float)$total!==(float)$meta[0]['jumlah_pagu']) throw new RuntimeException("Pagu $table berbeda untuk $new.");
        }
        $result[] = ['padanan'=>$old,'kode'=>$new,'renstra_sub_kegiatan_id'=>$id,'target'=>$target[0]['target'],'satuan'=>$newRef['satuan'],'pagu'=>$meta[0]['jumlah_pagu']];
    }
    in_array('--apply',$argv,true) ? $db->commit() : $db->rollback();
    echo json_encode(['disimpan'=>in_array('--apply',$argv,true),'jadwal'=>$status['message'],'subkegiatan'=>$result],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
