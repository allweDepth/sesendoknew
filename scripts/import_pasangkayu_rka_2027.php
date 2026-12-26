<?php
/** Sinkronisasi rincian SIPD RKA PUPR Pasangkayu 2027, dengan rekonsiliasi sebelum commit. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../app/Core/DB.php';

$documents = json_decode(file_get_contents($argv[1] ?? ''),true,512,JSON_THROW_ON_ERROR);
if (count($documents) !== 69 || count(array_unique(array_column($documents,'code'))) !== 69) {
    throw new RuntimeException('Sumber harus berisi 69 subkegiatan unik.');
}
$cents = static fn($amount): int => (int)round((float)$amount*100);
$total = $items = 0;
foreach ($documents as $document) {
    if ($document['code'] !== explode(' ',$document['header']['Sub Kegiatan'])[0]
        || !str_starts_with($document['header']['Organisasi'],'1.03.0.00.0.00.01.0000 ')
        || !preg_match('/^1\.03\.\d{2}\.\d\.\d{2}\.\d{4}$/D',$document['code'])) {
        throw new RuntimeException('Identitas subkegiatan sumber tidak cocok.');
    }
    $detail = array_sum(array_map($cents,array_column($document['details'],'amount')));
    if ($detail !== $cents($document['total'])) throw new RuntimeException('Rincian tidak sama dengan pagu '.$document['code']);
    foreach (['Capaian Program','Masukan','Keluaran','Hasil'] as $kind) {
        if (empty($document['indicators'][$kind])) throw new RuntimeException('Indikator '.$kind.' kosong pada '.$document['code']);
    }
    $total += $detail;
    $items += count($document['details']);
}
if ($total !== 6580231586000 || $items !== 805) throw new RuntimeException('Rekonsiliasi seluruh PDF tidak cocok.');

$db = DB::getInstance();
$scope = ['76.01','1.03.0.00.0.00.01.0000',2027];
[$region,$opd,$year] = $scope;
$actor = 'IMPORT_RKA_SIPD_PUPR_2027';
$source = 'rka_sipd_pdf_2027_20261226';
$condition = 'kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0';
$normalize = static fn($value): string => mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$value)));
$fundIndex = [];
foreach ($db->query('SELECT id,uraian FROM sumber_dana_neo WHERE is_deleted=0 AND disable=0') as $fund) {
    $fundIndex[$normalize($fund['uraian'])][] = (int)$fund['id'];
}
$standards = [];
foreach ($db->query('SELECT id,tipe,uraian,spesifikasi,harga,tkdn FROM master_biaya WHERE kd_wilayah=? AND tahun=? AND is_deleted=0 AND disable=0',[$region,$year]) as $standard) {
    $key = $normalize($standard['uraian']).'|'.$normalize($standard['spesifikasi']).'|'.$cents($standard['harga']);
    $standards[$key][] = $standard;
}
$renstra = [];
foreach ($db->query(
    "SELECT rk.kode, sk.id FROM renstra_neo r JOIN misi_renstra_neo m ON m.renstra_id=r.id AND m.is_deleted=0
     JOIN tujuan_renstra_neo t ON t.misi_id=m.id AND t.is_deleted=0
     JOIN sasaran_renstra_neo s ON s.tujuan_id=t.id AND s.is_deleted=0
     JOIN program_renstra_neo p ON p.sasaran_id=s.id AND p.is_deleted=0
     JOIN kegiatan_renstra_neo k ON k.program_id=p.id AND k.is_deleted=0
     JOIN sub_kegiatan_renstra_neo sk ON sk.kegiatan_renstra_id=k.id AND sk.is_deleted=0
     JOIN rekening_kegiatan rk ON rk.id=sk.master_sub_kegiatan_id
     JOIN periode_rpjmd pr ON pr.id=r.periode_id
     WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.is_deleted=0 AND r.status='aktif'
       AND ? BETWEEN pr.periode_mulai AND pr.periode_selesai", $scope
) as $row) {
    $renstra[$row['kode']][] = (int)$row['id'];
}

$months = array_flip(['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember']);
$matchStandards = 0;
$fundWithoutReference = [];
$missingRenstra = [];
$population = ['kd_wilayah'=>$region,'kd_opd'=>$opd,'tahun'=>$year];
$db->begin();
try {
    $tables = ['renja_neo','rka_neo','dpa_neo'];
    foreach ($tables as $table) {
        $locked = $db->query("SELECT id FROM `$table` WHERE $condition
            AND (COALESCE(username_insert,'')<>? OR kunci=1 OR setujui=1) LIMIT 1 FOR UPDATE",[...$scope,$actor])->fetchColumn();
        if ($locked) throw new RuntimeException("Ada rincian $table di luar impor sebelumnya atau sudah disetujui.");
    }
    $already = (int)$db->query("SELECT COUNT(*) FROM renja_neo WHERE $condition AND source_table=?",[...$scope,$source])->fetchColumn();
    if ($already !== 0) {
        foreach ($tables as $table) {
            $saved = $db->query("SELECT COUNT(*) n,SUM(jumlah) total FROM `$table` WHERE $condition",$scope)->fetch();
            if ((int)$saved['n'] !== $items || $cents($saved['total']) !== $total) throw new RuntimeException('Data impor terbaru sudah ada dengan jumlah berbeda.');
        }
        $db->rollback();
        echo "Dokumen sudah direkonsiliasi dengan sumber; tidak ada baris baru.\n";
        exit;
    }
    foreach (['renja_p_neo','rka_p_neo','dppa_neo','kontrak_neo'] as $table) {
        if ($db->query("SELECT id FROM `$table` WHERE $condition LIMIT 1",$scope)->fetchColumn()) {
            throw new RuntimeException("Ada dokumen turunan 2027 pada $table. Sinkronisasi dihentikan untuk menjaga relasi.");
        }
    }
    foreach ($tables as $table) {
        $db->query("UPDATE `$table` SET is_deleted=1,username_update=? WHERE $condition AND username_insert=?",
            [$actor,...$scope,$actor]);
    }

    $expected = [];
    foreach ($documents as $document) {
        $code = $document['code'];
        $subScope = [...$scope,$code];
        $subCondition = $condition.' AND kd_sub_keg=?';
        $header = $document['header'];
        $labels = [
            'program' => explode(' ',$header['Program'],2),
            'kegiatan' => explode(' ',$header['Kegiatan'],2),
            'sub_kegiatan' => explode(' ',$header['Sub Kegiatan'],2),
        ];
        foreach ($labels as $level=>[$labelCode,$name]) {
            $db->query('INSERT INTO rekening_kegiatan_historis (tahun,kd_wilayah,kode,level,uraian,sumber)
                 VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE uraian=VALUES(uraian),sumber=VALUES(sumber)',
                [$year,$region,$labelCode,$level,$name,'RKA SIPD Pasangkayu 2027']);
        }
        $indicators = $document['indicators'];
        $pagu = $document['total'];
        $expected[$code] = $cents($pagu);
        $period = explode(' s.d. ',$header['Waktu Pelaksanaan']);
        $start = sprintf('%04d-%02d-01',$year,$months[$period[0]]);
        $finish = (new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$months[$period[1]])))->format('Y-m-t');
        $sourceData = json_encode([
            'file'=>$document['filename'],'rka_sipd_kinerja'=>$indicators,
            'alokasi_2026'=>$header['Alokasi 2026'],'alokasi_2028'=>$header['Alokasi 2028'],
            'kelompok_sasaran'=>$header['Kelompok Sasaran'],
        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $output = $indicators['Keluaran'][0];
        $result = $indicators['Hasil'][0];
        foreach ($indicators['Hasil'] as $outcome) {
            if (is_numeric($outcome['target'])) { $result = $outcome; break; }
        }
        $meta = [
            'uraian'=>$labels['sub_kegiatan'][1],'kel_rek'=>$labels['kegiatan'][0],
            'sumber_dana'=>$header['Sumber Pendanaan'],'lokasi'=>$header['Lokasi'],
            'awal_pelaksanaan'=>$start,'akhir_pelaksanaan'=>$finish,
            'jumlah_pagu'=>$pagu,'jumlah_rincian'=>$pagu,
            'tolak_ukur_capaian_keg'=>mb_substr($indicators['Capaian Program'][0]['tolok_ukur'],0,255),
            'target_kinerja_capaian_keg'=>$indicators['Capaian Program'][0]['target_sumber'],
            'tolak_ukur_keluaran'=>mb_substr($output['tolok_ukur'],0,255),'target_kinerja_keluaran'=>$output['target_sumber'],
            'tolak_ukur_hasil'=>mb_substr($result['tolok_ukur'],0,255),'target_kinerja_hasil'=>$result['target_sumber'],
            'keluaran_sub_keg'=>mb_substr($output['tolok_ukur'],0,255),
            'keterangan_json'=>$sourceData,'username_update'=>$actor,
        ];
        $existing = $db->query("SELECT id,username_insert,kunci,setujui FROM sub_keg_renja_neo WHERE $subCondition FOR UPDATE",$subScope)->fetchAll();
        if (count($existing)>1 || ($existing && ($existing[0]['username_insert']!==$actor || $existing[0]['kunci'] || $existing[0]['setujui']))) {
            throw new RuntimeException('Pagu induk di luar data impor sebelumnya atau terkunci: '.$code);
        }
        if ($existing) $db->update('sub_keg_renja_neo',$meta,'WHERE id=?',[$existing[0]['id']]);
        else $db->insert('sub_keg_renja_neo',$meta+$population+['kd_sub_keg'=>$code,'username_insert'=>$actor]);

        $target = [
            'indikator_keluaran'=>$output['tolok_ukur'],'satuan'=>$output['satuan'],
            'target'=>is_numeric($output['target']) ? $output['target'] : null,
            'lokasi'=>mb_substr($header['Lokasi'],0,255),'kelompok_sasaran'=>mb_substr($header['Kelompok Sasaran'],0,255),
            'pagu_indikatif'=>$pagu,'sumber_dana'=>mb_substr($header['Sumber Pendanaan'],0,255),
            'catatan_penting'=>'RKA SIPD Pasangkayu 2027. '.$document['filename'],
            'prakiraan_maju_pagu'=>str_replace(['Rp ','.',','],['','','.'],$header['Alokasi 2028']),
            'username_update'=>$actor,
        ];
        if (count($renstra[$code] ?? [])===1) $target['sub_kegiatan_renstra_id'] = $renstra[$code][0];
        else $missingRenstra[] = $code;
        $existing = $db->query("SELECT id,username_insert,status FROM renja_sub_kegiatan_kinerja_neo WHERE $subCondition FOR UPDATE",$subScope)->fetchAll();
        if (count($existing)>1 || ($existing && ($existing[0]['username_insert']!==$actor || $existing[0]['status']!=='draft'))) {
            throw new RuntimeException('Target Renja bukan draft hasil impor sebelumnya: '.$code);
        }
        if ($existing) $db->update('renja_sub_kegiatan_kinerja_neo',$target,'WHERE id=?',[$existing[0]['id']]);
        else $db->insert('renja_sub_kegiatan_kinerja_neo',$target+$population+['kd_sub_keg'=>$code,'username_insert'=>$actor,'status'=>'draft']);

        foreach ($document['details'] as $line) {
            $key = $normalize($line['component']).'|'.$normalize($line['spec']).'|'.$cents($line['price']);
            $matches = $standards[$key] ?? [];
            $standard = count($matches)===1 ? $matches[0] : null;
            if ($standard) $matchStandards++;
            $funds = $fundIndex[$normalize($line['fund'])] ?? [];
            $fundId = count($funds)===1 ? $funds[0] : null;
            if (!$fundId) $fundWithoutReference[$line['fund']] = ($fundWithoutReference[$line['fund']] ?? 0)+1;
            $row = $population+[
                'kd_sub_keg'=>$code,'kd_akun'=>$line['account'],'kel_rek'=>$line['account'],
                'objek_belanja'=>str_starts_with($line['account'],'5.2.')?'Belanja Modal':'Belanja Operasi',
                'uraian'=>$line['subgroup'],'jenis_kelompok'=>'pemaketan','kelompok'=>$line['group'],
                'jenis_standar_harga'=>$standard?strtoupper($standard['tipe']):null,'id_standar_harga'=>$standard['id']??null,
                'komponen'=>$line['component'],'spesifikasi'=>$line['spec'],'tkdn'=>$standard['tkdn']??0,
                'pajak'=>$line['tax'] ?: 0,'harga_satuan'=>$line['price'],'volume'=>$line['volume'],
                'koefisien_keterangan'=>$line['coefficient'],'jumlah'=>$line['amount'],
                'sumber_dana_id'=>$fundId,'sumber_dana_teks'=>$line['fund'],'keterangan'=>'Rincian RKA SIPD 2027',
                'kunci'=>0,'setujui'=>0,'is_deleted'=>0,'disable'=>0,'username_insert'=>$actor,
            ];
            for ($index=1;$index<=5;$index++) {
                $factor=$line['factors'][$index-1]??[0,''];
                $row['vol_'.$index]=$factor[0];
                $row['sat_'.$index]=$factor[1];
            }
            $renja = $db->insert('renja_neo',$row+['source_table'=>$source]);
            $rka = $db->insert('rka_neo',$row+['source_table'=>'renja_neo','source_id'=>$renja]);
            $db->insert('dpa_neo',$row+['source_table'=>'rka_neo','source_id'=>$rka]);
        }
    }
    foreach ($tables as $table) {
        $rows = $db->query("SELECT kd_sub_keg,COUNT(*) n,SUM(jumlah) total FROM `$table` WHERE $condition GROUP BY kd_sub_keg",$scope)->fetchAll();
        foreach ($rows as $row) if (($expected[$row['kd_sub_keg']] ?? -1)!==$cents($row['total'])) {
            throw new RuntimeException("Rekonsiliasi $table gagal untuk ".$row['kd_sub_keg']);
        }
        if (array_sum(array_column($rows,'n'))!==$items || array_sum(array_map($cents,array_column($rows,'total')))!==$total) {
            throw new RuntimeException("Rekonsiliasi total $table gagal.");
        }
    }
    $commit = in_array('--apply',$argv,true);
    $commit ? $db->commit() : $db->rollback();
    echo json_encode([
        'disimpan'=>$commit,'subkegiatan'=>count($documents),'rincian_per_dokumen'=>$items,'pagu_per_dokumen'=>$total/100,
        'standar_harga_cocok'=>$matchStandards,'sumber_dana_teks'=>$fundWithoutReference,'tanpa_pasangan_renstra'=>$missingRenstra,
    ],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
