<?php
/** Menautkan dukungan kinerja berdasarkan RKA 2027 dan padanan Renstra. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../app/Core/DB.php';
require_once __DIR__.'/../app/Services/PerformanceAgreementBudget.php';

$db = DB::getInstance();
$scope = ['76.01','1.03.0.00.0.00.01.0000',2027];
[$region,$opd,$year] = $scope;
$actor = 'PADANAN_POHON_PUPR_2027';
$base = ['kd_wilayah'=>$region,'kd_opd'=>$opd,'tahun'=>$year,'renstra_id'=>6];
$additionalOnly = in_array('--tambahan',$argv,true);
$additional = [
    'IKT-01'=>['Jumlah Panjang Jalan','km',[111,136,150,154],
        ['1.03.10.2.01.0051','1.03.10.2.01.0053','1.03.10.2.01.0056','1.03.10.2.01.0059']],
    'IKT-02'=>['Jumlah Penduduk yang Terlayani Air Bersih','%',[3,4,4,4],
        ['1.03.03.2.01.0026','1.03.03.2.01.0028','1.03.03.2.01.0029','1.03.03.2.01.0031']],
    'IKT-03'=>['Persentase Rumah Tinggal Bersanitasi','%',[5.5,6.5,6.5,6.5],
        ['1.03.05.2.01.0037','1.03.05.2.01.0046','1.03.05.2.01.0049','1.03.05.2.01.0051']],
    'IKT-04'=>['Luasan RTH Publik sebesar 20% dari Luas Wilayah Kota/Kawasan Perkotaan','%',[0.31,0.31,0.31,0.31],
        ['1.03.09.2.01.0011','1.03.12.2.02.0005']],
    'IKT-05'=>['Pengaturan NSPK (Norma, Standar, Prosedur, Kriteria) dalam Kegiatan Pengawasan','dokumen',[1,1,1,1],
        ['1.03.11.2.04.0004']],
    'IKT-06'=>['Jumlah Tukang Bersertifikasi','orang',[200,200,200,200],
        ['1.03.11.2.01.0012','1.03.11.2.01.0016']],
    'IKT-07'=>['Persentase Jaringan Irigasi dalam Kondisi Baik','%',[43.55,44.94,46.32,47.71],
        ['1.03.02.2.02.0014','1.03.02.2.02.0016','1.03.02.2.02.0021']],
    'IKT-08'=>['Panjang Saluran/Drainase yang Terbangun','km',[10.548,11.075,13.291,15.949],
        ['1.03.06.2.01.0012']],
];
$normalize = static function (string $value): string {
    $value = preg_replace('/^\s*\d+\.\s*/u','',$value);
    return preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower($value));
};

