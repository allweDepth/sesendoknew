<?php
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/PageSetupService.php';
require_once __DIR__ . '/RegionalLeadershipService.php';
require_once __DIR__ . '/OfficialLetterheadPdfService.php';
require_once __DIR__ . '/PerformanceAgreementBudget.php';

/** Laporan resmi SAKIP dengan seluruh foreign key diterjemahkan menjadi uraian. */
class SakipReportService
{
    private DB $db;
    private array $user;
    public function __construct(array $user) { $this->db=DB::getInstance(); $this->user=$user; }

    public function reportPdf(string $type): string
    {
        $definitions=$this->definitions();
        if (!isset($definitions[$type])) throw new InvalidArgumentException('Jenis laporan SAKIP tidak tersedia');
        $definition=$definitions[$type];
        $rows=$this->db->query($definition['sql'],$this->scopeParams($definition['annual']??true))->fetchAll();
        $pdf=$this->newPdf($definition['orientation']??'L',$definition['title']);
        $this->heading($pdf,$definition['title']);
        $html='<table border="1" cellpadding="3"><thead><tr style="background-color:#d9eaf3;font-weight:bold">';
        foreach($definition['columns'] as $field=>$label)$html.='<th width="'.$definition['widths'][$field].'%">'.$this->e($label).'</th>';
        $html.='</tr></thead><tbody>';
        foreach($rows as $row){$html.='<tr>';foreach($definition['columns'] as $field=>$label){$value=$row[$field]??'-';if(is_numeric($value)&&(str_contains($field,'anggaran')||str_contains($field,'pagu')||str_contains($field,'realisasi_biaya')))$value='Rp '.number_format((float)$value,2,',','.');$html.='<td width="'.$definition['widths'][$field].'%">'.$this->e($value).'</td>';}$html.='</tr>';}
        if(!$rows)$html.='<tr><td colspan="'.count($definition['columns']).'" align="center">Belum ada data pada wilayah, OPD, dan tahun aktif.</td></tr>';
        $pdf->SetFont('helvetica','',7);$pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
        return $pdf->Output('','S');
    }

