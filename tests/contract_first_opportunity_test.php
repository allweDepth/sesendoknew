<?php
require_once __DIR__.'/../app/Services/ContractAddendumService.php';

function verifyKs(bool $condition, string $description): void
{
    if (!$condition) throw new RuntimeException($description);
}

function rejectKs(callable $call, string $reason): void
{
    try {
        $call();
    } catch (InvalidArgumentException | DomainException | ContractAssignmentAccessDenied $error) {
        verifyKs(str_contains($error->getMessage(), $reason), $error->getMessage());
        return;
    }
    throw new RuntimeException('Operasi seharusnya ditolak: '.$reason);
}

$db = DB::getInstance();
$user = ['username'=>'test_pk03','type_user'=>'kepala_opd','kd_wilayah'=>'76.01','kd_opd'=>'1.03.0.00.0.00.01.0000','tahun'=>2026];
$scope = array_intersect_key($user,array_flip(['kd_wilayah','kd_opd','tahun']));
$token = 'KSQA-'.bin2hex(random_bytes(5));
$budget = $contract = $vendor = $id = 0;
try {
    $budget = $db->insert('dpa_neo',$scope + [
        'kd_sub_keg'=>$token,'kd_akun'=>'5.2','jumlah'=>1000,'setujui'=>1,'kunci'=>1,
    ]);
    $vendor = $db->insert('rekanan_neo',[
        'kd_wilayah'=>$user['kd_wilayah'],'nama_perusahaan'=>'PT Uji KS','alamat'=>'Pasangkayu','direktur'=>'Budi',
        'jabatan'=>'Direktur','npwp'=>'000','username_insert'=>$user['username'],
    ]);
    $contract = $db->insert('kontrak_neo',$scope + [
        'nomor_kontrak'=>$token,'uraian_kontrak'=>'Peningkatan jalan uji KS','tanggal_kontrak'=>'2026-10-04',
        'tanggal_selesai'=>'2026-12-18','nilai_kontrak'=>1000,'jenis_pengadaan'=>'PEKERJAAN_KONSTRUKSI',
        'bentuk_kontrak'=>'SPK','tahap'=>'dpa','anggaran_id'=>$budget,'kd_sub_keg'=>$token,'rekanan_id'=>$vendor,
    ]);
    $db->insert('rab_paket_neo',[
        'kontrak_id'=>$contract,'tahun'=>2026,'id_renja_p'=>0,'id_dpa'=>0,'id_dppa'=>0,'nomor'=>'1',
        'uraian'=>'Pekerjaan uji','satuan'=>'m','vol_negoisasi'=>10,'harga_sat_negoisasi'=>100,
        'pajak'=>0,'jumlah_negoisasi'=>1000,'username_insert'=>$user['username'],
    ]);
    $service = new ContractAddendumService($user);
    $id = $service->mutate($contract,[
        'action'=>'create','mode'=>'kesempatan','nomor'=>$token.'/ADD','tanggal'=>'2026-12-17',
    ],null);
    $read = static fn()=>$service->read($contract,$id);
    $save = static fn($action,$input=[],$version=null)=>$service->mutate($contract,$input + [
        'action'=>$action,'id'=>$id,'versi'=>$version ?? $read()['addendum']['versi'],
    ],null);
    $save('save',['nomor'=>$token.'/ADD','tanggal'=>'2026-12-17','jenis'=>['jadwal'],'tanggal_selesai'=>'2027-01-17',
        'kesempatan'=>true,'kompetisi'=>true,'alasan'=>'Penyedia dapat menyelesaikan pekerjaan.',
        'pasal'=>'SSKK tentang masa pelaksanaan','sebelum'=>'Sampai 18 Desember 2026','sesudah'=>'Kesempatan sampai 17 Januari 2027',
        'dasar_khusus'=>'Pasal 56 dan keputusan berdasarkan KS-05']);
    verifyKs($read()['sop_pk03_tersedia'] && !$read()['formulir_ks'], 'Pilihan SOP tersedia per paket.');
    rejectKs(fn()=>$service->documentPdf($contract,$id,'ks03'), 'tidak tersedia');
    $version = $read()['addendum']['versi'];
    $save('ks-settings',['sop_pk03'=>'1']);
    rejectKs(fn()=>$save('ks-settings',['sop_pk03'=>'0'],$version), 'telah berubah');
    $state = $read();
    verifyKs(count($state['formulir_ks']) === 19 && !isset($state['dokumen']['addendum']), 'Semua varian tersedia dalam daftar formulir KS.');
    verifyKs(count($state['alur_ks']) === 21 && $state['alur_ks'][20][0] === 'K20', 'Matriks SOP tersedia per paket.');
    verifyKs(!$state['checklist']['ks07'][1] && !$state['checklist']['ks18'][1], 'Telaah bersyarat dan penutupan tidak menahan finalisasi.');
    $form = static fn($kind,$values=[],$tables=[])=>$save('ks-data',compact('kind','values','tables'));
    $save('document-data',['aturan'=>'lkpp_2026','progres'=>'75']);
    rejectKs(fn()=>$form('ks10',[],['kelengkapan'=>[['NA','']]]), 'Sertakan alasan');
    $form('ks05',['nomor'=>'JT/KS-QA','tanggal'=>'2026-12-16','keputusan'=>'tidak_layak','alasan'=>'Belum terbukti cukup.']);
    $form('ks14',['nomor'=>'TOLAK/KS-QA','tanggal'=>'2026-12-17','alasan'=>'Kecukupan peralatan belum terverifikasi.',
        'tindak_lanjut'=>'Evaluasi sesuai SSKK.']);
    verifyKs(str_starts_with($service->documentPdf($contract,$id,'ks14',true),'%PDF-'), 'Surat keputusan menolak dapat dicetak.');
    $form('ks02',['nomor'=>'OP/KS-QA','tanggal'=>'2026-12-14'],['opname'=>[['Segmen 1','10','7.5','2.5','m','250']]]);
    $form('ks03',['nomor'=>'REQ/KS-QA','tanggal'=>'2026-12-15','usulan'=>'30']);
    $form('ks04',[],['percepatan'=>[['Segmen 1','2.5 m','1 m','3','19–21 Desember','1 regu']]]);
    $form('ks05',['nomor'=>'JT/KS-QA','tanggal'=>'2026-12-16','keputusan'=>'layak','durasi'=>'30','alasan'=>'Peralatan telah tersedia.']);
    $form('ks06',['kesimpulan'=>'Tersedia sesuai telaah anggaran.']);
    $form('ks08',['klausul'=>'SSKK 46.2','nilai'=>'1000','dasar'=>'partial'],[
        'bagian'=>[['Segmen 1','1000','18 Desember 2026','Dapat digunakan','BAST']],
    ]);
    $form('ks09',['nomor'=>'BA/KS-QA','tanggal'=>'2026-12-17','sepakat'=>'Sesuai jadwal percepatan.']);
    $form('ks11a',['tempat'=>'Pasangkayu','dasar_ppk'=>'SK 1/2026','dasar_penyedia'=>'Akta 2/2026',
        'kegiatan'=>'Penyelenggaraan Jalan Kabupaten','sumber_dana'=>'APBD Kabupaten Pasangkayu',
        'jaminan'=>'tidak_wajib','telaah'=>'Telaah TA 2026–2027.']);
    verifyKs($read()['varian_ks'] === 'ks11a','Varian mengikuti pilihan dasar denda pada KS-08.');
    rejectKs(fn()=>$service->documentPdf($contract,$id,'ks11b',true), 'Simpan dasar denda');
    rejectKs(fn()=>$service->documentPdf($contract,$id,'ks14',true), 'keputusan tidak layak');
    $other = new ContractAddendumService(array_replace($user,['kd_opd'=>'OUTSIDE']));
    rejectKs(fn()=>$other->documentPdf($contract,$id,'ks11a',false,'word'), 'lingkup');
    foreach ($read()['formulir_ks'] as $kind=>$schema) {
        verifyKs(str_starts_with($service->documentPdf($contract,$id,$kind),'%PDF-'), 'PDF '.$schema['code']);
    }
    $pdf = $service->documentPdf($contract,$id,'ks11a',true);
    $word = $service->documentPdf($contract,$id,'ks11a',false,'word');
    $file = tempnam(sys_get_temp_dir(),'ks-qa-');
    try {
        file_put_contents($file,$word);
        $archive = new ZipArchive();
        verifyKs($archive->open($file,ZipArchive::RDONLY) === true, 'Word berupa paket OOXML.');
        $document = $archive->getFromName('word/document.xml');
        $numbering = $archive->getFromName('word/numbering.xml');
        verifyKs(str_contains($document,'w:val="both"') && str_contains($document,'<w:numPr>') &&
            str_contains($document,'Lampiran VI') && str_contains($numbering,'(%1)'), 'Perataan, penomoran asli Word, dan lampiran adendum.');
        $archive->close();
    } finally {
        unlink($file);
    }
    rejectKs(fn()=>$save('finalize'), 'Berkas wajib');
    foreach ($read()['checklist'] as $category=>[$title,$required]) {
        if ($required) $db->insert('kontrak_addendum_file_neo',[
            'addendum_id'=>$id,'kategori'=>$category,'judul'=>$title,'nama_file'=>'ks.pdf','mime'=>'application/pdf',
            'ukuran'=>strlen($pdf),'isi'=>$pdf,'username_update'=>$user['username'],
        ]);
    }
    $save('finalize');
    verifyKs($read()['ks_edit_akhir'], 'Tindak lanjut bisa dicatat setelah finalisasi.');
    $form('ks12',['kesimpulan'=>'Pemantauan telah dilakukan.'],['pemantauan'=>[['2026-12-20','80%','81%','1,9 m','+1%','Lanjutkan']]]);
    rejectKs(fn()=>$form('ks05'), 'bersifat arsip');
    verifyKs($read()['addendum']['perubahan']['data_dokumen']['ks']['ks12']['values']['kesimpulan'] === 'Pemantauan telah dilakukan.',
        'Pemantauan tersimpan tanpa mengubah dokumen keputusan.');
    echo "PASS: format KS-01–KS-18, Word, PDF, akses, finalisasi, dan pemantauan.\n";
} finally {
    if ($id) $db->query('DELETE FROM kontrak_addendum_neo WHERE id=?',[$id]);
    if ($contract) {
        $db->query('DELETE FROM kontrak_item_neo WHERE kontrak_id=?',[$contract]);
        $db->query('DELETE FROM rab_paket_neo WHERE kontrak_id=?',[$contract]);
        $db->query('DELETE FROM kontrak_neo WHERE id=?',[$contract]);
    }
    if ($vendor) $db->query('DELETE FROM rekanan_neo WHERE id=?',[$vendor]);
    if ($budget) $db->query('DELETE FROM dpa_neo WHERE id=?',[$budget]);
}