$db->begin();
try {
    $pk = $db->query(
        "SELECT id FROM perjanjian_kinerja_neo WHERE kd_wilayah=? AND kd_opd=? AND tahun=?
         AND nomor_dokumen='DRAF/PK-DPUPR/2027' AND status='draft' AND jenis_anggaran='dpa' AND is_deleted=0 FOR UPDATE",$scope
    )->fetchColumn();
    if (!$pk) throw new RuntimeException('Draft PK DPUPR 2027 tidak ditemukan.');
    $indicators = $db->query(
        'SELECT d.id,d.target,d.pohon_kinerja_id,i.id iku_id,i.kode_iku,i.nama_indikator,i.satuan,i.sasaran_renstra_id
         FROM perjanjian_kinerja_detail_neo d JOIN iku_opd_neo i ON i.id=d.iku_id AND i.is_deleted=0
         WHERE d.perjanjian_kinerja_id=? AND d.kd_wilayah=? AND d.kd_opd=? AND d.tahun=? AND d.bagian<>"indikator_tambahan"
           AND d.is_deleted=0 AND i.renstra_id=6 AND i.kd_wilayah=d.kd_wilayah AND i.kd_opd=d.kd_opd
         ORDER BY d.nomor_urut',[$pk,...$scope]
    )->fetchAll(PDO::FETCH_ASSOC);
    if (count($indicators)!==20 || count(array_unique(array_column($indicators,'iku_id')))!==20) {
        throw new RuntimeException('Draft PK harus memuat 20 indikator unik.');
    }
    if ($additionalOnly) {
        $source='Renstra DPUPR Pasangkayu, Bab IV, target kinerja operasional (final renstra, halaman PDF 171), kolom 2027.';
        $strategic=array_column($indicators,null,'kode_iku')['IKU-01'];
        if (!$strategic['sasaran_renstra_id'] || in_array(null,array_column($indicators,'pohon_kinerja_id'),true)) {
            throw new RuntimeException('Tautkan 20 indikator awal sebelum menambahkan indikator tambahan.');
        }
        $existingDetails=$db->query(
            "SELECT d.*,i.kode_iku FROM perjanjian_kinerja_detail_neo d
             LEFT JOIN iku_opd_neo i ON i.id=d.iku_id
             WHERE d.perjanjian_kinerja_id=? AND d.bagian='indikator_tambahan' AND d.is_deleted=0 FOR UPDATE",[$pk]
        )->fetchAll(PDO::FETCH_ASSOC);
        $detailsByCode=array_column($existingDetails,null,'kode_iku');
        if (count($existingDetails)!==count($detailsByCode) || array_diff_key($detailsByCode,$additional)) {
            throw new RuntimeException('Bagian indikator tambahan sudah memiliki data lain.');
        }
        $indicators=[];
        foreach ($additional as $code=>[$name,$unit,$targets]) {
            $iku=$db->query(
                'SELECT id,username_insert,status,is_deleted FROM iku_opd_neo
                 WHERE kd_wilayah=? AND kd_opd=? AND renstra_id=? AND kode_iku=? FOR UPDATE',[$region,$opd,$base['renstra_id'],$code]
            )->fetch(PDO::FETCH_ASSOC);
            if ($iku && ($iku['username_insert']!==$actor || $iku['status']!=='draft' || $iku['is_deleted'])) {
                throw new RuntimeException("Indikator $code sudah dikelola secara terpisah.");
            }
            $values=[
                'nama_indikator'=>$name,'satuan'=>$unit,'jenis_indikator'=>'tambahan',
                'sasaran_renstra_id'=>$strategic['sasaran_renstra_id'],
                'target_t1'=>$targets[0],'target_t2'=>$targets[1],'target_t3'=>$targets[2],'target_t4'=>$targets[3],
                'sumber_data'=>$source,
            ];
            if ($iku) {
                $ikuId=(int)$iku['id'];
                $db->update('iku_opd_neo',$values+['username_update'=>$actor],'WHERE id=?',[$ikuId]);
            } else {
                $ikuId=(int)$db->insert('iku_opd_neo',$values+[
                    'kd_wilayah'=>$region,'kd_opd'=>$opd,'renstra_id'=>$base['renstra_id'],'kode_iku'=>$code,
                    'status'=>'draft','is_deleted'=>0,'username_insert'=>$actor,
                ]);
            }
            $detail=$detailsByCode[$code]??null;
            if ($detail && $detail['username_insert']!==$actor) {
                throw new RuntimeException("Baris PK $code sudah dikelola secara terpisah.");
            }
            $number=(int)substr($code,-2);
            $detailValues=[
                'iku_id'=>$ikuId,'nomor_urut'=>20+$number,'bagian'=>'indikator_tambahan',
                'sasaran_kinerja'=>'Meningkatnya kualitas dan cakupan layanan infrastruktur dasar serta tata kelola PUPR',
                'indikator_kinerja'=>$name,'satuan'=>$unit,'target'=>$targets[1],
                'sumber_anggaran'=>'dpa','keterangan'=>$source,
            ];
            if ($detail) {
                $detailId=(int)$detail['id'];
                $db->update('perjanjian_kinerja_detail_neo',$detailValues+['username_update'=>$actor],'WHERE id=?',[$detailId]);
            } else {
                $detailId=(int)$db->insert('perjanjian_kinerja_detail_neo',$detailValues+[
                    'kd_wilayah'=>$region,'kd_opd'=>$opd,'tahun'=>$year,'perjanjian_kinerja_id'=>$pk,
                    'is_deleted'=>0,'username_insert'=>$actor,
                ]);
            }
            $indicators[]=['id'=>$detailId,'iku_id'=>$ikuId,'kode_iku'=>$code,'nama_indikator'=>$name,'satuan'=>$unit,
                'target'=>$targets[1],'sasaran_renstra_id'=>$strategic['sasaran_renstra_id'],'pohon_kinerja_id'=>$detail['pohon_kinerja_id']??null];
        }
    }
    $budget = array_column((new PerformanceAgreementBudget($db,$scope))->subactivities('dpa',false),null,'kd_sub_keg');
    if (count($budget)!==69 || (float)array_sum(array_column($budget,'anggaran'))!==65802315860.0) {
        throw new RuntimeException('Pagu DPA draf belum cocok dengan 69 subkegiatan dari RKA.');
    }
    $activities = $db->query(
        "SELECT r.kd_sub_keg,r.indikator_keluaran,r.target,r.satuan,r.sub_kegiatan_renstra_id,
                sk.kegiatan_renstra_id,k.kode_kegiatan,k.uraian nama_kegiatan,k.program_id,p.kode_program,p.uraian nama_program,
                meta.keterangan_json
         FROM renja_sub_kegiatan_kinerja_neo r
         JOIN sub_kegiatan_renstra_neo sk ON sk.id=r.sub_kegiatan_renstra_id AND sk.is_deleted=0
         JOIN kegiatan_renstra_neo k ON k.id=sk.kegiatan_renstra_id AND k.is_deleted=0
         JOIN program_renstra_neo p ON p.id=k.program_id AND p.is_deleted=0
         JOIN sasaran_renstra_neo s ON s.id=p.sasaran_id AND s.is_deleted=0
         JOIN tujuan_renstra_neo t ON t.id=s.tujuan_id AND t.is_deleted=0
         JOIN misi_renstra_neo m ON m.id=t.misi_id AND m.is_deleted=0 AND m.renstra_id=6
         JOIN sub_keg_renja_neo meta ON CONVERT(meta.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=r.kd_wilayah COLLATE utf8mb4_general_ci
              AND CONVERT(meta.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=r.kd_opd COLLATE utf8mb4_general_ci AND meta.tahun=r.tahun
              AND CONVERT(meta.kd_sub_keg USING utf8mb4) COLLATE utf8mb4_general_ci=r.kd_sub_keg COLLATE utf8mb4_general_ci AND meta.is_deleted=0
         WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.tahun=? AND r.is_deleted=0 ORDER BY r.kd_sub_keg",$scope
    )->fetchAll(PDO::FETCH_ASSOC);
    if (count($activities)!==69 || count(array_unique(array_column($activities,'kd_sub_keg')))!==69) {
        throw new RuntimeException('Rujukan Renstra harus tersedia untuk 69 subkegiatan unik.');
    }
    foreach ($activities as &$item) {
        $item['indicators'] = json_decode($item['keterangan_json'],true,512,JSON_THROW_ON_ERROR)['rka_sipd_kinerja'];
        if (!isset($budget[$item['kd_sub_keg']])) throw new RuntimeException('Rujukan DPA tidak ditemukan.');
    }
    unset($item);
    $head = $db->query(
        "SELECT id,pegawai_id FROM struktur_jabatan_opd_neo WHERE kd_wilayah=? AND kd_opd=? AND tahun=?
         AND parent_id IS NULL AND status_jabatan='AKTIF' AND is_deleted=0 ORDER BY urutan,id LIMIT 1",$scope
    )->fetch(PDO::FETCH_ASSOC);
    if (!$head) throw new RuntimeException('Kepala OPD aktif belum tersedia.');

    $nodeIds = [];
    $save = function (string $code,array $data) use ($db,$actor,$base,&$nodeIds): int {
        $row = $db->query('SELECT id,username_insert,status,is_deleted FROM pohon_kinerja_neo
            WHERE kd_wilayah=? AND kd_opd=? AND renstra_id=? AND kode_kinerja=? FOR UPDATE',
            [$base['kd_wilayah'],$base['kd_opd'],$base['renstra_id'],$code])->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if ($row['username_insert']!==$actor || $row['status']!=='draft' || $row['is_deleted']) {
                throw new RuntimeException("Simpul $code sudah dikelola secara terpisah.");
            }
            $id=(int)$row['id'];
            $db->update('pohon_kinerja_neo',$data+['username_update'=>$actor],'WHERE id=?',[$id]);
        } else {
            $id = (int)$db->insert('pohon_kinerja_neo',$data+$base+[
                'kode_kinerja'=>$code,'username_insert'=>$actor,'status'=>'draft','is_deleted'=>0,
            ]);
        }
        $nodeIds[$id]=true;
        return $id;
    };
    $directAliases = [
        'IKK-06'=>['Ketataan terhadap RTRW'],
        'IKU-02'=>['Persentase Kondisi Mantap Jalan'],
    ];
    $programFallback = [
        'IKU-01'=>['02','03','05','06','08','09','10','12'],
        'IKU-04'=>['09','12'],
        'IKU-05'=>['03'],
        'IKU-07'=>['05'],
    ];
    $coverage = [];
    $documentCodes = [];
    foreach ($indicators as $indicator) {
        $code = $indicator['kode_iku'];
        $ikuId = (int)$indicator['iku_id'];
        $labels = array_map($normalize,[$indicator['nama_indikator'],...($directAliases[$code] ?? [])]);
        $links = [];
        foreach ($activities as $item) {
            $measure = null;
            foreach ($item['indicators']['Capaian Program'] as $candidate) {
                if (in_array($normalize($candidate['tolok_ukur']),$labels,true)) {
                    $measure = $candidate;
                    break;
                }
            }
            $fallback = in_array(substr($item['kode_program'],-2),$programFallback[$code] ?? [],true);
            if ($code==='IKU-03') {
                $fallback = str_starts_with($item['kd_sub_keg'],'1.03.01.2.01.')
                    || in_array($item['kd_sub_keg'],['1.03.01.2.02.0005','1.03.01.2.02.0007'],true);
            }
            if ($code==='IKU-06') {
                $fallback = $item['kd_sub_keg']==='1.03.11.2.04.0004';
            }
            if ($additionalOnly) {
                $fallback=in_array($item['kd_sub_keg'],$additional[$code][3],true);
                if (!$fallback) continue;
            }
            if (!$measure && !$fallback) continue;
            $item['program_measure'] = $measure;
            $item['link_source'] = $measure ? 'Capaian Program pada RKA SIPD 2027'
                : ($code==='IKU-03' ? 'Padanan keluaran pelaporan dan evaluasi kinerja pada RKA 2027' : 'Padanan program pendukung Renstra dan nomenklatur RKA 2027');
            $links[$item['kode_program']][$item['kode_kegiatan']][] = $item;
            $coverage[$code][]=$item['kd_sub_keg'];
            $documentCodes[$item['kd_sub_keg']]=true;
        }
        if (!$links) throw new RuntimeException("Padanan indikator $code belum ditemukan.");
        if ($additionalOnly && array_diff($additional[$code][3],$coverage[$code])) {
            throw new RuntimeException("Padanan Renja/RKA tidak lengkap untuk $code.");
        }
        $stem = "PK27-$code";
        $existingRoot = $indicator['pohon_kinerja_id'];
        $root = $save($stem,[
            'parent_id'=>null,'jenjang'=>'strategis','jenis_kinerja'=>'outcome','iku_id'=>$ikuId,
            'uraian_kinerja'=>$indicator['nama_indikator'],'indikator'=>$indicator['nama_indikator'],
            'target'=>$indicator['target'],'satuan'=>$indicator['satuan'],
            'penanggung_jawab_pegawai_id'=>$head['pegawai_id'],'penanggung_jawab_struktur_id'=>$head['id'],
            'sumber_ref'=>'sasaran_renstra','sumber_id'=>$indicator['sasaran_renstra_id'],
            'keterangan'=>'Padanan program dan subkegiatan RKA/DPA 2027 untuk indikator PK.',
        ]);
        if ($existingRoot && (int)$existingRoot!==$root) throw new RuntimeException("Indikator $code sudah tertaut ke simpul lain.");
        foreach ($links as $program=>$groups) {
            $flat = array_merge(...array_values($groups));
            $one = $flat[0];
            $programMeasure = $one['program_measure'];
            foreach ($flat as $entry) {
                if ($entry['program_measure'] !== $programMeasure) { $programMeasure=null; break; }
            }
            $programNode = $save("$stem-P-$program",[
                'parent_id'=>$root,'jenjang'=>'taktis','jenis_kinerja'=>'intermediate_outcome','iku_id'=>$ikuId,
                'uraian_kinerja'=>$program.' '.$one['nama_program'],'sumber_ref'=>'program_renstra','sumber_id'=>$one['program_id'],
                'indikator'=>$programMeasure['tolok_ukur'] ?? null,'satuan'=>$programMeasure['satuan'] ?? null,
                'target'=>is_numeric($programMeasure['target'] ?? null) ? $programMeasure['target'] : null,
            ]);
            foreach ($groups as $activity=>$children) {
                $one=$children[0];
                $activityNode=$save("$stem-K-$activity",[
                    'parent_id'=>$programNode,'jenjang'=>'taktis','jenis_kinerja'=>'intermediate_outcome','iku_id'=>$ikuId,
                    'uraian_kinerja'=>$activity.' '.$one['nama_kegiatan'],
                    'sumber_ref'=>'kegiatan_renstra','sumber_id'=>$one['kegiatan_renstra_id'],
                ]);
                foreach ($children as $entry) {
                    $sub=$entry['kd_sub_keg'];
                    $save("$stem-S-$sub",[
                        'parent_id'=>$activityNode,'jenjang'=>'operasional','jenis_kinerja'=>'output','iku_id'=>$ikuId,
                        'uraian_kinerja'=>$sub.' '.$budget[$sub]['uraian'],'indikator'=>$entry['indikator_keluaran'],
                        'satuan'=>$entry['satuan'],'target'=>$entry['target'],
                        'sumber_ref'=>'sub_kegiatan_renstra','sumber_id'=>$entry['sub_kegiatan_renstra_id'],
                        'sumber_kinerja_key'=>'sub_kegiatan_renstra:'.$entry['sub_kegiatan_renstra_id'],
                        'keterangan'=>$entry['link_source'],
                    ]);
                }
            }
        }
        $db->update('perjanjian_kinerja_detail_neo',['pohon_kinerja_id'=>$root,'username_update'=>$actor],'WHERE id=?',[$indicator['id']]);
    }
    if (!$additionalOnly && count($documentCodes)!==69) throw new RuntimeException('Ada subkegiatan yang belum tertaut.');
    $apply = in_array('--apply',$argv,true);
    $apply ? $db->commit() : $db->rollback();
    echo json_encode(['disimpan'=>$apply,'indikator'=>count($coverage),'simpul'=>count($nodeIds),
        'relasi'=>$coverage,'subkegiatan_unik'=>count($documentCodes)],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
