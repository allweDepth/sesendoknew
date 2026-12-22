<?php
require_once __DIR__.'/../app/Services/ContractAddendumService.php';
require_once __DIR__.'/../app/Core/RequestGuard.php';
require_once __DIR__.'/../app/Services/KontrakRealisasiService.php';

function checkAddendum(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function rejectedAddendum(callable $operation, string $message): void
{
    try {
        $operation();
    } catch (InvalidArgumentException | DomainException | ContractAssignmentAccessDenied $error) {
        checkAddendum(str_contains($error->getMessage(), $message), $error->getMessage());
        return;
    }
    throw new RuntimeException('Seharusnya ditolak: '.$message);
}

$db = DB::getInstance();
$user = ['username'=>'test_addendum','type_user'=>'admin_opd','kd_wilayah'=>'ADDENDUM_TEST','kd_opd'=>'ADDENDUM_TEST','tahun'=>2026];
$budget = $db->insert('dpa_neo',[
    'kd_wilayah'=>$user['kd_wilayah'], 'kd_opd'=>$user['kd_opd'], 'tahun'=>2026,
    'kd_sub_keg'=>'ADDENDUM_TEST','kd_akun'=>'5.2','jumlah'=>2000,'setujui'=>1,'kunci'=>1,
]);
$contract = 0;
$vendor = 0;
$budgetTwo = 0;
$multi = 0;
try {
    $vendor = $db->insert('rekanan_neo',['kd_wilayah'=>$user['kd_wilayah'],'nama_perusahaan'=>'Vendor QA',
        'alamat'=>'QA','npwp'=>'000','direktur'=>'QA','username_insert'=>$user['username']]);
    $contract = $db->insert('kontrak_neo', [
    'kd_wilayah'=>$user['kd_wilayah'], 'kd_opd'=>$user['kd_opd'], 'tahun'=>2026,
    'nomor_kontrak'=>'TEST-'.bin2hex(random_bytes(8)), 'tanggal_kontrak'=>'2026-10-01', 'tanggal_selesai'=>'2026-12-31',
        'nilai_kontrak'=>1000, 'jenis_pengadaan'=>'PEKERJAAN_KONSTRUKSI', 'bentuk_kontrak'=>'SPK',
        'tahap'=>'dpa','anggaran_id'=>$budget,'kd_sub_keg'=>'ADDENDUM_TEST','rekanan_id'=>$vendor,
    ]);
    $rabId = $db->insert('rab_paket_neo', [
        'kontrak_id'=>$contract,'tahun'=>2026,'id_renja_p'=>0,'id_dpa'=>0,'id_dppa'=>0,'nomor'=>'1','uraian'=>'Pekerjaan uji',
        'satuan'=>'m','vol_negoisasi'=>10,'harga_sat_negoisasi'=>100,'pajak'=>0,'jumlah_negoisasi'=>1000,'username_insert'=>$user['username'],
    ]);
    $admin = new ContractAddendumService($user);
    $finance = new KontrakRealisasiService($user);
    $signer = new ContractAddendumService(array_replace($user,['type_user'=>'kepala_opd']));
    $outsider = new ContractAddendumService(array_replace($user,['kd_opd'=>'OUTSIDE']));
    $viewer = new ContractAddendumService(array_replace($user,['type_user'=>'tapd']));
    rejectedAddendum(fn() => $outsider->read($contract), 'lingkup');
    rejectedAddendum(fn() => $viewer->mutate($contract,['action'=>'create'],null), 'hanya dapat melihat');

    $id = $admin->mutate($contract,['action'=>'create','nomor'=>'ADD-1','tanggal'=>'2026-11-01'],null);
    $row = $admin->read($contract,$id)['addendum'];
    checkAddendum(count($row['rab_awal']) === 1, 'RAB negosiasi awal tersalin');
    rejectedAddendum(fn() => $admin->mutate($contract,['action'=>'create'],null), 'Selesaikan penyusunan');
    $mutate = static function (ContractAddendumService $service, string $action, array $input = []) use ($contract,$id): int {
        $version = $service->read($contract,$id)['addendum']['versi'];
        return $service->mutate($contract,$input+['id'=>$id,'action'=>$action,'versi'=>$version],null);
    };
    $mutate($admin,'save',[
        'nomor'=>'ADD-1','tanggal'=>'2026-11-01','jenis'=>['volume'],'alasan'=>'Hasil pengukuran',
        'pasal'=>'Lampiran volume','sebelum'=>'10 m','sesudah'=>'11 m','verifikator'=>'Tim teknis','kompetisi'=>true,
    ]);
    rejectedAddendum(fn() => $admin->mutate($contract,['id'=>$id,'action'=>'delete','versi'=>1],null), 'Data telah berubah');
    rejectedAddendum(fn() => $mutate($admin,'finalize'), 'Finalisasi tersedia');
    rejectedAddendum(fn() => $mutate($signer,'finalize'), 'RAB hasil negosiasi');
    $proposal = array_replace($row['rab_awal'][0],['volume'=>12]);
    $mutate($admin,'proposal',['rows'=>[$proposal]]);
    $mutate($admin,'negotiation',['rows'=>[$proposal]]);
    rejectedAddendum(fn() => $mutate($signer,'finalize'), '10%');
    $mutate($admin,'negotiation',['rows'=>[array_replace($proposal,['volume'=>11])]]);
    rejectedAddendum(fn() => $mutate($signer,'finalize'), 'Berkas wajib');

    $state = $admin->read($contract,$id);
    checkAddendum($state['checklist']['lapangan'][1] && $state['checklist']['anggaran'][1], 'Kelengkapan konstruksi dan kenaikan nilai');
    foreach ($state['checklist'] as $category=>[$label,$required]) {
        if (!$required) continue;
        $db->insert('kontrak_addendum_file_neo', [
            'addendum_id'=>$id,'kategori'=>$category,'judul'=>$label,'nama_file'=>'test.pdf',
            'mime'=>'application/pdf','ukuran'=>4,'isi'=>"%PDF",'username_update'=>$user['username'],
        ]);
    }
    $files = $admin->read($contract,$id)['files'];
    checkAddendum($viewer->download($contract,$id,(int)$files[0]['id'])['isi'] === '%PDF', 'Berkas dapat diunduh dalam lingkup');
    rejectedAddendum(fn() => $outsider->download($contract,$id,(int)$files[0]['id']), 'lingkup');
    $mutate($admin,'file-save',['file_id'=>$files[0]['id'],'kategori'=>$files[0]['kategori'],'judul'=>'Revisi judul']);
    checkAddendum($admin->read($contract,$id)['files'][0]['judul'] === 'Revisi judul', 'Metadata berkas tersimpan');

    $mutate($signer,'finalize');
    $firstArchive = $admin->read($contract,$id)['addendum'];
    checkAddendum($firstArchive['status'] === 'FINAL', 'Addendum final');
    $afterFirst = $finance->delivery($contract);
    checkAddendum((float)$afterFirst['contract']['nilai_kontrak'] === 1100.0, 'Nilai kontrak setelah addendum pertama');
    checkAddendum((int)$afterFirst['rab'][0]['id'] === (int)$rabId && (float)$afterFirst['rab'][0]['vol_negoisasi'] === 11.0,
        'ID jadwal dipertahankan dan RAB pertama aktif');
    checkAddendum((float)$afterFirst['rab_awal'][0]['vol_negoisasi'] === 10.0, 'RAB asli tidak tertimpa');
    $alloc = $finance->realizationItems($contract)['items'][0]['id'] ?? 0;
    checkAddendum((int)$alloc > 0, 'Kontrak lama mengambil uraian DPA induk yang sah');
    $finance->saveRealization(['contract_id'=>$contract,'tanggal'=>'2026-11-01','uraian_transaksi'=>'Uji realisasi sebelum ADD-2'],[
        ['tahap'=>'dpa','anggaran_id'=>$budget,'jumlah'=>1050],
    ]);
    $actualBefore = $db->query('SELECT * FROM daftar_realisasi_neo WHERE kontrak_id=? ORDER BY id',[$contract])->fetchAll();
    checkAddendum(count($actualBefore) === 1 && (int)$actualBefore[0]['id_uraian_paket'] === (int)$alloc,'Realisasi memakai nilai dan ID alokasi baru');
    rejectedAddendum(fn()=>$finance->saveRabTotal($contract,'negoisasi',1100),'melalui addendum');

    rejectedAddendum(fn() => $mutate($admin,'file-delete',['file_id'=>$files[0]['id']]), 'bersifat arsip');
    $next = $admin->mutate($contract,['action'=>'create','nomor'=>'ADD-2','tanggal'=>'2026-11-02'],null);
    $second = $admin->read($contract,$next)['addendum'];
    checkAddendum((float)$second['nilai_awal'] === 1000.0 && (float)$second['nilai_sebelum'] === 1100.0, 'Dasar nilai kumulatif');
    checkAddendum((float)$second['rab_sebelum'][0]['volume'] === 11.0 && (float)$second['rab_awal'][0]['volume'] === 10.0, 'Snapshot berantai');
    $nextMutation = static function (ContractAddendumService $service, string $action, array $input = []) use ($contract,$next): int {
        $version = $service->read($contract,$next)['addendum']['versi'];
        return $service->mutate($contract,$input+['id'=>$next,'action'=>$action,'versi'=>$version],null);
    };
    $nextMutation($admin,'save',[
        'nomor'=>'ADD-2','tanggal'=>'2026-11-02','jenis'=>['volume'],'alasan'=>'Hasil evaluasi kedua',
        'pasal'=>'Lampiran volume','sebelum'=>'11 m','sesudah'=>'10,8 m','verifikator'=>'Tim teknis','kompetisi'=>true,'scm'=>true,
    ]);
    $nextMutation($admin,'document-data',['tingkat_scm'=>'3']);
    $nextMutation($admin,'document-data',[
        'nomor_peringatan_3'=>'PK-III', 'tanggal_peringatan_3'=>'2026-11-01', 'progres_realisasi_3'=>'87.25',
        'target_uji_3'=>'100','hasil_uji_3'=>'100','tempat_scm_3'=>'Kantor PPK',
    ]);
    $critical = $admin->read($contract,$next);
    checkAddendum($critical['tingkat_scm'] === 3 && isset($critical['dokumen']['peringatan_1'],$critical['dokumen']['scm_3']) &&
        $critical['checklist']['scm_3'][1] && $critical['addendum']['perubahan']['data_dokumen']['hasil_uji_3'] === '100',
        'Surat peringatan dan kelengkapan SCM mengikuti tingkat yang dipilih');
    checkAddendum($critical['sumber_dokumen']['surat_awal_1'][0] === 'FRM-01 / SOP/UPM/DJBM-110 Rev.02' &&
        $critical['sumber_dokumen']['peringatan_1'][0] === 'FRM-05 / SOP/UPM/DJBM-110 Rev.02' &&
        $critical['sumber_dokumen']['uji_scm_3'][0] === 'FRM-12 / SOP/UPM/DJBM-110 Rev.02' &&
        !$critical['checklist']['peringatan_3'][1], 'Urutan surat peringatan dan evaluasi mengikuti lampiran Rev.02');
    rejectedAddendum(fn()=>$admin->documentPdf($contract,$next,'peringatan_3',true),'target uji coba tidak tercapai');
    $nextMutation($admin,'negotiation',['rows'=>[array_replace($proposal,['volume'=>10])]]);
    foreach ($admin->read($contract,$next)['checklist'] as $category=>[$label,$required]) {
        if (!$required) continue;
        $db->insert('kontrak_addendum_file_neo',[
            'addendum_id'=>$next,'kategori'=>$category,'judul'=>$label,'nama_file'=>'test.pdf',
            'mime'=>'application/pdf','ukuran'=>4,'isi'=>'%PDF','username_update'=>$user['username'],
        ]);
    }
    rejectedAddendum(fn()=>$nextMutation($signer,'finalize'),'lebih kecil dari realisasi');
    checkAddendum((int)$finance->delivery($contract)['addendum_berlaku']['id'] === $id,'Finalisasi gagal mempertahankan addendum aktif');
    $nextMutation($admin,'negotiation',['rows'=>[array_replace($proposal,['volume'=>10.8])]]);
    $nextMutation($signer,'finalize');
    $afterSecond = $finance->realizationItems($contract);
    checkAddendum((int)$afterSecond['addendum_berlaku']['id'] === $next,'RAB terbaru berlaku di Realisasi');
    checkAddendum((float)$afterSecond['rab_berlaku'][0]['vol_negoisasi'] === 10.8 &&
        (float)$afterSecond['items'][0]['nilai_kontrak'] === 1080.0 && (float)$afterSecond['items'][0]['realisasi'] === 1050.0,
        'RAB dan alokasi terbaru berlaku untuk transaksi baru');
    checkAddendum($admin->read($contract,$id)['addendum'] === $firstArchive,'Riwayat ADD-1 utuh setelah finalisasi ADD-2');
    checkAddendum($db->query('SELECT * FROM daftar_realisasi_neo WHERE kontrak_id=? ORDER BY id',[$contract])->fetchAll() === $actualBefore,
        'Transaksi lama tidak berubah');
    $available = $finance->availableItems('',0,'ADDENDUM_TEST',50);
    $budgetRow = current(array_filter($available,static fn($row)=>(int)$row['anggaran_id'] === (int)$budget));
    checkAddendum((float)($budgetRow['pagu_tersedia'] ?? 0) === 920.0, 'Anggaran membaca alokasi ADD-2 untuk paket lain');
    rejectedAddendum(fn()=>$finance->saveRealization(['contract_id'=>$contract,'tanggal'=>'2026-11-02','uraian_transaksi'=>'Melampaui revisi'],
        [['tahap'=>'dpa','anggaran_id'=>$budget,'jumlah'=>31]]),'melebihi nilai kontrak');
    $finance->saveRealization(['contract_id'=>$contract,'tanggal'=>'2026-11-02','uraian_transaksi'=>'Sesuai batas revisi'],
        [['tahap'=>'dpa','anggaran_id'=>$budget,'jumlah'=>30]]);


    $budgetTwo = $db->insert('dpa_neo',[
        'kd_wilayah'=>$user['kd_wilayah'],'kd_opd'=>$user['kd_opd'],'tahun'=>2026,
        'kd_sub_keg'=>'ADDENDUM_TEST','jumlah'=>1000,'setujui'=>1,'kunci'=>1,
    ]);
    $multi = $db->insert('kontrak_neo',[
        'kd_wilayah'=>$user['kd_wilayah'],'kd_opd'=>$user['kd_opd'],'tahun'=>2026,
        'nomor_kontrak'=>'TEST-MULTI-'.bin2hex(random_bytes(6)),'tanggal_kontrak'=>'2026-10-01','tanggal_selesai'=>'2026-12-31',
        'nilai_kontrak'=>1000,'jenis_pengadaan'=>'PEKERJAAN_KONSTRUKSI','bentuk_kontrak'=>'SPK',
        'tahap'=>'dpa','anggaran_id'=>$budgetTwo,'kd_sub_keg'=>'ADDENDUM_TEST','rekanan_id'=>$vendor,
    ]);
    $multiItems = [];
    foreach ([$budget=>[2000,150],$budgetTwo=>[1000,850]] as $source=>[$pagu,$value]) {
        $multiItems[] = $db->insert('kontrak_item_neo',[
            'kontrak_id'=>$multi,'tahap'=>'dpa','anggaran_id'=>$source,'kd_wilayah'=>$user['kd_wilayah'],
            'kd_opd'=>$user['kd_opd'],'tahun'=>2026,'kd_sub_keg'=>'ADDENDUM_TEST','kd_akun'=>'5.2',
            'uraian'=>'Uraian QA '.$source,'pagu'=>$pagu,'nilai_kontrak'=>$value,
        ]);
    }
    $oldFinal = $db->insert('kontrak_addendum_neo',[
        'kontrak_id'=>$multi,'urutan'=>1,'nomor'=>'LEGACY-1','tanggal'=>'2026-11-05','status'=>'FINAL','nilai_awal'=>1000,
        'nilai_sebelum'=>1000,'nilai_final'=>1100,'profil'=>json_encode($row['profil']),
        'rab_awal'=>'[]','rab_sebelum'=>'[]','rab_usulan'=>'[]',
        'rab_negosiasi'=>json_encode([array_replace($proposal,['volume'=>11,'jumlah'=>1100])]),
        'perubahan'=>'{}','username_insert'=>$user['username'],'username_update'=>$user['username'],
    ]);
    $legacyArchive = $admin->read($multi,$oldFinal)['addendum'];
    $legacy = ['id'=>$oldFinal,'versi'=>$legacyArchive['versi'],'action'=>'apply-legacy'];
    checkAddendum((int)$admin->read($multi,$oldFinal)['sinkronisasi_tertunda'] === (int)$oldFinal,'Arsip lama ditandai belum diterapkan');
    rejectedAddendum(fn()=>$signer->mutate($multi,$legacy,null),'pembagian nilai baru');
    rejectedAddendum(fn()=>$signer->mutate($multi,$legacy+['alokasi'=>[$multiItems[0]=>50,$multiItems[1]=>1050]],null),
        'melampaui pagu tersedia');
    checkAddendum($finance->realizationItems($multi)['addendum_berlaku'] === null,'Penolakan pagu membatalkan penerapan');
    $signer->mutate($multi,$legacy+['alokasi'=>[$multiItems[0]=>200,$multiItems[1]=>900]],null);
    $multiActive = $finance->realizationItems($multi);
    checkAddendum(count($multiActive['items']) === 2 && (float)$multiActive['contract']['nilai_kontrak'] === 1100.0 &&
        (float)$multiActive['items'][0]['nilai_kontrak']+(float)$multiActive['items'][1]['nilai_kontrak'] === 1100.0,
        'Pembagian nilai ke dua rekening berlaku');
    rejectedAddendum(fn()=>$finance->saveRealization(['contract_id'=>$multi,'tanggal'=>'2026-11-06','uraian_transaksi'=>'Melampaui alokasi pertama'],
        [['tahap'=>'dpa','anggaran_id'=>$budget,'jumlah'=>201]]),'melebihi alokasi addendum');
    checkAddendum($admin->read($multi,$oldFinal)['addendum'] === $legacyArchive,'Penerapan arsip lama tidak menulis ulang datanya');

    foreach (['surat','penugasan','pemeriksaan','justek','laporan_pengawas','uji_kewenangan','rab_perubahan','cco',
              'negosiasi','addendum','matriks','surat_awal_1','peringatan_1','peringatan_3','scm_3','rencana_scm_3','hadir_scm_3','uji_scm_3',
              'laporan_scm_3','simak_scm_3','pertimbangan_scm_3'] as $kind) {
        checkAddendum(str_starts_with($viewer->documentPdf($contract,$next,$kind), '%PDF-'), 'PDF perubahan: '.$kind);
    }
    rejectedAddendum(fn()=>$outsider->documentPdf($contract,$next,'addendum'), 'lingkup');
    rejectedAddendum(fn()=>$viewer->documentPdf($contract,$next,'kesempatan'), 'tidak tersedia');

    $opportunity = $admin->mutate($contract,[
        'action'=>'create','mode'=>'kesempatan','nomor'=>'ADD-3','tanggal'=>'2026-12-30',
    ],null);
    $opportunityMutation = static function (ContractAddendumService $service, string $action, array $input = []) use ($contract,$opportunity): int {
        $version = $service->read($contract,$opportunity)['addendum']['versi'];
        return $service->mutate($contract,$input+['id'=>$opportunity,'action'=>$action,'versi'=>$version],null);
    };
    $terms = [
        'nomor'=>'ADD-3','tanggal'=>'2026-12-30','jenis'=>['jadwal'],'kesempatan'=>true,'kompetisi'=>true,
        'alasan'=>'Progres fisik 85%', 'pasal'=>'Pasal jadwal', 'sebelum'=>'31 Desember 2026',
        'sesudah'=>'20 Januari 2027', 'dasar_khusus'=>'Pasal 56 dan penetapan PPK PK-1',
    ];
    $opportunityMutation($admin,'save',['tanggal_selesai'=>'2027-02-20']+$terms);
    $opportunityMutation($admin,'document-data',[
        'aturan'=>'lkpp_2026','nomor_surat'=>'V-1','nomor_justek'=>'JT-1','nomor_kesempatan'=>'PK-1',
        'tanggal_progres'=>'2026-12-29','progres'=>'85','sisa'=>'Penyelesaian bahu jalan',
        'analisis'=>'Alat dan tenaga tersedia','rencana'=>'Target mingguan terlampir',
        'denda'=>'1‰ per hari dari dasar dalam SSKK','jaminan_pelaksanaan'=>'Sesuai klausul SPK',
    ]);
    rejectedAddendum(fn()=>$opportunityMutation($signer,'finalize'),'50 hari');
    $opportunityMutation($admin,'save',['tanggal_selesai'=>'2027-01-20','tanggal'=>'2027-01-01']+$terms);
    rejectedAddendum(fn()=>$opportunityMutation($signer,'finalize'),'sebelum masa pelaksanaan');
    $opportunityMutation($admin,'save',['tanggal_selesai'=>'2027-01-20']+$terms);
    rejectedAddendum(fn()=>$opportunityMutation($signer,'finalize'),'penganggaran');
    $opportunityMutation($admin,'document-data',['dana_lintas_tahun'=>'Bukti pendanaan 2027 terlampir']);
    $opportunityMutation($admin,'document-data',['tanggal_akhir_jaminan'=>'2027-01-19']);
    rejectedAddendum(fn()=>$opportunityMutation($signer,'finalize'),'Masa berlaku jaminan');
    $opportunityMutation($admin,'document-data',[
        'tanggal_akhir_jaminan'=>'2027-01-20','tanggal_justek'=>'2026-12-29',
        'catatan_justek'=>'Hasil verifikasi sumber daya telah dicatat dalam berita acara.',
    ]);
    $state = $admin->read($contract,$opportunity);
    checkAddendum($state['jadwal_kesempatan']['hari'] === 20 && $state['checklist']['anggaran'][1] &&
        $state['checklist']['justek'][1], 'Jadwal dan berkas pemberian kesempatan lintas tahun');
    checkAddendum($state['addendum']['perubahan']['data_dokumen']['catatan_justek'] ===
        'Hasil verifikasi sumber daya telah dicatat dalam berita acara.', 'Isi hasil edit dokumen justifikasi tersimpan');
    rejectedAddendum(fn()=>$opportunityMutation($signer,'finalize'),'Berkas wajib');
    foreach (['surat','progres','justek','jadwal','denda_jaminan','kesempatan','addendum'] as $kind) {
        checkAddendum(str_starts_with($viewer->documentPdf($contract,$opportunity,$kind), '%PDF-'), 'PDF pemberian kesempatan: '.$kind);
    }
    rejectedAddendum(fn()=>$viewer->documentPdf($contract,$opportunity,'justek',true), 'pengelola addendum');
    checkAddendum(str_starts_with($admin->documentPdf($contract,$opportunity,'justek',true), '%PDF-'),
        'Pengelola dapat mencetak naskah untuk tanda tangan');
    foreach ($state['checklist'] as $category=>[$label,$required]) {
        if (!$required) continue;
        $db->insert('kontrak_addendum_file_neo', [
            'addendum_id'=>$opportunity,'kategori'=>$category,'judul'=>$label,'nama_file'=>'test.pdf',
            'mime'=>'application/pdf','ukuran'=>4,'isi'=>'%PDF','username_update'=>$user['username'],
        ]);
    }
    $opportunityMutation($signer,'finalize');
    $following = $admin->mutate($contract,[
        'action'=>'create','mode'=>'kesempatan','nomor'=>'ADD-4','tanggal'=>'2027-01-19',
    ],null);
    $followingSchedule = $admin->read($contract,$following)['jadwal_kesempatan'];
    checkAddendum($followingSchedule['tahap'] === 2 && $followingSchedule['batas_awal'] === '2027-01-20',
        'Kesempatan kedua memakai batas pertama');

    $profile = ContractAddendumPolicy::profile([
        'cara_pengadaan'=>'SWAKELOLA','tipe_swakelola'=>'I','bentuk_kontrak'=>null,'jenis_kontrak'=>null,
        'jenis_pengadaan'=>'JASA_LAINNYA','nomor_kontrak'=>'SW','tanggal_kontrak'=>'2026-10-01',
        'uraian_kontrak'=>'Uji','nama_ppk'=>null,'nama_penyedia'=>null,
    ]);
    $sw = ContractAddendumPolicy::checklist($profile,['jenis'=>['jadwal']],1000,1000,1000);
    checkAddendum($sw['pengawas'][1] && !$sw['ba_negosiasi'][1] && !isset($sw['lapangan']), 'Kelengkapan Swakelola Tipe I');
    $swDocs = ContractAddendumPolicy::documents($profile,['jenis'=>['jadwal']],false);
    checkAddendum(isset($swDocs['usulan_swakelola'],$swDocs['reviu_swakelola'],$swDocs['justek'],$swDocs['jadwal']) &&
        !isset($swDocs['kesempatan']), 'Keluaran perubahan Swakelola mengikuti jenis perubahan');
    checkAddendum(RequestGuard::requiresPost(['KontrakController','addendumMutate']), 'Mutasi addendum mewajibkan POST');
    echo "PASS: adendum, pemberian kesempatan, RAB, alokasi, realisasi, akses, arsip, dan PDF.\n";
} finally {
    $db->query('DELETE FROM laporan_keuangan_transaksi_neo WHERE kontrak_id=?',[$contract]);
    $db->query('DELETE FROM daftar_realisasi_neo WHERE kontrak_id=?',[$contract]);
    foreach ([$contract,$multi] as $testContract) {
        $db->query('DELETE FROM kontrak_item_neo WHERE kontrak_id=?',[$testContract]);
        $db->query('DELETE FROM kontrak_addendum_neo WHERE kontrak_id=?',[$testContract]);
        $db->query('DELETE FROM rab_paket_neo WHERE kontrak_id=?',[$testContract]);
        $db->query('DELETE FROM kontrak_neo WHERE id=?',[$testContract]);
    }
    $db->query('DELETE FROM dpa_neo WHERE id=?',[$budget]);
    $db->query('DELETE FROM dpa_neo WHERE id=?',[$budgetTwo]);
    $db->query('DELETE FROM rekanan_neo WHERE id=?',[$vendor]);
}