    public function performanceTreePdf(): string
    {
        [$wilayah,$opd,$year]=$this->scope();
        $ikus=$this->db->query('SELECT id,kode_iku,nama_indikator,satuan,target_akhir FROM iku_opd_neo WHERE kd_wilayah=? AND kd_opd=? AND is_deleted=0 ORDER BY kode_iku',[$wilayah,$opd])->fetchAll();
        $effectiveDate=$year.'-12-31';
        $nodes=$this->db->query(
            "SELECT p.*,
                COALESCE(
                    NULLIF(TRIM(CONCAT_WS(' ',NULLIF(TRIM(assigned_asn.gelar_depan),''),NULLIF(TRIM(assigned_asn.nama),''),NULLIF(TRIM(assigned_asn.gelar),''))),''),
                    CASE WHEN p.jenjang='strategis' THEN NULLIF(TRIM(CONCAT_WS(' ',NULLIF(TRIM(head_asn.gelar_depan),''),NULLIF(TRIM(head_asn.nama),''),NULLIF(TRIM(head_asn.gelar),''))),'') END,
                    NULLIF(TRIM(CONCAT_WS(' ',NULLIF(TRIM(legacy_asn.gelar_depan),''),NULLIF(TRIM(legacy_asn.nama),''),NULLIF(TRIM(legacy_asn.gelar),''))),''),
                    '-'
                ) penanggung_jawab
            FROM pohon_kinerja_neo p
            LEFT JOIN (
                SELECT s.id,s.pegawai_id
                FROM struktur_jabatan_opd_neo s
                WHERE s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
                    AND s.status_jabatan='AKTIF' AND s.berlaku_mulai<=?
                    AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)
                ORDER BY (s.parent_id IS NULL) DESC,
                    (LOWER(s.nama_jabatan) REGEXP 'kepala|direktur|camat|sekretaris daerah') DESC,
                    s.urutan,s.id
                LIMIT 1
            ) head ON 1=1
            LEFT JOIN db_asn_pemda_neo head_asn
                ON head_asn.id=head.pegawai_id AND head_asn.is_deleted=0
                    AND head_asn.disable=0 AND COALESCE(head_asn.aktif,1)=1
            LEFT JOIN struktur_jabatan_opd_neo assigned
                ON assigned.id=p.penanggung_jawab_struktur_id
                    AND assigned.kd_wilayah=p.kd_wilayah AND assigned.kd_opd=p.kd_opd
                    AND assigned.tahun=p.tahun AND assigned.is_deleted=0
                    AND assigned.status_jabatan='AKTIF' AND assigned.berlaku_mulai<=?
                    AND (assigned.berlaku_sampai IS NULL OR assigned.berlaku_sampai>=?)
            LEFT JOIN db_asn_pemda_neo assigned_asn
                ON assigned_asn.id=assigned.pegawai_id AND assigned_asn.is_deleted=0
                    AND assigned_asn.disable=0 AND COALESCE(assigned_asn.aktif,1)=1
            LEFT JOIN db_asn_pemda_neo legacy_asn
                ON legacy_asn.id=p.penanggung_jawab_pegawai_id AND legacy_asn.is_deleted=0
                    AND legacy_asn.disable=0 AND COALESCE(legacy_asn.aktif,1)=1
            WHERE p.kd_wilayah=? AND p.kd_opd=? AND p.tahun=? AND p.is_deleted=0
            ORDER BY p.parent_id,p.id",
            [$wilayah,$opd,$year,$effectiveDate,$effectiveDate,$effectiveDate,$effectiveDate,$wilayah,$opd,$year]
        )->fetchAll();
        $roots=array_values(array_filter($nodes,static fn($node)=>empty($node['parent_id']) && !empty($node['iku_id'])));
        $resolver=new PerformanceAgreementBudget($this->db,[$wilayah,$opd,$year]);
        $paths=$resolver->treeSubactivityCodes(array_column($roots,'id'));
        if(array_filter($paths)){
            $draft=array_filter($roots,static fn($node)=>$node['status']==='draft')!==[];
            $budget=$resolver->subactivities('dpa',!$draft);
            $ikuById=array_column($ikus,null,'id');
            $rows=[];
            foreach($roots as $root){
                $iku=$ikuById[$root['iku_id']]??[];
                $row=[
                    'kode_iku'=>$iku['kode_iku']??$root['kode_kinerja'],
                    'sasaran_kinerja'=>$iku['kode_iku']??$root['kode_kinerja'],
                    'indikator_kinerja'=>$root['indikator']?:$root['uraian_kinerja'],
                    'target'=>$root['target'],
                    'satuan'=>$root['satuan'],
                    'sumber_anggaran'=>'dpa',
                ];
                $rows[]=$resolver->resolve($row,'dpa',$budget,$paths[$root['id']]??[]);
            }
            $pdf=$this->newPdf('L','Pohon Kinerja');
            $this->heading($pdf,'POHON KINERJA TAHUN '.$year);
            $pdf->SetFont('helvetica','',9);
            $pdf->MultiCell(0,6,'Indikator dan target tahun '.$year.'. Padanan program, kegiatan, dan subkegiatan tercantum pada rincian pagu '.($draft?'draf ':'').'DPA.',0,'L');
            $this->renderAgreementTable($pdf,$rows,'Kode Indikator');
            $this->renderAgreementAllocationDetails($pdf,$rows,'DPA',$draft);
            return $pdf->Output('','S');
        }
        $activities=$this->db->query('SELECT r.*,COALESCE(k.uraian,r.kd_sub_keg) nama_sub_kegiatan FROM renja_sub_kegiatan_kinerja_neo r LEFT JOIN rekening_kegiatan k ON k.kode COLLATE utf8mb4_general_ci=r.kd_sub_keg COLLATE utf8mb4_general_ci AND k.kd_wilayah COLLATE utf8mb4_general_ci=r.kd_wilayah COLLATE utf8mb4_general_ci WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.tahun=? AND r.is_deleted=0 ORDER BY r.kd_sub_keg',[$wilayah,$opd,$year])->fetchAll();
        $byIku=[];$children=[];$nodeById=[];$activityByNode=[];
        foreach($nodes as $node){$nodeById[(int)$node['id']]=$node;if(!empty($node['iku_id']))$byIku[(int)$node['iku_id']][]=$node;if(!empty($node['parent_id']))$children[(int)$node['parent_id']][]=$node;}
        foreach($activities as $activity)$activityByNode[(int)($activity['pohon_kinerja_id']??0)][]=$activity;
        $pdf=$this->newPdf('L','Pohon Kinerja');
        $first=true;
        foreach($ikus as $iku){
            $ikuId=(int)$iku['id'];$ikuNodes=$byIku[$ikuId]??[];$visited=[];$branches=[];
            $rootNodes=array_values(array_filter($ikuNodes,fn($node)=>empty($node['parent_id'])||!isset($nodeById[(int)$node['parent_id']])));
            if(!$rootNodes)$rootNodes=$ikuNodes;
            foreach($rootNodes as $root){$branch=$this->buildPerformanceBranch($root,$ikuId,$children,$activityByNode,$visited);if($branch)$branches[]=$branch;}
            foreach($ikuNodes as $node)if(!isset($visited[(int)$node['id']])){$branch=$this->buildPerformanceBranch($node,$ikuId,$children,$activityByNode,$visited);if($branch)$branches[]=$branch;}
            $tree=['kind'=>'iku','data'=>$iku,'children'=>$branches];
            $pages=$this->paginatePerformanceTree($tree,5);
            foreach($pages as $page){
                if(!$first)$pdf->AddPage();$first=false;
                $this->heading($pdf,'POHON KINERJA TAHUN '.$year);
                $this->renderPerformanceTreePage($pdf,$page,$year);
            }
        }
        if($first){$this->heading($pdf,'POHON KINERJA TAHUN '.$year);$pdf->SetFont('helvetica','',10);$pdf->MultiCell(0,10,'Belum ada IKU OPD untuk wilayah, OPD, dan tahun aktif.',0,'C');}
        return $pdf->Output('','S');
    }

    public function perjanjianKinerjaPdf(int $id): string
    {
        [$wilayah,$opd,$year]=$this->scope();
        if($id<1)throw new InvalidArgumentException('Perjanjian Kinerja tidak valid.');
        $agreement=$this->db->query(
            'SELECT p.*,COALESCE(w.uraian,p.kd_wilayah) nama_wilayah,w.status wilayah_status,
                    COALESCE(o.uraian,p.kd_opd) nama_opd
             FROM perjanjian_kinerja_neo p
             LEFT JOIN wilayah_neo w ON CONVERT(w.kode USING utf8mb4) COLLATE utf8mb4_general_ci=p.kd_wilayah COLLATE utf8mb4_general_ci AND w.is_deleted=0
             LEFT JOIN organisasi_neo o ON CONVERT(o.kode USING utf8mb4) COLLATE utf8mb4_general_ci=p.kd_opd COLLATE utf8mb4_general_ci
                 AND o.kd_wilayah COLLATE utf8mb4_general_ci=p.kd_wilayah COLLATE utf8mb4_general_ci AND o.is_deleted=0
             WHERE p.id=? AND p.kd_wilayah=? AND p.kd_opd=? AND p.tahun=? AND p.is_deleted=0 LIMIT 1',
            [$id,$wilayah,$opd,$year]
        )->fetch();
        if(!$agreement)throw new RuntimeException('Dokumen Perjanjian Kinerja tidak ditemukan pada wilayah, OPD, dan tahun aktif.');

        $signatories=$this->agreementSignatories($agreement);
        $budget=$this->agreementBudgetRows($agreement);
        $details=$this->agreementDetails($agreement,$budget['subactivities']);
        $sections=[];
        foreach($details as &$detail){
            $allocations=$detail['rincian_pagu']??[];
            $detail['rincian_pagu']=array_values(array_filter(
                $allocations,static fn($sub)=>(float)$sub['anggaran']!==0.0
            ));
            $amount=$detail['anggaran']??null;
            if(!$detail['rincian_pagu'] && ($allocations || ($amount!==null && (float)$amount===0.0))){
                $detail['anggaran']=$detail['program_kegiatan']=$detail['nama_sub_kegiatan']=null;
            }
            $sections[(string)$detail['bagian']][]=$detail;
        }
        unset($detail);
        $misaligned=$this->db->query(
            "SELECT COUNT(*) jumlah FROM perjanjian_kinerja_detail_neo
             WHERE perjanjian_kinerja_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=?
                 AND is_deleted=0 AND sumber_anggaran IN ('dpa','dppa') AND sumber_anggaran<>?",
            [$id,$wilayah,$opd,$year,(string)($agreement['jenis_anggaran']??'dpa')]
        )->fetch();
        if((int)($misaligned['jumlah']??0)>0)throw new RuntimeException('Samakan sumber anggaran baris Indikator PK dengan basis dokumen DPA/DPPA sebelum ekspor PDF.');
        $basis=strtoupper((string)($agreement['jenis_anggaran']??'dpa'));
        $pdf=$this->newPdf('P','Perjanjian Kinerja '.$year);

        $this->renderAgreementCoverPage($pdf,$agreement,$signatories);

        $this->renderAgreementIndicatorPage($pdf,$year,'SASARAN DAN INDIKATOR KINERJA','utama',$basis,[
            ''=>$sections['utama']??[],
        ]);
        $this->renderAgreementIndicatorPage($pdf,$year,'INDIKATOR KINERJA TAMBAHAN','tambahan',$basis,[
            ''=>$sections['indikator_tambahan']??[],
        ]);
        $otherGroups=[];
        foreach([
            'geografi_demografi'=>'ASPEK GEOGRAFI DAN DEMOGRAFI',
            'geografi'=>'ASPEK GEOGRAFI',
            'demografi'=>'ASPEK DEMOGRAFI',
            'ikk'=>'INDIKATOR KINERJA KUNCI',
            'lainnya'=>'INDIKATOR LAINNYA',
        ] as $key=>$label){
            if(!empty($sections[$key]))$otherGroups[$label]=$sections[$key];
        }
        $this->renderAgreementIndicatorPage($pdf,$year,'INDIKATOR KINERJA KUNCI, GEOGRAFI, DEMOGRAFI, DAN LAINNYA','kelompok',$basis,$otherGroups);

        $pdf->AddPage('P');
        $draftBudget = $budget['is_draft'];
        $this->heading($pdf,'PROGRAM DAN PAGU '.$basis.' TAHUN '.$year);
        $pdf->SetFont('helvetica','',8);
        if(!$draftBudget && !empty($budget['approval'])) {
            $pdf->MultiCell(0,5,'Dasar: '.$basis.' '.$budget['approval']['nomor'].' tanggal '.$this->indonesianDate((string)$budget['approval']['tanggal']).' (DISAHKAN).',0,'L');
        }
        $this->renderAgreementBudgetTable($pdf,$budget['rows']);
        $this->renderAgreementAllocationDetails($pdf,$details,$basis,false);
        return $pdf->Output('','S');
    }

    public function agreementWorkspaceData(int $id):array
    {
        [$wilayah,$opd,$year]=$this->scope();
        if($id<1)throw new InvalidArgumentException('Perjanjian Kinerja tidak valid.');
        $agreement=$this->db->query(
            'SELECT p.*,COALESCE(w.uraian,p.kd_wilayah) nama_wilayah,COALESCE(o.uraian,p.kd_opd) nama_opd
             FROM perjanjian_kinerja_neo p
             LEFT JOIN wilayah_neo w ON CONVERT(w.kode USING utf8mb4) COLLATE utf8mb4_general_ci=p.kd_wilayah COLLATE utf8mb4_general_ci AND w.is_deleted=0
             LEFT JOIN organisasi_neo o ON CONVERT(o.kode USING utf8mb4) COLLATE utf8mb4_general_ci=p.kd_opd COLLATE utf8mb4_general_ci
                 AND o.kd_wilayah COLLATE utf8mb4_general_ci=p.kd_wilayah COLLATE utf8mb4_general_ci AND o.is_deleted=0
             WHERE p.id=? AND p.kd_wilayah=? AND p.kd_opd=? AND p.tahun=? AND p.is_deleted=0 LIMIT 1',
            [$id,$wilayah,$opd,$year]
        )->fetch();
        if(!$agreement)throw new RuntimeException('Dokumen Perjanjian Kinerja tidak ditemukan pada wilayah, OPD, dan tahun aktif.');
        $readiness=$this->agreementReadiness($agreement);
        $date=(string)$agreement['tanggal_dokumen'];
        $first=$this->agreementFirstSignatory($agreement,$opd,$wilayah,$year,$date);
        if($first){
            $agreement['pihak_pertama_struktur_id']=$first['id'];
            $agreement['pihak_pertama_pegawai_id']=$first['pegawai_id'];
            $agreement['pihak_pertama_jabatan']=$first['jabatan'];
        }
        $second=null;
        if(!empty($agreement['pihak_kedua_pimpinan_id'])){
            $selected=$this->db->query('SELECT * FROM pimpinan_wilayah_neo WHERE id=? AND kd_wilayah=? LIMIT 1',[(int)$agreement['pihak_kedua_pimpinan_id'],$wilayah])->fetch();
            if($selected){
                $active=RegionalLeadershipService::activeOfficial($this->db,$wilayah,$year,(string)$selected['jenis_pimpinan'],$date);
                if($active&&(int)$active['id']===(int)$selected['id'])$second='wilayah:'.(int)$active['id'];
            }
        }elseif(in_array((string)($agreement['pihak_kedua_pimpinan_jenis']??''),['kepala','wakil','sekda'],true)){
            $role=(string)$agreement['pihak_kedua_pimpinan_jenis'];
            $active=RegionalLeadershipService::activeOfficial($this->db,$wilayah,$year,$role,$date);
            $second=$active?'wilayah:'.(int)$active['id']:'wilayah-role:'.$role;
        }elseif(!empty($agreement['pihak_kedua_struktur_id'])){
            $selected=$this->activeAgreementStructure((int)$agreement['pihak_kedua_struktur_id'],$opd,$wilayah,$year,$date);
            if($selected)$second='struktur:'.(int)$selected['id'];
        }elseif($first&&!empty($first['parent_id'])){
            $parentOpd=$first['parent_kd_opd']?:$opd;
            $parent=$this->activeAgreementStructure((int)$first['parent_id'],$parentOpd,$wilayah,$year,$date);
            if($parent)$second='struktur:'.(int)$parent['id'];
        }else{
            $head=$this->activeRegionalHead($wilayah,$year,$date,(string)$agreement['nama_wilayah']);
            $second=!empty($head['pimpinan_id'])?'wilayah:'.(int)$head['pimpinan_id']:'wilayah-role:kepala';
        }
        $agreement['pihak_kedua_ref']=$second??'';
        if($second&&preg_match('/^struktur:(\d+)$/',$second,$match))$agreement['pihak_kedua_struktur_id']=(int)$match[1];
        if($second&&preg_match('/^wilayah:(\d+)$/',$second,$match))$agreement['pihak_kedua_pimpinan_id']=(int)$match[1];
        if($second&&preg_match('/^wilayah-role:(kepala|wakil|sekda)$/',$second,$match))$agreement['pihak_kedua_pimpinan_jenis']=$match[1];
        $budget=$this->agreementBudgetRows($agreement);
        $details=$this->agreementDetails($agreement,$budget['subactivities']);
        $date=(string)$agreement['tanggal_dokumen'];
        $structures=$this->db->query(
            "SELECT s.id,s.nama_jabatan,s.pegawai_id,s.parent_id,s.parent_kd_opd,
                    TRIM(CONCAT_WS(' ',NULLIF(TRIM(a.gelar_depan),''),NULLIF(TRIM(a.nama),''),NULLIF(TRIM(a.gelar),''))) nama_pegawai
             FROM struktur_jabatan_opd_neo s
             JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
                 AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
             WHERE s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
                 AND s.status_jabatan='AKTIF' AND s.berlaku_mulai<=?
                 AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)
             ORDER BY (s.parent_id IS NULL) DESC,s.urutan,s.id",
            [$wilayah,$opd,$year,$date,$date]
        )->fetchAll();
        $secondStructures=$structures;
        if($first&&!empty($first['parent_id'])){
            $parentOpd=$first['parent_kd_opd']?:$opd;
            $parent=$this->activeAgreementStructure((int)$first['parent_id'],$parentOpd,$wilayah,$year,$date);
            if($parent&&!array_filter($secondStructures,static fn($row)=>(int)$row['id']===(int)$parent['id'])){
                $secondStructures[]=['id'=>$parent['id'],'nama_jabatan'=>$parent['jabatan'],'pegawai_id'=>$parent['pegawai_id'],'nama_pegawai'=>$parent['nama']];
            }
        }
        $activeOfficials=RegionalLeadershipService::officialsForYear($this->db,$wilayah,$year,$date);
        $titles=RegionalLeadershipService::titles($wilayah,(string)$agreement['nama_wilayah']);
        $officialsByRole=[];
        foreach($activeOfficials as $official)$officialsByRole[(string)$official['jenis_pimpinan']]=$official;
        $regionalOfficials=[];
        foreach(['kepala','wakil','sekda'] as $role){
            $official=$officialsByRole[$role]??[];
            $regionalOfficials[]=array_merge($official,[
                'id'=>isset($official['id'])?(int)$official['id']:null,
                'jenis_pimpinan'=>$role,
                'jabatan'=>$titles[$role],
                'nama_pegawai'=>RegionalLeadershipService::displayName($official),
                'is_missing'=>empty($official['id']),
                'tahun_sumber'=>$official['tahun_sumber']??null,
            ]);
        }
        $ikus=$this->db->query(
            'SELECT i.id,i.jenis_indikator,i.kode_iku,i.nama_indikator,i.satuan,i.target_t1,i.target_t2,i.target_t3,i.target_t4,i.target_t5,i.target_akhir,
                    COALESCE(rp.periode_mulai,active.periode_mulai) periode_mulai
             FROM iku_opd_neo i
             LEFT JOIN renstra_neo rs ON rs.id=i.renstra_id AND rs.kd_wilayah COLLATE utf8mb4_general_ci=i.kd_wilayah COLLATE utf8mb4_general_ci
                 AND rs.kd_opd COLLATE utf8mb4_general_ci=i.kd_opd COLLATE utf8mb4_general_ci AND rs.is_deleted=0
             LEFT JOIN periode_rpjmd rp ON rp.id=rs.periode_id AND rp.kd_wilayah COLLATE utf8mb4_general_ci=i.kd_wilayah COLLATE utf8mb4_general_ci
             LEFT JOIN (
                 SELECT periode_mulai FROM periode_rpjmd
                 WHERE kd_wilayah=? AND periode_mulai<=? AND periode_selesai>=?
                 ORDER BY status_aktif DESC,id DESC LIMIT 1
             ) active ON 1=1
             WHERE i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0
                 AND rs.status="aktif" AND ? BETWEEN rp.periode_mulai AND rp.periode_selesai
             ORDER BY FIELD(i.jenis_indikator,"utama","kunci","tambahan","geografi","demografi","geografi_demografi","lainnya"),i.kode_iku',
            [$wilayah,$year,$year,$wilayah,$opd,$year]
        )->fetchAll();
        foreach($ikus as &$iku){
            $index=$year-(int)($iku['periode_mulai']??0)+1;
            $target=$index>=1&&$index<=5?($iku['target_t'.$index]??null):null;
            $iku['target_tahun_ini']=$target!==null&&$target!==''?$target:($iku['target_akhir']??null);
        }
        unset($iku);
        $nodes=$this->db->query(
            'SELECT id,kode_kinerja,uraian_kinerja,indikator,satuan,target,iku_id
             FROM pohon_kinerja_neo WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0
             ORDER BY kode_kinerja,id',
            [$wilayah,$opd,$year]
        )->fetchAll();
        $subactivities=$budget['subactivities'];
        $budget['total']=array_sum(array_map(static fn($row)=>(float)$row['anggaran'],$budget['rows']));
        $misaligned=$this->db->query(
            "SELECT COUNT(*) jumlah FROM perjanjian_kinerja_detail_neo
             WHERE perjanjian_kinerja_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=?
                 AND is_deleted=0 AND sumber_anggaran IN ('dpa','dppa') AND sumber_anggaran<>?",
            [$id,$wilayah,$opd,$year,(string)($agreement['jenis_anggaran']??'dpa')]
        )->fetch();
        $readiness['missingTargetCount']=count(array_filter($ikus,static fn($iku)=>$iku['target_tahun_ini']===null||$iku['target_tahun_ini']===''));
        return ['agreement'=>$agreement,'details'=>$details,'structures'=>$structures,'secondStructures'=>$secondStructures,'regionalOfficials'=>$regionalOfficials,'ikus'=>$ikus,'nodes'=>$nodes,'subactivities'=>$subactivities,'budget'=>$budget,'misalignedRows'=>(int)($misaligned['jumlah']??0),'readiness'=>$readiness,'year'=>$year];
    }

    public function agreementReadiness(?array $agreement=null):array
    {
        [$wilayah,$opd,$year]=$this->scope();
        $date=(string)($agreement['tanggal_dokumen']??'');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))$date=(int)date('Y')===$year?date('Y-m-d'):sprintf('%04d-01-01',$year);
        $iku=$this->db->query(
            "SELECT COUNT(*) total,SUM(i.status IN ('ditetapkan','direviu')) ditetapkan
             FROM iku_opd_neo i
             JOIN renstra_neo r ON r.id=i.renstra_id AND r.status='aktif' AND r.is_deleted=0
             JOIN periode_rpjmd p ON p.id=r.periode_id AND p.kd_wilayah COLLATE utf8mb4_general_ci=r.kd_wilayah COLLATE utf8mb4_general_ci
             WHERE i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0 AND i.jenis_indikator='utama'
               AND ? BETWEEN p.periode_mulai AND p.periode_selesai",
            [$wilayah,$opd,$year]
        )->fetch();
        $tree=$this->db->query(
            'SELECT COUNT(*) jumlah FROM pohon_kinerja_neo
             WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 AND iku_id IS NOT NULL',
            [$wilayah,$opd,$year]
        )->fetch();
        $budget=[];
        foreach(['dpa'=>'DPA','dppa'=>'DPPA'] as $basis=>$label){
            $table=$basis.'_neo';
            $rows=$this->db->query(
                "SELECT COUNT(*) jumlah FROM `$table`
                 WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND setujui=1 AND kunci=1 AND is_deleted=0",
                [$wilayah,$opd,$year]
            )->fetch();
            $approvalType=$basis==='dpa'?"jenis='DPA'":"jenis IN ('PARSIAL','PERUBAHAN')";
            $approval=$this->db->query(
                "SELECT id FROM anggaran_pengesahan_neo
                 WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND status='DISAHKAN'
                   AND $approvalType AND tanggal<=? ORDER BY tanggal DESC,urutan DESC,id DESC LIMIT 1",
                [$wilayah,$opd,$year,$date]
            )->fetch();
            $budget[$basis]=['label'=>$label,'rows'=>(int)($rows['jumlah']??0),'approval'=>(bool)$approval];
        }
        $region=$this->db->query('SELECT uraian FROM wilayah_neo WHERE kode=? AND is_deleted=0 LIMIT 1',[$wilayah])->fetch();
        $regionName=(string)($region['uraian']??$wilayah);
        if ($agreement === null) {
            // Creation form defaults can use the current employee.
            $employeeId=(int)($this->user['pegawai_id']??0);
            $first=$employeeId?$this->activeEmployeeStructure($employeeId,$opd,$wilayah,$year,$date):null;
            $first??=$this->activeAgreementStructure(0,$opd,$wilayah,$year,$date);
            $second=null;
            if($first&&!empty($first['parent_id'])){
                $second=$this->activeAgreementStructure((int)$first['parent_id'],$first['parent_kd_opd']?:$opd,$wilayah,$year,$date);
            }elseif($first&&preg_match('/kepala|direktur/i',$first['jabatan'])){
                $second=$this->activeRegionalHead($wilayah,$year,$date,$regionName);
            }
        } else {
            $agreement['tanggal_dokumen']=$date;
            $agreement['nama_wilayah']??=$regionName;
            $signatories=$this->agreementSignatories($agreement);
            $first=trim($signatories['first']['nama'])!=='';
            $second=trim($signatories['second']['nama'])!=='';
        }
        $warnings=[];
        $ikuCount=(int)($iku['total']??0);
        $finalizedIkuCount=(int)($iku['ditetapkan']??0);
        if($ikuCount===0)$warnings[]='IKU OPD untuk tahun anggaran aktif belum tersedia. Perjanjian Kinerja belum dapat terisi otomatis.';
        elseif($finalizedIkuCount===0)$warnings[]='IKU tersedia, tetapi belum ada yang berstatus ditetapkan atau direviu. Baris awal tetap dibuat sebagai draft dan perlu diverifikasi.';
        if((int)($tree['jumlah']??0)===0)$warnings[]='Belum ada IKU yang terhubung ke Pohon Kinerja. Baris akan diisi dari IKU, tetapi hubungan pohon perlu dilengkapi.';
        foreach($budget as $basis=>$source){
            if($source['rows']===0)$warnings[]='Rincian '.$source['label'].' yang disetujui dan dikunci belum tersedia pada tahun anggaran aktif.';
            elseif(!$source['approval'])$warnings[]='Nomor pengesahan '.$source['label'].' belum tersedia; pagu tetap dibaca dari rincian yang disetujui dan dikunci.';
        }
        if(!$first)$warnings[]='Belum ada pejabat dengan data ASN aktif pada struktur OPD untuk menjadi pihak pertama.';
        if(!$second)$warnings[]='Data pihak kedua belum tersedia. Pilih atasan, bidang, atau pimpinan wilayah; PDF tetap dapat diekspor dan data yang belum tersedia dibiarkan kosong.';
        return [
            'year'=>$year,
            'ikuCount'=>$ikuCount,
            'finalizedIkuCount'=>$finalizedIkuCount,
            'treeLinkedIkuCount'=>(int)($tree['jumlah']??0),
            'dpa'=>$budget['dpa'],
            'dppa'=>$budget['dppa'],
            'firstSignatoryAvailable'=>(bool)$first,
            'secondSignatoryAvailable'=>(bool)$second,
            'warnings'=>$warnings,
        ];
    }

    private function agreementSignatories(array $agreement):array
    {
        [$wilayah,$opd,$year]=$this->scope();
        $date=(string)$agreement['tanggal_dokumen'];
        $first=$this->agreementFirstSignatory($agreement,$opd,$wilayah,$year,$date);
        $second=null;
        if(!empty($agreement['pihak_kedua_pimpinan_id'])){
            $selected=$this->db->query(
                'SELECT * FROM pimpinan_wilayah_neo WHERE id=? AND kd_wilayah=? LIMIT 1',
                [(int)$agreement['pihak_kedua_pimpinan_id'],$wilayah]
            )->fetch();
            if($selected){
                $active=RegionalLeadershipService::activeOfficial($this->db,$wilayah,$year,(string)$selected['jenis_pimpinan'],$date);
                if($active&&(int)$active['id']===(int)$selected['id'])$second=$this->formatRegionalSignatory($active,(string)$agreement['nama_wilayah']);
            }
        }elseif(in_array((string)($agreement['pihak_kedua_pimpinan_jenis']??''),['kepala','wakil','sekda'],true)){
            $role=(string)$agreement['pihak_kedua_pimpinan_jenis'];
            $active=RegionalLeadershipService::activeOfficial($this->db,$wilayah,$year,$role,$date);
            if($active)$second=$this->formatRegionalSignatory($active,(string)$agreement['nama_wilayah']);
            else{
                $titles=RegionalLeadershipService::titles($wilayah,(string)$agreement['nama_wilayah']);
                $second=['jabatan'=>$titles[$role],'nama'=>'','nip'=>''];
            }
        }elseif(!empty($agreement['pihak_kedua_struktur_id'])){
            $second=$this->activeAgreementStructure((int)$agreement['pihak_kedua_struktur_id'],$opd,$wilayah,$year,$date);
        }else{
            $second=$first&&!empty($first['parent_id'])
                ?$this->activeAgreementStructure((int)$first['parent_id'],$first['parent_kd_opd']?:$opd,$wilayah,$year,$date)
                :$this->activeRegionalHead($wilayah,$year,$date,(string)$agreement['nama_wilayah']);
        }
        $blank=['jabatan'=>'','nama'=>'','nip'=>''];
        return ['first'=>$first??$blank,'second'=>$second??$blank];
    }

    private function agreementFirstSignatory(array $agreement,string $opd,string $wilayah,int $year,string $date):?array
    {
        $structureId=(int)($agreement['pihak_pertama_struktur_id']??0);
        if ($structureId) return $this->activeAgreementStructure($structureId,$opd,$wilayah,$year,$date);
        $employeeId=(int)($agreement['pihak_pertama_pegawai_id']??0);
        $employee=$employeeId?$this->activeEmployeeStructure($employeeId,$opd,$wilayah,$year,$date):null;
        return $employee??$this->activeAgreementStructure(0,$opd,$wilayah,$year,$date);
    }

    private function activeRegionalHead(string $wilayah,int $year,string $date,string $regionName):?array
    {
        $official=RegionalLeadershipService::activeOfficial($this->db,$wilayah,$year,'kepala',$date);
        if($official)return $this->formatRegionalSignatory($official,$regionName);
        $role=RegionalLeadershipService::officeCode($wilayah,$regionName);
        $head=$this->activeAgreementStructure(0,$role,$wilayah,$year,$date);
        if(!$head||!preg_match('/gubernur|wali.?kota|bupati|kepala daerah/i',$head['jabatan']))return null;
        return $head;
    }

    private function formatRegionalSignatory(array $official,string $regionName):array
    {
        $titles=RegionalLeadershipService::titles((string)$official['kd_wilayah'],$regionName);
        $title=$titles[(string)$official['jenis_pimpinan']]??$titles['kepala'];
        $nip='';
        if(!empty($official['pegawai_id'])){
            $employee=$this->db->query(
                'SELECT nip FROM db_asn_pemda_neo WHERE id=? AND is_deleted=0 AND disable=0 LIMIT 1',
                [(int)$official['pegawai_id']]
            )->fetch();
            $nip=trim((string)($employee['nip']??''));
        }
        return ['id'=>0,'pimpinan_id'=>(int)$official['id'],'jenis_pimpinan'=>(string)$official['jenis_pimpinan'],'jabatan'=>$title,'nama'=>RegionalLeadershipService::displayName($official),'nip'=>$nip];
    }

    private function activeEmployeeStructure(int $employeeId,string $opd,string $wilayah,int $year,string $date):?array
    {
        $row=$this->db->query(
            'SELECT s.id,s.pegawai_id,s.nama_jabatan,s.parent_id,s.parent_kd_opd,a.nama,a.gelar_depan,a.gelar,a.nip
             FROM struktur_jabatan_opd_neo s
             JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id
               AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
               AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
             WHERE s.pegawai_id=? AND s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
               AND s.status_jabatan="AKTIF" AND s.berlaku_mulai<=?
               AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)
             ORDER BY s.berlaku_mulai DESC,s.urutan,s.id LIMIT 1',
            [$employeeId,$wilayah,$opd,$year,$date,$date]
        )->fetch();
        return $row?$this->formatAgreementSignatory($row):null;
    }

    private function activeAgreementStructure(int $id,string $opd,string $wilayah,int $year,string $date):?array
    {
        $base='SELECT s.id,s.pegawai_id,s.nama_jabatan,s.parent_id,s.parent_kd_opd,a.nama,a.gelar_depan,a.gelar,a.nip
            FROM struktur_jabatan_opd_neo s
            JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
                AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
            WHERE s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
                AND s.status_jabatan="AKTIF" AND s.berlaku_mulai<=?
                AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)';
        if($id){
            $row=$this->db->query($base.' AND s.id=? LIMIT 1',[$wilayah,$opd,$year,$date,$date,$id])->fetch();
            if($row)return $this->formatAgreementSignatory($row);
            return null;
        }
        $row=$this->db->query(
            $base." ORDER BY (LOWER(s.nama_jabatan) REGEXP 'kepala|direktur') DESC,(s.parent_id IS NULL) DESC,s.urutan,s.id LIMIT 1",
            [$wilayah,$opd,$year,$date,$date]
        )->fetch();
        return $row?$this->formatAgreementSignatory($row):null;
    }

    private function formatAgreementSignatory(array $row):array
    {
        $parts=array_filter([trim((string)($row['gelar_depan']??'')),trim((string)($row['nama']??'')),trim((string)($row['gelar']??''))],static fn($part)=>$part!=='');
        return ['id'=>(int)$row['id'],'pegawai_id'=>(int)$row['pegawai_id'],'parent_id'=>(int)($row['parent_id']??0),'parent_kd_opd'=>(string)($row['parent_kd_opd']??''),'jabatan'=>(string)$row['nama_jabatan'],'nama'=>implode(' ',$parts),'nip'=>trim((string)($row['nip']??''))];
    }

    private function renderAgreementIndicatorPage(TCPDF $pdf,int $year,string $title,string $layout,string $basis,array $groups):void
    {
        $pdf->AddPage('P');
        $this->heading($pdf,'PERJANJIAN KINERJA TAHUN '.$year);
        $pdf->SetFont('helvetica','B',9);
        $pdf->MultiCell(0,5,$title,0,'C');

        $primary=$layout==='utama';
        $grouped=$layout==='kelompok';
        $indicatorWidth=$primary?34:($grouped?60:76);
        $targetWidth=$primary?14:($grouped?17:18);
        $amountWidth=$grouped?34:$targetWidth;
        $headingStyle='background-color:#eaf2f6;font-weight:bold';
        $html='<table width="100%" border="1" cellpadding="3"><thead><tr style="'.$headingStyle.'">'
            .'<th width="6%">No.</th>';
        if($primary)$html.='<th width="22%">TUJUAN</th><th width="24%">SASARAN</th>';
        $html.='<th width="'.$indicatorWidth.'%">INDIKATOR</th><th width="'.$amountWidth.'%"'
            .($grouped?' colspan="2"':'').'>Target</th></tr></thead><tbody>';
        $descriptionColumns=$primary?3:1;
        $descriptionWidth=94-$amountWidth;
        $totalColumns=1+$descriptionColumns+($grouped?2:1);
        $letter=ord('A');
        $hasRows=false;
        foreach($groups as $group=>$rows){
            if($group!==''){
                $html.='<tr nobr="true" style="'.$headingStyle.'"><td width="6%">'.chr($letter++).'</td><td colspan="'
                    .($totalColumns-1).'" width="94%">'.$this->e($group).'</td></tr>';
            }
            foreach($rows as $index=>$row){
                $hasRows=true;
                $indicator=$row['indikator_kinerja'];
                if(!empty($row['kode_iku']))$indicator=$row['kode_iku'].' — '.$indicator;
                $unit=trim((string)($row['satuan']??''));
                $target=$this->number($row['target']);
                if($layout==='tambahan' && is_numeric($row['target'])){
                    $target=rtrim(rtrim(number_format((float)$row['target'],4,',','.'),'0'),',');
                }
                if(!$grouped && $unit!==''){
                    if($primary)$indicator.=' ('.$unit.')';
                    if($unit==='%')$target.='%';
                    elseif(!$primary)$target.=' '.$unit;
                }
                $html.='<tr nobr="true" style="background-color:#f1f5f9"><td width="6%" align="center">'.($index+1).'</td>';
                if($primary){
                    $html.='<td width="22%">'.$this->e($row['nama_tujuan']??'').'</td>'
                        .'<td width="24%">'.$this->e($row['sasaran_kinerja']).'</td>';
                }
                $html.='<td width="'.$indicatorWidth.'%"><b>'.$this->e($indicator).'</b></td>'
                    .'<td width="'.$targetWidth.'%" align="right"><b>'.$this->e($target).'</b></td>';
                if($grouped)$html.='<td width="'.$targetWidth.'%">'.$this->e($unit).'</td>';
                $html.='</tr>';
                $allocations=$row['rincian_pagu']??[];
                if(!$allocations && (($row['anggaran']??null)!==null || !empty($row['program_kegiatan']) || !empty($row['nama_sub_kegiatan']))){
                    $description=implode('<br>',array_map(fn($value)=>$this->e($value),array_filter([
                        $row['program_kegiatan']??'',$row['nama_sub_kegiatan']??'',
                    ])));
                    $amount=isset($row['anggaran'])?'Rp '.number_format((float)$row['anggaran'],0,',','.'):'';
                    $html.='<tr nobr="true"><td width="6%"></td><td colspan="'.$descriptionColumns.'" width="'.$descriptionWidth.'%">'
                        .$description.'</td><td '.($grouped?'colspan="2" ':'').'width="'.$amountWidth.'%" align="right">'.$amount.'</td></tr>';
                }
                $previousProgram=$previousActivity=null;
                foreach($allocations as $sub){
                    $description='';
                    if($sub['kode_program']!==$previousProgram){
                        $program=PerformanceAgreementBudget::label($sub['kode_program'],$sub['nama_program']);
                        $description.='<b>Program</b> '.$this->e($program).'<br>';
                        $previousActivity=null;
                    }
                    if($sub['kode_kegiatan']!==$previousActivity){
                        $activity=PerformanceAgreementBudget::label($sub['kode_kegiatan'],$sub['nama_kegiatan']);
                        $description.='<b>Kegiatan</b> '.$this->e($activity).'<br>';
                    }
                    $description.='<b>Sub Kegiatan</b> '.$this->e(PerformanceAgreementBudget::label($sub['kd_sub_keg'],$sub['uraian']));
                    $html.='<tr nobr="true"><td width="6%"></td><td colspan="'.$descriptionColumns.'" width="'.$descriptionWidth.'%">'
                        .$description.'</td><td '.($grouped?'colspan="2" ':'').'width="'.$amountWidth.'%" align="right">'
                        .$this->e($basis).'<br>Rp '.number_format((float)$sub['anggaran'],0,',','.').'</td></tr>';
                    $previousProgram=$sub['kode_program'];
                    $previousActivity=$sub['kode_kegiatan'];
                }
            }
        }
        if(!$hasRows)$html.='<tr><td colspan="'.$totalColumns.'" width="100%" align="center">—</td></tr>';
        $pdf->SetFont('helvetica','',8);
        $pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
    }

    private function renderAgreementCoverPage(TCPDF $pdf,array $agreement,array $signatories):void
    {
        $margins=$pdf->getMargins();
        $left=(float)$margins['left'];
        $width=$pdf->getPageWidth()-$left-(float)$margins['right'];
        $y=max(14.0,(float)$margins['top']+3);
        $pdf->SetTextColor(0,0,0);
        $pdf->setCellHeightRatio(1.12);
        $pdf->SetFont('times','B',13);
        foreach([
            'PERNYATAAN PERJANJIAN KINERJA',
            mb_strtoupper((string)$agreement['nama_opd'],'UTF-8'),
            $this->agreementRegionHeading($agreement),
        ] as $line){
            $pdf->SetXY($left,$y);
            $pdf->MultiCell($width,6.5,$line,0,'C');
            $y=$pdf->GetY();
        }

        $logo=OfficialLetterheadPdfService::regionalLogoPath($agreement);
        if($logo){
            $dimensions=getimagesize($logo);
            if($dimensions&&$dimensions[0]>0&&$dimensions[1]>0){
                $logoWidth=22.0;
                $logoHeight=min(25.0,$logoWidth*$dimensions[1]/$dimensions[0]);
                OfficialLetterheadPdfService::image($pdf,$logo,($pdf->getPageWidth()-$logoWidth)/2,$y+2,$logoWidth,$logoHeight);
                $y+=$logoHeight+5;
            }
        }

        $pdf->SetXY($left,$y+1);
        $pdf->SetFont('times','B',13);
        $pdf->MultiCell($width,7,'PERJANJIAN KINERJA TAHUN '.(int)$agreement['tahun'],0,'C');
        if ($agreement['status'] === 'draft') {
            $pdf->SetFont('times','B',9);
            $number = (string)$agreement['nomor_dokumen'];
            $pdf->Cell($width,5,str_starts_with($number,'DRAF/') ? $number : 'DRAF '.$number,0,1,'C');
        }
        $y=$pdf->GetY()+($agreement['status'] === 'draft' ? 2 : 7);

        $pdf->SetFont('times','',11);
        $pdf->SetXY($left+7,$y);
        $pdf->MultiCell($width-14,5.5,'Dalam rangka mewujudkan manajemen pemerintahan yang efektif, transparan, dan akuntabel serta berorientasi pada hasil, kami yang bertanda tangan di bawah ini:'."\n",0,'J');
        $y=$pdf->GetY()+2;

        $firstTitle=$this->agreementSignatoryTitle($signatories['first']['jabatan']??'',$agreement,true);
        $secondTitle=$this->agreementSignatoryTitle($signatories['second']['jabatan']??'',$agreement,false);
        $y=$this->renderAgreementCoverField($pdf,$left+16,$y,$width-32,'Nama',(string)($signatories['first']['nama']??''));
        $y=$this->renderAgreementCoverField($pdf,$left+16,$y,$width-32,'Jabatan',$firstTitle);
        $pdf->SetXY($left+16,$y+1);
        $pdf->MultiCell($width-32,5.5,'Selanjutnya disebut pihak pertama.',0,'L');
        $y=$pdf->GetY()+1;
        $y=$this->renderAgreementCoverField($pdf,$left+16,$y,$width-32,'Nama',(string)($signatories['second']['nama']??''));
        $y=$this->renderAgreementCoverField($pdf,$left+16,$y,$width-32,'Jabatan',$secondTitle);
        $pdf->SetXY($left+16,$y+1);
        $pdf->MultiCell($width-32,5.5,'Selaku atasan pihak pertama, selanjutnya disebut pihak kedua.',0,'L');
        $y=$pdf->GetY()+4;

        $pdf->SetXY($left+7,$y);
        $pdf->MultiCell($width-14,5.5,'Pihak pertama berjanji akan mewujudkan target kinerja yang seharusnya sesuai lampiran perjanjian ini, dalam rangka mencapai target kinerja jangka menengah seperti yang telah ditetapkan dalam dokumen perencanaan. Keberhasilan dan kegagalan pencapaian target kinerja tersebut menjadi tanggung jawab kami.'."\n",0,'J');
        $y=$pdf->GetY()+3;
        $pdf->SetXY($left+7,$y);
        $pdf->MultiCell($width-14,5.5,'Pihak kedua akan melakukan supervisi yang diperlukan serta akan melakukan evaluasi terhadap capaian kinerja dari perjanjian ini dan mengambil tindakan yang diperlukan dalam rangka pemberian penghargaan dan sanksi.'."\n",0,'J');

        $date=$agreement['tanggal_penetapan']?:$agreement['tanggal_dokumen'];
        $monthYear=preg_replace('/^\d+\s+/','',$this->indonesianDate((string)$date));
        $regionName=mb_convert_case(mb_strtolower((string)$agreement['nama_wilayah'],'UTF-8'),MB_CASE_TITLE,'UTF-8');
        $signatureY=$pdf->GetY()+10;
        $pdf->SetXY($left,$signatureY-7);
        $pdf->SetFont('times','',11);
        $pdf->Cell($width,6,$regionName.', '.$monthYear,0,1,'R');

        $columnGap=8.0;
        $columnWidth=($width-$columnGap)/2;
        $parties=[
            ['label'=>'Pihak Kedua,','title'=>$secondTitle,'signatory'=>$signatories['second']??[]],
            ['label'=>'Pihak Pertama,','title'=>$firstTitle,'signatory'=>$signatories['first']??[]],
        ];
        foreach($parties as $index=>$party){
            $x=$left+$index*($columnWidth+$columnGap);
            $pdf->SetXY($x,$signatureY);
            $pdf->SetFont('times','',11);
            $pdf->MultiCell($columnWidth,5.5,$party['label']."\n".mb_strtoupper($party['title'],'UTF-8'),0,'C');
            $pdf->SetXY($x,$signatureY+25);
            $pdf->SetFont('times','BU',10);
            $pdf->MultiCell($columnWidth,5.5,mb_strtoupper((string)($party['signatory']['nama']??''),'UTF-8'),0,'C');
            $nip=trim((string)($party['signatory']['nip']??''));
            if($nip!==''){
                $pdf->SetX($x);
                $pdf->SetFont('times','',10);
                $pdf->MultiCell($columnWidth,5.5,'NIP. '.$nip,0,'C');
            }
        }
        $pdf->SetFont('helvetica','',10);
        $pdf->SetTextColor(0,0,0);
        $pdf->setCellHeightRatio(1.25);
    }

    private function agreementRegionHeading(array $agreement):string
    {
        $name=mb_strtoupper((string)$agreement['nama_wilayah'],'UTF-8');
        $type=strtolower((string)($agreement['wilayah_status']??''));
        return match($type){
            'prov','provinsi'=>'PROVINSI '.$name,
            'kota'=>'KOTA '.$name,
            default=>'KAB. '.$name,
        };
    }

    private function agreementSignatoryTitle(string $title,array $agreement,bool $first):string
    {
        $title=trim($title);
        if($first&&preg_match('/^kepala\s+(opd|perangkat daerah)$/i',$title)){
            return 'Kepala '.trim((string)($agreement['nama_opd']??''));
        }
        return $title;
    }

    private function renderAgreementCoverField(TCPDF $pdf,float $x,float $y,float $width,string $label,string $value):float
    {
        $pdf->SetXY($x,$y);
        $pdf->Cell(25,5.8,$label,0,0,'L');
        $pdf->Cell(5,5.8,':',0,0,'C');
        $pdf->MultiCell($width-30,5.8,$value,0,'L');
        return $pdf->GetY();
    }

    private function renderAgreementTable(TCPDF $pdf,array $rows,string $contextLabel='Sasaran / Aspek'):void
    {
        $columns=[
            'nomor'=>['label'=>'No.','width'=>7],
            'sasaran_kinerja'=>['label'=>$contextLabel,'width'=>15],
            'indikator_kinerja'=>['label'=>'Indikator Kinerja','width'=>22],
            'target'=>['label'=>'Target','width'=>8],
            'satuan'=>['label'=>'Satuan','width'=>9],
            'program_kegiatan'=>['label'=>'Program / Kegiatan','width'=>13],
            'nama_sub_kegiatan'=>['label'=>'Sub Kegiatan','width'=>11],
            'anggaran'=>['label'=>'Pagu Dukungan','width'=>15],
        ];
        $html='<table border="1" cellpadding="2" width="100%"><thead><tr style="background-color:#d9eaf3;font-weight:bold">';
        foreach($columns as $column)$html.='<th width="'.$column['width'].'%">'.$this->e($column['label']).'</th>';
        $html.='</tr></thead><tbody>';
        foreach($rows as $index=>$row){
            $html.='<tr><td width="'.$columns['nomor']['width'].'%" align="center">'.($index+1).'</td>';
            foreach(array_slice($columns,1,null,true) as $field=>$column){
                $value=$row[$field]??'';
                if($field==='indikator_kinerja' && $contextLabel==='Sasaran / Aspek' && !empty($row['kode_iku'])){
                    $value=$row['kode_iku'].' — '.$value;
                }
                if ($field==='program_kegiatan' && count($row['program_pendukung'] ?? [])>1) {
                    $value=count($row['program_pendukung']).' program, '.$row['jumlah_kegiatan_pendukung'].' kegiatan (lihat rincian)';
                }
                if($field==='nama_sub_kegiatan' && !empty($row['rincian_pagu']) && empty($row['kd_sub_keg'])){
                    $value=count($row['rincian_pagu']).' subkegiatan (lihat rincian pagu)';
                }
                if($value!==''&&$field==='target')$value=$this->number($value);
                if($value!==''&&$field==='anggaran'){
                    $unassigned=(float)$value===0.0
                        && in_array($row['sumber_anggaran']??'', ['renja','rka','dpa','dppa'],true)
                        && trim((string)($row['kd_sub_keg']??''))===''
                        && trim((string)($row['program_kegiatan']??''))==='';
                    $value=$unassigned?'':'Rp '.number_format((float)$value,0,',','.');
                }
                $align=$field==='anggaran'?' align="right"':'';
                $html.='<td width="'.$column['width'].'%"'.$align.'>'.$this->e($value!==''?$value:'-').'</td>';
            }
            $html.='</tr>';
        }
        if(!$rows){
            $html.='<tr>';
            foreach($columns as $column)$html.='<td width="'.$column['width'].'%" align="center">-</td>';
            $html.='</tr>';
        }
        $pdf->SetFont('helvetica','',7);
        $pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
    }

    private function agreementBudgetRows(array $agreement):array
    {
        [$wilayah,$opd,$year]=$this->scope();
        $basis=(string)($agreement['jenis_anggaran']??'dpa');
        if(!in_array($basis,['dpa','dppa'],true))throw new RuntimeException('Basis anggaran Perjanjian Kinerja tidak valid.');
        $approvalTypes=$basis==='dpa'?"jenis='DPA'":"jenis IN ('PARSIAL','PERUBAHAN')";
        $approval=$this->db->query(
            "SELECT nomor,tanggal FROM anggaran_pengesahan_neo
             WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND status='DISAHKAN'
                 AND $approvalTypes AND tanggal<=?
             ORDER BY tanggal DESC,urutan DESC,id DESC LIMIT 1",
            [$wilayah,$opd,$year,$agreement['tanggal_dokumen']]
        )->fetch()?:null;
        $draft = $agreement['status']==='draft';
        $subactivities=(new PerformanceAgreementBudget($this->db,[$wilayah,$opd,$year]))->subactivities($basis,!$draft);
        return ['approval'=>$approval,'rows'=>$this->agreementBudgetPrograms($subactivities),'subactivities'=>$subactivities,'is_draft'=>$draft];
    }

    private function agreementBudgetPrograms(array $subactivities): array
    {
        $programs=[];
        foreach($subactivities as $sub){
            $code=$sub['kode_program'];
            $programs[$code]??=['kode_program'=>$code,'program_kegiatan'=>$sub['nama_program'] ?? $code,'anggaran'=>0];
            $programs[$code]['anggaran']+=$sub['anggaran'];
        }
        return array_values($programs);
    }

    private function renderAgreementAllocationDetails(TCPDF $pdf,array $details,string $basis,bool $draft):void
    {
        $covered=[];
        foreach($details as $row){
            $label=$row['kode_iku']?:$row['indikator_kinerja'];
            foreach($row['rincian_pagu'] ?? [] as $sub){
                $code=$sub['kd_sub_keg'];
                $covered[$code]??=$sub+['indikator'=>[]];
                $covered[$code]['indikator'][$label]=true;
            }
        }
        if(!$covered)return;
        ksort($covered,SORT_STRING);

        $pdf->AddPage('P');
        $this->heading($pdf,'RINCIAN PAGU '.($draft ? 'DRAF ' : '').$basis.' PENDUKUNG INDIKATOR');
        $pdf->SetFont('helvetica','',8);
        $pdf->MultiCell(0,5,'Total pagu menghitung setiap subkegiatan satu kali, termasuk subkegiatan yang mendukung beberapa indikator.',0,'L');
        $html='<table border="1" cellpadding="2" width="100%"><thead><tr style="background-color:#d9eaf3;font-weight:bold">'
            .'<th width="20%">Indikator</th><th width="32%">Program / Kegiatan</th>'
            .'<th width="32%">Subkegiatan</th><th width="16%">Pagu</th></tr></thead><tbody>';
        foreach($covered as $sub){
            $program=PerformanceAgreementBudget::label($sub['kode_program'],$sub['nama_program']);
            $activity=PerformanceAgreementBudget::label($sub['kode_kegiatan'],$sub['nama_kegiatan']);
            $name=PerformanceAgreementBudget::label($sub['kd_sub_keg'],$sub['uraian']);
            $html.='<tr nobr="true"><td width="20%">'.$this->e(implode(', ',array_keys($sub['indikator']))).'</td><td width="32%">'
                .$this->e($program).'<br>'.$this->e($activity).'</td><td width="32%">'.$this->e($name)
                .'</td><td width="16%" align="right">Rp '.number_format((float)$sub['anggaran'],0,',','.').'</td></tr>';
        }
        $html.='<tr style="font-weight:bold;background-color:#f1f5f9"><td colspan="3" width="84%" align="right">TOTAL PAGU UNIK ('.count($covered).' SUBKEGIATAN)</td>'
            .'<td width="16%" align="right">Rp '.number_format(array_sum(array_column($covered,'anggaran')),0,',','.').'</td></tr>';
        $pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
    }

    private function agreementDetails(array $agreement,array $subactivities):array
    {
        $scope=$this->scope();
        $details=$this->db->query(
            'SELECT d.*,i.kode_iku,t.nama_tujuan,p.kode_program kode_program_renstra,p.uraian nama_program_renstra,
                    CONCAT_WS(" — ",NULLIF(d.kd_sub_keg,""),NULLIF(r.uraian,"")) nama_sub_kegiatan
             FROM perjanjian_kinerja_detail_neo d
             LEFT JOIN iku_opd_neo i ON i.id=d.iku_id
                 AND i.kd_wilayah COLLATE utf8mb4_general_ci=d.kd_wilayah COLLATE utf8mb4_general_ci
                 AND i.kd_opd COLLATE utf8mb4_general_ci=d.kd_opd COLLATE utf8mb4_general_ci
                 AND i.is_deleted=0
             LEFT JOIN program_renstra_neo p ON p.id=i.program_renstra_id AND p.is_deleted=0
             LEFT JOIN sasaran_renstra_neo s ON s.id=i.sasaran_renstra_id AND s.is_deleted=0
             LEFT JOIN tujuan_renstra_neo t ON t.id=s.tujuan_id AND t.is_deleted=0
             LEFT JOIN rekening_kegiatan r ON r.id=(
                 SELECT rk.id FROM rekening_kegiatan rk
                 WHERE rk.kd_wilayah COLLATE utf8mb4_general_ci=d.kd_wilayah COLLATE utf8mb4_general_ci
                     AND rk.level="sub_kegiatan"
                     AND rk.kode COLLATE utf8mb4_general_ci=d.kd_sub_keg COLLATE utf8mb4_general_ci
                 ORDER BY rk.id LIMIT 1
             )
             WHERE d.perjanjian_kinerja_id=? AND d.kd_wilayah=? AND d.kd_opd=? AND d.tahun=? AND d.is_deleted=0
             ORDER BY FIELD(d.bagian,"utama","indikator_tambahan","ikk","geografi","demografi","geografi_demografi","lainnya"),d.nomor_urut,d.id',
            [(int)$agreement['id'],...$scope]
        )->fetchAll();
        $resolver=new PerformanceAgreementBudget($this->db,$scope);
        $paths=$resolver->treeSubactivityCodes(array_filter(array_column($details,'pohon_kinerja_id')));
        $basis=(string)($agreement['jenis_anggaran']??'dpa');
        foreach($details as &$row){
            $resolved=$resolver->resolve($row,$basis,$subactivities,$paths[$row['pohon_kinerja_id'] ?? 0] ?? []);
            $matchesSaved=($resolved['anggaran']===null)===($row['anggaran']===null);
            if($agreement['status']==='draft' || ($matchesSaved && (float)$resolved['anggaran']===(float)$row['anggaran'])){
                $row=$resolved;
            }
        }
        unset($row);
        return $details;
    }

    private function renderAgreementBudgetTable(TCPDF $pdf,array $rows):void
    {
        $html='<table border="1" cellpadding="4" width="100%"><thead><tr style="background-color:#d9eaf3;font-weight:bold"><th width="10%">No.</th><th width="18%">Kode Program</th><th width="52%">Program</th><th width="20%">Pagu</th></tr></thead><tbody>';
        $total=0.0;
        foreach($rows as $index=>$row){
            $amount=(float)$row['anggaran'];$total+=$amount;
            $html.='<tr><td width="10%" align="center">'.($index+1).'</td><td width="18%">'.$this->e($row['kode_program']).'</td><td width="52%">'.$this->e($row['program_kegiatan']).'</td><td width="20%" align="right">Rp '.number_format($amount,0,',','.').'</td></tr>';
        }
        if(!$rows)$html.='<tr><td width="10%" align="center">-</td><td width="18%" align="center">-</td><td width="52%" align="center">-</td><td width="20%" align="center">-</td></tr>';
        else $html.='<tr style="font-weight:bold;background-color:#f1f5f9"><td colspan="3" align="right">TOTAL PAGU</td><td width="20%" align="right">Rp '.number_format($total,0,',','.').'</td></tr>';
        $pdf->SetFont('helvetica','',8);
        $pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
    }

    private function indonesianDate(string $date):string
    {
        $timestamp=strtotime($date);
        if($timestamp===false)return $date;
        $months=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        return (int)date('j',$timestamp).' '.$months[(int)date('n',$timestamp)-1].' '.date('Y',$timestamp);
    }

    private function buildPerformanceBranch(array $node,int $ikuId,array $children,array $activities,array &$visited):?array
    {
        $id=(int)$node['id'];
        if(isset($visited[$id]))return null;
        $visited[$id]=true;$branchChildren=[];
        foreach($children[$id]??[] as $child)if((int)($child['iku_id']??0)===$ikuId){$branch=$this->buildPerformanceBranch($child,$ikuId,$children,$activities,$visited);if($branch)$branchChildren[]=$branch;}
        foreach($activities[$id]??[] as $activity)$branchChildren[]=['kind'=>'activity','data'=>$activity,'children'=>[]];
        return ['kind'=>'performance','data'=>$node,'children'=>$branchChildren];
    }

    private function paginatePerformanceTree(array $node,int $maxLeaves):array
    {
        if(empty($node['children']))return[$node];
        $groups=[];$group=[];$groupLeaves=0;
        foreach($node['children'] as $child){
            $childLeaves=$this->performanceTreeLeafCount($child);
            if($childLeaves>$maxLeaves){
                if($group){$groups[]=$group;$group=[];$groupLeaves=0;}
                foreach($this->paginatePerformanceTree($child,$maxLeaves) as $childPage)$groups[]=[$childPage];
                continue;
            }
            if($group&&$groupLeaves+$childLeaves>$maxLeaves){$groups[]=$group;$group=[];$groupLeaves=0;}
            $group[]=$child;$groupLeaves+=$childLeaves;
        }
        if($group)$groups[]=$group;
        $pages=[];
        foreach($groups as $groupChildren){
            $pageNode=$node;$pageNode['children']=[];
            foreach($groupChildren as $child){
                foreach($this->paginatePerformanceTree($child,$maxLeaves) as $childPage)$pageNode['children'][]=$childPage;
            }
            $pages[]=$pageNode;
        }
        return$pages?:[$node];
    }

    private function performanceTreeLeafCount(array $node):int
    {
        if(empty($node['children']))return 1;
        return array_sum(array_map(fn($child)=>$this->performanceTreeLeafCount($child),$node['children']));
    }

    private function renderPerformanceTreePage(TCPDF $pdf,array $tree,int $year):void
    {
        $margins=$pdf->getMargins();$labelWidth=21.0;
        $treeX=(float)$margins['left']+$labelWidth;$treeWidth=$pdf->getPageWidth()-(float)$margins['left']-(float)$margins['right']-$labelWidth;
        $rows=[];$edges=[];
        $this->collectPerformanceTreeLayout($pdf,$tree,$treeX,$treeWidth,0,$rows,$edges);
        $rowHeights=[];foreach($rows as $depth=>$row)$rowHeights[$depth]=max(array_column($row,'height'));
        $rowY=[];$y=$pdf->GetY()+3;
        foreach($rowHeights as $depth=>$height){$rowY[$depth]=$y;$y+=$height+($depth===0?5:8);}
        foreach($edges as [$parentDepth,$parentIndex,$childDepth,$childIndex]){
            $parent=$rows[$parentDepth][$parentIndex];$child=$rows[$childDepth][$childIndex];
            $startX=$parent['x']+$parent['width']/2;$endX=$child['x']+$child['width']/2;
            $startY=$rowY[$parentDepth]+$parent['height'];$endY=$rowY[$childDepth];
            $midY=$startY+max(2,($endY-$startY)*0.52);
            $pdf->SetDrawColor(125,145,163);$pdf->SetLineWidth(0.45);
            $pdf->Line($startX,$startY,$startX,$midY);$pdf->Line($startX,$midY,$endX,$midY);$pdf->Line($endX,$midY,$endX,$endY-1.8);
            $pdf->Line($endX-1.1,$endY-2.1,$endX,$endY);$pdf->Line($endX+1.1,$endY-2.1,$endX,$endY);
        }
        foreach($rows as $depth=>$row){
            $label=$this->performanceTreeRowLabel($row[0]['node'],$depth);
            $pdf->SetFont('helvetica','B',6.5);$pdf->SetTextColor(90,105,120);
            $pdf->MultiCell($labelWidth-2,0,$label,0,'R',false,1,(float)$margins['left'],$rowY[$depth]+($rowHeights[$depth]/2)-2,true,0,false,false,0,'M',false);
            foreach($row as $item)$this->drawPerformanceTreeCard($pdf,$item['node'],$item['x'],$rowY[$depth],$item['width'],$item['height']);
        }
        $pdf->SetY(min($pdf->getPageHeight()-(float)$margins['bottom'],max($pdf->GetY(),$y)));
        $pdf->SetFont('helvetica','',7);$pdf->SetTextColor(110,120,130);
        $pdf->Cell(0,4,'IKU '.$tree['data']['kode_iku'].' | Tahun '.$year.' | Halaman '.$pdf->getAliasNumPage().' dari '.$pdf->getAliasNbPages(),0,0,'R');
    }

    private function collectPerformanceTreeLayout(TCPDF $pdf,array $node,float $x,float $width,int $depth,array &$rows,array &$edges,?array $parent=null):int
    {
        $kind=(string)$node['kind'];$data=$node['data'];$label='';$title='';$details=[];
        if($kind==='iku'){
            $label='INDIKATOR KINERJA UTAMA';$title=trim((string)$data['kode_iku'].' - '.(string)$data['nama_indikator']);
            $details[]='Target akhir: '.$this->number($data['target_akhir']).' '.($data['satuan']?:'');
        }elseif($kind==='performance'){
            $label=strtoupper(str_replace('_',' ',(string)$data['jenjang'])).' | '.strtoupper(str_replace('_',' ',(string)$data['jenis_kinerja']));
            $title=trim((string)$data['kode_kinerja'].' - '.(string)$data['uraian_kinerja']);
            $details[]='Indikator: '.(($data['indikator']??'')?:'-');
            $details[]='Target: '.$this->number($data['target']).' '.(($data['satuan']??'')?:'');
            $details[]='Penanggung jawab: '.(($data['penanggung_jawab']??'')?:'-');
            if(!empty($data['hubungan_sebab_akibat']))$details[]='Hubungan hasil: '.$data['hubungan_sebab_akibat'];
        }else{
            $label='SUB KEGIATAN';$title=trim((string)$data['kd_sub_keg'].' - '.(string)$data['nama_sub_kegiatan']);
            $details[]='Keluaran: '.(($data['indikator_keluaran']??'')?:'-');
            $details[]='Target: '.$this->number($data['target']).' '.(($data['satuan']??'')?:'').' | Pagu: Rp '.number_format((float)($data['pagu_indikatif']??0),0,',','.');
        }
        $innerWidth=max(8,$width-7.5);
        $height=$this->performanceTreeCardHeight($pdf,$kind,$label,$title,$details,$innerWidth);
        $index=count($rows[$depth]??[]);
        $rows[$depth][]=['node'=>$node,'x'=>$x,'width'=>$width,'height'=>$height];
        if($parent!==null)$edges[]=[$parent['depth'],$parent['index'],$depth,$index];
        $children=$node['children']??[];$leafTotal=$this->performanceTreeLeafCount($node);
        $offset=0;
        foreach($children as $child){
            $childLeaves=$this->performanceTreeLeafCount($child);$childWidth=$width*$childLeaves/$leafTotal;
            $childX=$x+$width*$offset/$leafTotal;
            $this->collectPerformanceTreeLayout($pdf,$child,$childX,$childWidth,$depth+1,$rows,$edges,['depth'=>$depth,'index'=>$index]);
            $offset+=$childLeaves;
        }
        return$index;
    }

    private function performanceTreeCardHeight(TCPDF $pdf,string $kind,string $label,string $title,array $details,float $width):float
    {
        $padding=3.0;$height=$padding*2;
        $pdf->SetFont('helvetica','B',6.5);$height+=$pdf->getStringHeight($width,$label,false,false,0,0)+1.0;
        $pdf->SetFont('helvetica','B',$kind==='iku'?10:7.6);$height+=$pdf->getStringHeight($width,$title,false,false,0,0)+1.2;
        $pdf->SetFont('helvetica','',$kind==='iku'?7.4:6.3);
        foreach($details as $detail)$height+=$pdf->getStringHeight($width,$detail,false,false,0,0)+0.5;
        return max($height,$kind==='iku'?17.0:20.0);
    }

    private function drawPerformanceTreeCard(TCPDF $pdf,array $node,float $x,float $y,float $width,float $height):void
    {
        $kind=(string)$node['kind'];$data=$node['data'];
        $palette=[
            'iku'=>['fill'=>[23,50,77],'border'=>[23,50,77],'accent'=>[33,133,208],'label'=>[220,235,247],'text'=>[255,255,255]],
            'strategis'=>['fill'=>[255,249,226],'border'=>[235,190,55],'accent'=>[235,190,55],'label'=>[145,102,0],'text'=>[45,50,55]],
            'taktis'=>['fill'=>[231,247,245],'border'=>[0,167,157],'accent'=>[0,167,157],'label'=>[0,112,106],'text'=>[45,50,55]],
            'operasional'=>['fill'=>[232,243,252],'border'=>[33,133,208],'accent'=>[33,133,208],'label'=>[18,93,150],'text'=>[45,50,55]],
            'activity'=>['fill'=>[244,245,246],'border'=>[145,153,161],'accent'=>[120,130,140],'label'=>[80,90,100],'text'=>[45,50,55]]
        ];
        if($kind==='iku')$style=$palette['iku'];
        elseif($kind==='activity')$style=$palette['activity'];
        else $style=$palette[(string)($data['jenjang']??'')]??$palette['operasional'];
        if($kind==='iku'){$label='INDIKATOR KINERJA UTAMA';$title=trim((string)$data['kode_iku'].' - '.(string)$data['nama_indikator']);$details=['Target akhir: '.$this->number($data['target_akhir']).' '.($data['satuan']?:'')];}
        elseif($kind==='performance'){$label=strtoupper(str_replace('_',' ',(string)$data['jenjang'])).' | '.strtoupper(str_replace('_',' ',(string)$data['jenis_kinerja']));$title=trim((string)$data['kode_kinerja'].' - '.(string)$data['uraian_kinerja']);$details=['Indikator: '.(($data['indikator']??'')?:'-'),'Target: '.$this->number($data['target']).' '.(($data['satuan']??'')?:''),'Penanggung jawab: '.(($data['penanggung_jawab']??'')?:'-')];if(!empty($data['hubungan_sebab_akibat']))$details[]='Hubungan hasil: '.$data['hubungan_sebab_akibat'];}
        else{$label='SUB KEGIATAN';$title=trim((string)$data['kd_sub_keg'].' - '.(string)$data['nama_sub_kegiatan']);$details=['Keluaran: '.(($data['indikator_keluaran']??'')?:'-'),'Target: '.$this->number($data['target']).' '.(($data['satuan']??'')?:'').' | Pagu: Rp '.number_format((float)($data['pagu_indikatif']??0),0,',','.')];}
        $pdf->SetFillColor(...$style['fill']);$pdf->SetDrawColor(...$style['border']);$pdf->SetLineWidth(0.35);$pdf->RoundedRect($x+1.1,$y,$width-2.2,$height,1.7,'1111','DF');
        $pdf->SetFillColor(...$style['accent']);$pdf->Rect($x+1.1,$y,1.4,$height,'F');
        $textX=$x+4.0;$textWidth=$width-7.5;$currentY=$y+2.6;
        $pdf->SetTextColor(...$style['label']);$pdf->SetFont('helvetica','B',6.5);
        $pdf->MultiCell($textWidth,0,$label,0,'L',false,1,$textX,$currentY,true,0,false,false,0,'T',false);$currentY=$pdf->GetY()+0.4;
        $pdf->SetTextColor(...$style['text']);$pdf->SetFont('helvetica','B',$kind==='iku'?10:7.6);
        $pdf->MultiCell($textWidth,0,$title,0,'L',false,1,$textX,$currentY,true,0,false,false,0,'T',false);$currentY=$pdf->GetY()+0.4;
        $pdf->SetFont('helvetica','',$kind==='iku'?7.4:6.3);
        foreach($details as $detail){$pdf->MultiCell($textWidth,0,$detail,0,'L',false,1,$textX,$currentY,true,0,false,false,0,'T',false);$currentY=$pdf->GetY()+0.3;}
    }

    private function performanceTreeRowLabel(array $node,int $depth):string
    {
        if($depth===0)return'IKU';
        if(($node['kind']??'')==='activity')return'SUB KEGIATAN';
        $jenjang=(string)($node['data']['jenjang']??'');
        return match($jenjang){'strategis'=>'KINERJA STRATEGIS','taktis'=>'KINERJA TAKTIS','operasional'=>'KINERJA OPERASIONAL',default=>'KINERJA'};
    }

    private function box(string $level,string $title,string $detail,string $background,string $foreground):string{return '<table align="center" cellpadding="5" width="78%" style="background-color:'.$background.';color:'.$foreground.'"><tr><td><b>'.$this->e($level).'</b><br><b>'.$this->e($title).'</b><br><span style="font-size:8px">'.$this->e($detail).'</span></td></tr></table>';}
    private function newPdf(string $orientation,string $title):TCPDF{$setup=PageSetupService::current($this->user);$pdf=PageSetupService::createPdf($setup,$orientation);$pdf->SetTitle($title);PageSetupService::applyPdf($pdf,$setup,[10,12,10,12]);$pdf->AddPage($orientation);return$pdf;}
    private function heading(TCPDF $pdf,string $title):void{[$wilayah,$opd,$year]=$this->scope();$meta=$this->db->query('SELECT COALESCE(w.uraian,?) wilayah,COALESCE(o.uraian,?) opd FROM (SELECT 1) x LEFT JOIN wilayah_neo w ON w.kode=? LEFT JOIN organisasi_neo o ON o.kode=? AND o.kd_wilayah=? LIMIT 1',[$wilayah,$opd,$wilayah,$opd,$wilayah])->fetch();$pdf->SetFont('helvetica','B',12);$pdf->Cell(0,6,$title,0,1,'C');$pdf->SetFont('helvetica','',9);$pdf->Cell(0,5,($meta['opd']??$opd).' — '.($meta['wilayah']??$wilayah).' — '.$year,0,1,'C');$pdf->Ln(3);}
    private function scope():array{$w=(string)($this->user['kd_wilayah']??'');$o=(string)($this->user['kd_opd']??'');$y=(int)($this->user['tahun']??0);if($w===''||$o===''||!$y)throw new RuntimeException('Scope wilayah, OPD, atau tahun belum lengkap');return[$w,$o,$y];}
    private function scopeParams(bool $annual):array{[$w,$o,$y]=$this->scope();return $annual?[$w,$o,$y]:[$w,$o];}
    private function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
    private function number(mixed $v):string{return $v===null||$v===''?'-':number_format((float)$v,2,',','.');}

    private function definitions():array{return[
      'iku_opd'=>['title'=>'DAFTAR INDIKATOR KINERJA OPD','annual'=>false,'columns'=>['jenis_indikator'=>'Jenis Indikator','kode_iku'=>'Kode Indikator','sasaran'=>'Sasaran Renstra','program'=>'Program Pendukung','nama_indikator'=>'Indikator Kinerja','formula_perhitungan'=>'Formula','satuan'=>'Satuan','target_akhir'=>'Target Akhir','sumber_data'=>'Sumber Data'],'widths'=>['jenis_indikator'=>12,'kode_iku'=>7,'sasaran'=>14,'program'=>15,'nama_indikator'=>18,'formula_perhitungan'=>12,'satuan'=>6,'target_akhir'=>6,'sumber_data'=>10],'sql'=>'SELECT i.jenis_indikator,i.kode_iku,COALESCE(s.nama_sasaran,"-") sasaran,COALESCE(p.uraian,"-") program,i.nama_indikator,i.formula_perhitungan,i.satuan,i.target_akhir,i.sumber_data FROM iku_opd_neo i LEFT JOIN sasaran_renstra_neo s ON s.id=i.sasaran_renstra_id LEFT JOIN program_renstra_neo p ON p.id=i.program_renstra_id JOIN renstra_neo rs ON rs.id=i.renstra_id AND rs.status="aktif" AND rs.is_deleted=0 WHERE i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0 ORDER BY FIELD(i.jenis_indikator,"utama","kunci","tambahan","geografi","demografi","geografi_demografi","lainnya"),i.kode_iku'],
      'perjanjian_kinerja_detail'=>['title'=>'PERJANJIAN KINERJA','columns'=>['nomor_dokumen'=>'Nomor Dokumen','sasaran_kinerja'=>'Sasaran Kinerja','indikator_kinerja'=>'Indikator Kinerja','target'=>'Target','satuan'=>'Satuan','program_kegiatan'=>'Program/Kegiatan','sub_kegiatan'=>'Sub Kegiatan','anggaran'=>'Anggaran'],'widths'=>['nomor_dokumen'=>11,'sasaran_kinerja'=>17,'indikator_kinerja'=>18,'target'=>7,'satuan'=>7,'program_kegiatan'=>15,'sub_kegiatan'=>15,'anggaran'=>10],'sql'=>'SELECT p.nomor_dokumen,d.sasaran_kinerja,d.indikator_kinerja,d.target,d.satuan,d.program_kegiatan,CASE WHEN d.kd_sub_keg IS NULL OR LENGTH(d.kd_sub_keg)=0 THEN NULL ELSE CONCAT_WS(" — ",d.kd_sub_keg,r.uraian) END sub_kegiatan,d.anggaran FROM perjanjian_kinerja_detail_neo d JOIN perjanjian_kinerja_neo p ON p.id=d.perjanjian_kinerja_id LEFT JOIN rekening_kegiatan r ON r.kode COLLATE utf8mb4_general_ci=d.kd_sub_keg COLLATE utf8mb4_general_ci AND r.kd_wilayah COLLATE utf8mb4_general_ci=d.kd_wilayah COLLATE utf8mb4_general_ci WHERE d.kd_wilayah=? AND d.kd_opd=? AND d.tahun=? AND d.is_deleted=0 ORDER BY p.nomor_dokumen,d.nomor_urut'],
      'pengukuran_kinerja'=>['title'=>'PENGUKURAN KINERJA','columns'=>['indikator_kinerja'=>'Indikator Kinerja','periode_label'=>'Periode','target_periode'=>'Target','realisasi_periode'=>'Realisasi','capaian_persen'=>'Capaian (%)','analisis_capaian'=>'Analisis Capaian','kendala'=>'Kendala','tindak_lanjut'=>'Tindak Lanjut'],'widths'=>['indikator_kinerja'=>20,'periode_label'=>9,'target_periode'=>8,'realisasi_periode'=>8,'capaian_persen'=>8,'analisis_capaian'=>18,'kendala'=>14,'tindak_lanjut'=>15],'sql'=>'SELECT d.indikator_kinerja,CONCAT(u.periode," ",u.nomor_periode) periode_label,u.target_periode,u.realisasi_periode,u.capaian_persen,u.analisis_capaian,u.kendala,u.tindak_lanjut FROM pengukuran_kinerja_neo u JOIN perjanjian_kinerja_detail_neo d ON d.id=u.perjanjian_kinerja_detail_id WHERE u.kd_wilayah=? AND u.kd_opd=? AND u.tahun=? AND u.is_deleted=0 ORDER BY d.indikator_kinerja,u.periode,u.nomor_periode'],
      'evaluasi_renstra'=>['title'=>'EVALUASI KINERJA RENSTRA','columns'=>['indikator'=>'Indikator','target_kumulatif'=>'Target Kumulatif','realisasi_kumulatif'=>'Realisasi Kumulatif','capaian_persen'=>'Capaian (%)','pagu_anggaran'=>'Pagu','realisasi_anggaran'=>'Realisasi Anggaran','faktor_pendorong'=>'Pendorong','faktor_penghambat'=>'Penghambat','tindak_lanjut'=>'Tindak Lanjut'],'widths'=>['indikator'=>18,'target_kumulatif'=>8,'realisasi_kumulatif'=>8,'capaian_persen'=>8,'pagu_anggaran'=>11,'realisasi_anggaran'=>11,'faktor_pendorong'=>12,'faktor_penghambat'=>12,'tindak_lanjut'=>12],'sql'=>'SELECT indikator,target_kumulatif,realisasi_kumulatif,capaian_persen,pagu_anggaran,realisasi_anggaran,faktor_pendorong,faktor_penghambat,tindak_lanjut FROM evaluasi_renstra_neo WHERE kd_wilayah=? AND kd_opd=? AND tahun_evaluasi=? AND is_deleted=0 ORDER BY indikator'],
      'evaluasi_renja'=>['title'=>'EVALUASI KINERJA RENJA','columns'=>['sub_kegiatan'=>'Sub Kegiatan','indikator'=>'Indikator','triwulan'=>'Triwulan','target_tahunan'=>'Target Tahunan','realisasi_kumulatif'=>'Realisasi Kumulatif','capaian_persen'=>'Capaian (%)','pagu_anggaran'=>'Pagu','realisasi_anggaran_kumulatif'=>'Realisasi Anggaran','tindak_lanjut'=>'Tindak Lanjut'],'widths'=>['sub_kegiatan'=>18,'indikator'=>17,'triwulan'=>6,'target_tahunan'=>8,'realisasi_kumulatif'=>8,'capaian_persen'=>7,'pagu_anggaran'=>10,'realisasi_anggaran_kumulatif'=>10,'tindak_lanjut'=>16],'sql'=>'SELECT CONCAT_WS(" — ",e.kd_sub_keg,r.uraian) sub_kegiatan,e.indikator,e.triwulan,e.target_tahunan,e.realisasi_kumulatif,CASE WHEN e.target_tahunan=0 THEN CASE WHEN e.realisasi_kumulatif=0 THEN 100 ELSE 0 END ELSE ROUND(e.realisasi_kumulatif/e.target_tahunan*100,2) END capaian_persen,e.pagu_anggaran,e.realisasi_anggaran_kumulatif,e.tindak_lanjut FROM evaluasi_renja_neo e LEFT JOIN rekening_kegiatan r ON r.kode COLLATE utf8mb4_general_ci=e.kd_sub_keg COLLATE utf8mb4_general_ci AND r.kd_wilayah COLLATE utf8mb4_general_ci=e.kd_wilayah COLLATE utf8mb4_general_ci WHERE e.kd_wilayah=? AND e.kd_opd=? AND e.tahun=? AND e.is_deleted=0 ORDER BY e.kd_sub_keg,e.triwulan']
    ];}
}
