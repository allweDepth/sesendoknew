<?php
require_once __DIR__ . '/ExcelPresentationService.php';
require_once __DIR__ . "/BudgetDetailAccess.php";
require_once __DIR__.'/../Core/DB.php';
require_once __DIR__.'/../Core/Auth.php';
require_once __DIR__.'/../../vendor/autoload.php';
require_once __DIR__.'/PageSetupService.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;use PhpOffice\PhpSpreadsheet\Writer\Xlsx;use PhpOffice\PhpSpreadsheet\Style\Alignment;use PhpOffice\PhpSpreadsheet\Style\Border;

class AnggaranDocumentService
{
    private DB $db; private array $user; private ?string $currentSubCode=null;
    private const TABLES = BudgetDetailAccess::TABLES;
    public function __construct(array $user){$this->db=DB::getInstance();$this->user=Auth::scopedUser() ?: $user;}
    private function assertCanWrite(): void
    {
        if (!BudgetDetailAccess::allowsRole($this->user, 'edit')) {
            throw new RuntimeException('Role ini hanya memiliki akses baca pada dokumen anggaran');
        }
    }

    public function assignedInputCodes(): ?array
    {
        if (!UserSubActivityAssignments::isScoped($this->user)) return null;
        return BudgetDetailAccess::allowsRole($this->user, 'edit')
            ? (new UserSubActivityAssignments($this->db))->activeCodes($this->user, 'dapat_input')
            : [];
    }

    public function capabilities(string $code, ?string $logical = null): array
    {
        $grants = new UserSubActivityAssignments($this->db);
        $canInput = BudgetDetailAccess::allowsRole($this->user, 'edit') && $grants->permits($this->user, $code, 'dapat_input');
        if ($logical !== null && $canInput) {
            try {
                $this->assertMonthlyWrite($logical, $code);
            } catch (RuntimeException) {
                $canInput = false;
            }
        }
        return [
            'can_input' => $canInput,
            'can_delete' => BudgetDetailAccess::allowsRole($this->user, 'delete') && $grants->permits($this->user, $code, 'dapat_hapus'),
        ];
    }

    private function assertMonthlyWrite(string $logical, string $code, bool $lock = false): void
    {
        BudgetDetailAccess::assertAssignment($this->db, $this->user, $code, 'edit');
        BudgetDetailAccess::assertUnlocked($this->db, $this->table($logical), UserSubActivityAssignments::userScope($this->user), $code, $lock);
    }
    private function table(string $logical):string{if(!isset(self::TABLES[$logical]))throw new InvalidArgumentException('Dokumen anggaran tidak valid');return self::TABLES[$logical];}
    private function scope(string $alias='a', bool $softDelete=true):array{$w=$this->user['kd_wilayah']??'';$o=$this->user['kd_opd']??'';$y=(int)($this->user['tahun']??0);if(!$w||!$y)throw new RuntimeException('Scope pengguna tidak lengkap');$sql="$alias.kd_wilayah=? AND $alias.tahun=?";if($softDelete)$sql.=" AND $alias.is_deleted=0";$p=[$w,$y];if($o&&$o!=='0'){$sql.=" AND $alias.kd_opd=?";$p[]=$o;}return[$sql,$p];}
    private function assignedScope(string $alias = 'a'): array
    {
        [$scope, $params] = $this->scope($alias);
        [$assignment, $args] = UserSubActivityAssignments::condition($this->user, $alias);
        return [$scope.$assignment, [...$params, ...$args]];
    }

    public function groups(string $logical):array
    {
        return $this->groupRows($logical, false);
    }

    public function workspaceGroups(string $logical): array
    {
        return $this->groupRows($logical, true);
    }

    public function workspacePaguLimit(string $logical): ?string
    {
        [$scope,$params] = $this->scope('p');
        $limit = $this->db->query(
            "SELECT SUM(pagu_maksimal) FROM batas_pagu_opd_neo p WHERE $scope AND dokumen=?",
            [...$params,$logical]
        )->fetchColumn();
        return $limit === null || $limit === false ? null : (string)$limit;
    }

    private function groupRows(string $logical, bool $workspace): array
    {
        $table = $this->table($logical);
        [$scope, $params] = $this->assignedScope();
        $amount = str_starts_with($logical, 'rkpd') ? 'a.pagu' : 'a.jumlah';
        $description = str_starts_with($logical, 'rkpd') ? 'a.indikator' : 'a.uraian';
        // Aggregate the scoped document before looking up nomenclature. Joining
        // thousands of detail rows to converted reference codes prevented index use.
        $rows = $this->db->query("SELECT a.kd_sub_keg, MAX($description) nama_sub_kegiatan,
            COUNT(*) jumlah_uraian, COALESCE(SUM($amount),0) total,
            COALESCE(SUM(CASE WHEN a.setujui=1 THEN $amount ELSE 0 END),0) pagu_disetujui,
            MAX(a.setujui) setujui, MAX(a.kunci) kunci
            FROM `$table` a WHERE $scope GROUP BY a.kd_sub_keg ORDER BY a.kd_sub_keg", $params)->fetchAll();
        if ($workspace && in_array($logical, ['renja','rka','renja_p','rka_p','dpa'], true)) {
            [$scope,$params] = $this->assignedScope('p');
            $change = $this->isChange($logical);
            $pagu = $change ? 'jumlah_pagu_p' : 'jumlah_pagu';
            $draft = $logical === 'dpa'
                ? " AND p.jumlah_pagu=0 AND JSON_CONTAINS_PATH(p.keterangan_json,'one','$.rka_sipd_kinerja')=1"
                : '';
            $planned = $this->db->query(
                "SELECT kd_sub_keg,MAX(uraian) nama_sub_kegiatan,SUM($pagu) pagu
                 FROM sub_keg_renja_neo p WHERE $scope AND $pagu IS NOT NULL$draft GROUP BY kd_sub_keg", $params
            )->fetchAll();
            $rows = array_column($rows, null, 'kd_sub_keg');
            foreach ($planned as $item) {
                $code = $item['kd_sub_keg'];
                if (!$change) $rows[$code] ??= ['kd_sub_keg'=>$code,'nama_sub_kegiatan'=>$item['nama_sub_kegiatan'],
                    'jumlah_uraian'=>0,'total'=>0,'setujui'=>0,'kunci'=>0];
                if (isset($rows[$code])) $rows[$code]['pagu'] = $item['pagu'];
            }
            ksort($rows, SORT_STRING);
            $rows = array_values($rows);
        }
        if (!$rows) return [];
        if ($workspace || UserSubActivityAssignments::isScoped($this->user)) {
            $scoped = UserSubActivityAssignments::isScoped($this->user);
            $inputCodes = $scoped ? array_fill_keys((new UserSubActivityAssignments($this->db))->activeCodes($this->user, 'dapat_input'), true) : [];
            foreach ($rows as &$row) {
                $row['can_input'] = BudgetDetailAccess::allowsRole($this->user, 'edit')
                    && (!$scoped || isset($inputCodes[$row['kd_sub_keg']]));
            }
            unset($row);
        }

        $codes = [];
        foreach ($rows as $row) {
            $parts = explode('.', (string)$row['kd_sub_keg']);
            while ($parts) {
                $codes[implode('.', $parts)] = true;
                array_pop($parts);
            }
        }
        $codes = array_keys($codes);
        $holders = implode(',', array_fill(0, count($codes), '?'));
        $reference = $this->db->query("SELECT kode,level,uraian FROM rekening_kegiatan
            WHERE kode IN ($holders) AND level IN ('urusan','bidang','program','kegiatan','sub_kegiatan')", $codes)->fetchAll();
        $historical = $this->db->query("SELECT kode,level,uraian FROM rekening_kegiatan_historis
            WHERE tahun=? AND kd_wilayah=? AND kode IN ($holders)
            AND level IN ('sub_kegiatan','program','kegiatan')",
            array_merge([(int)$this->user['tahun'], $this->user['kd_wilayah']], $codes))->fetchAll();
        $currentMap = $historyMap = [];
        foreach ($reference as $item) $currentMap[$item['level']][$item['kode']] = $item['uraian'];
        foreach ($historical as $item) $historyMap[$item['level']][$item['kode']] = $item['uraian'];
        foreach ($rows as &$row) {
            $code = (string)$row['kd_sub_keg'];
            $row['nama_sub_kegiatan'] = $historyMap['sub_kegiatan'][$code]
                ?? $currentMap['sub_kegiatan'][$code] ?? $row['nama_sub_kegiatan'];
            $row['program'] = $row['kegiatan'] = $row['bidang'] = $row['urusan'] = null;
            $parts = explode('.', $code);
            array_pop($parts);
            while ($parts) {
                $prefix = implode('.', $parts);
                foreach (['program','kegiatan','bidang','urusan'] as $level) {
                    $name = $historyMap[$level][$prefix] ?? $currentMap[$level][$prefix] ?? null;
                    if ($row[$level] === null && $name !== null) $row[$level] = $prefix.' '.$name;
                }
                array_pop($parts);
            }
        }
        unset($row);
        return $rows;
    }
    public function details(string $logical,string $code):array
    {
        $table=$this->table($logical);
        BudgetDetailAccess::assertAssignment($this->db, $this->user, $code, 'view');
        [$scope,$params]=$this->assignedScope();$params[]=$code;
        if(str_starts_with($logical,'rkpd'))$select='a.id,a.kd_sub_keg,a.indikator AS uraian,a.target AS volume,a.pagu AS jumlah,a.lokasi,a.kelompok_sasaran,a.kunci,a.setujui,a.keterangan'
            .($logical==='rkpd_p' ? ',a.pagu_awal AS jumlah_awal' : '');
        else {$columns=array_column($this->db->query("SHOW COLUMNS FROM `$table`")->fetchAll(),'Field');$awal=in_array('jumlah_awal',$columns,true)?'a.volume_awal,a.harga_satuan_awal,a.jumlah_awal,':'NULL volume_awal,NULL harga_satuan_awal,NULL jumlah_awal,';$changeMeta=in_array('status_perubahan',$columns,true)?'a.source_id,a.status_perubahan,':'NULL source_id,NULL status_perubahan,';$select="a.id,a.kd_sub_keg,a.kd_akun,a.kel_rek,a.jenis_kelompok,a.kelompok,a.komponen,a.spesifikasi,a.uraian,a.volume,a.koefisien_keterangan,a.sat_1,a.sat_5,a.harga_satuan,a.jumlah,$awal $changeMeta a.sumber_dana_id,a.sumber_dana_teks,a.pajak,a.kunci,a.setujui,a.keterangan";}
        $order=str_starts_with($logical,'rkpd')?'a.id':'a.kd_akun,a.id';
        $rows=$this->db->query("SELECT $select FROM `$table` a WHERE $scope AND a.kd_sub_keg=? ORDER BY $order",$params)->fetchAll();foreach($rows as &$row){$row['akun_hierarchy']=$this->accountHierarchy((string)($row['kd_akun']??''));if(!str_starts_with($logical,'rkpd')){$row['komponen_asli']=$row['komponen']??'';$row['komponen']=$this->itemDescriptionText($row);}}unset($row);return$rows;
    }

    private function isChange(string $logical):bool{return in_array($logical,['rkpd_p','renja_p','rka_p','dppa'],true);}
    private function documentLabel(string $logical):string{return match($logical){'renja'=>'RENJA','rka'=>'RKA','dpa'=>'DPA','renja_p'=>'RENJA PERUBAHAN','rka_p'=>'RKA PERUBAHAN','dppa'=>'DPPA',default=>strtoupper($logical)};}
    private function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private function money(mixed $value):string{return number_format((float)$value,2,',','.');}
    private function samePriceGroups(array $details):array
    {
        $groups=[];foreach($details as$d){$price=(float)($d['harga_satuan']??0);$unit=(string)($d['sat_1']??$d['sat_5']??'-');$key=number_format($price,4,'.','').'|'.$unit;if(!isset($groups[$key]))$groups[$key]=['harga_satuan'=>$price,'satuan'=>$unit,'uraian'=>[],'jumlah_item'=>0,'volume'=>0.0,'jumlah'=>0.0];$label=trim((string)($d['komponen_asli']??$d['komponen']??$d['uraian']??'-'));if($label!==''&&!in_array($label,$groups[$key]['uraian'],true))$groups[$key]['uraian'][]=$label;$groups[$key]['jumlah_item']++;$groups[$key]['volume']+=(float)($d['volume']??0);$groups[$key]['jumlah']+=(float)($d['jumlah']??0);}
        uasort($groups,fn($a,$b)=>[$a['harga_satuan'],$a['satuan']]<=>[$b['harga_satuan'],$b['satuan']]);return array_values($groups);
    }
    private function itemDescriptionHtml(array $detail):string
    {
        $parts=[];
        if(!empty($detail['kelompok']))$parts[]='<b>[ # ] '.$this->e($detail['kelompok']).'</b>'.(!empty($detail['sumber_dana_teks'])?'<br>Sumber Dana: '.$this->e($detail['sumber_dana_teks']):'');
        if(!empty($detail['uraian']))$parts[]='<b>[ - ] '.$this->e($detail['uraian']).'</b>';
        $parts[]='<b>'.$this->e($detail['komponen_asli']??$detail['komponen']??'-').'</b>'.(!empty($detail['spesifikasi'])?'<br>Spesifikasi: '.$this->e($detail['spesifikasi']):'');
        return implode('<br>',$parts);
    }
    private function itemDescriptionText(array $detail):string
    {
        $parts=[];if(!empty($detail['kelompok'])){$parts[]='[ # ] '.$detail['kelompok'];if(!empty($detail['sumber_dana_teks']))$parts[]='Sumber Dana: '.$detail['sumber_dana_teks'];}if(!empty($detail['uraian']))$parts[]='[ - ] '.$detail['uraian'];$parts[]=$detail['komponen_asli']??$detail['komponen']??'-';if(!empty($detail['spesifikasi']))$parts[]='Spesifikasi: '.$detail['spesifikasi'];return implode("\n",$parts);
    }
    private function accountHierarchy(string $code):array
    {
        $parts=array_values(array_filter(explode('.',$code),fn($v)=>$v!==''));$prefixes=[];$current='';foreach($parts as $part){$current=$current===''?$part:$current.'.'.$part;$prefixes[]=$current;}if(!$prefixes)return[];
        $holders=implode(',',array_fill(0,count($prefixes),'?'));$rows=$this->db->query("SELECT kode,uraian FROM akun_neo WHERE kode IN ($holders) AND is_deleted=0 ORDER BY CHAR_LENGTH(kode),kode",$prefixes)->fetchAll();$map=[];foreach($rows as $r)$map[$r['kode']]=$r['uraian'];$out=[];foreach($prefixes as $prefix)$out[]=['kode'=>$prefix,'uraian'=>$map[$prefix]??('Uraian rekening belum tersedia')];return$out;
    }
    private function hierarchyTotals(array $details,string $amountField):array
    {
        $totals=[];
        foreach($details as $detail){
            $amount=(float)($detail[$amountField]??0);
            foreach(($detail['akun_hierarchy']??$this->accountHierarchy((string)($detail['kd_akun']??''))) as $node){
                $code=(string)$node['kode'];$totals[$code]=($totals[$code]??0)+$amount;
            }
        }
        return $totals;
    }
    /** Emit shared ancestors only once within one sub-activity export. */
    private function newAccountHierarchy(string $code, array &$printed): array
    {
        $nodes=[];
        foreach($this->accountHierarchy($code) as $depth=>$node){
            $key=(string)$node['kode'];
            if(isset($printed[$key]))continue;
            $printed[$key]=true;
            $nodes[$depth]=$node;
        }
        return $nodes;
    }
    private function hierarchyHtml(string $code,bool $change,array $afterTotals,array $beforeTotals=[],array|int $widths=[],array &$printed=[]):string
    {
        if(is_int($widths))$widths=match($widths){13=>[11,19,8,5,7,3.5,6,8,5,7,3.5,6,11],9=>[11,25,7,8,10,7,8,10,14],6=>[16,37,12,10,12,13],default=>[14,36,12,8,12,6,12]};
        $html='';
        foreach($this->newAccountHierarchy($code,$printed) as $depth=>$node){
            $key=(string)$node['kode'];$after=(float)($afterTotals[$key]??0);$before=(float)($beforeTotals[$key]??0);
            $style='background-color:'.($depth<2?'#d9eaf7':'#eef5fa').';font-weight:bold';
            if(!$widths)$widths=$change?[11,19,8,5,7,3.5,6,8,5,7,3.5,6,11]:[14,36,12,8,12,6,12];
            $count=count($widths);$cells=[];
            for($i=0;$i<$count;$i++){
                $value='';$align='L';
                if($i===0)$value=$this->e($key);elseif($i===1)$value=$this->e($node['uraian']);
                elseif($change){$group=intdiv($count-3,2);if($i===1+$group){$value=$this->money($before);$align='R';}elseif($i===1+2*$group){$value=$this->money($after);$align='R';}elseif($i===$count-1){$value=$this->money($after-$before);$align='R';}}
                elseif($i===$count-1){$value=$this->money($after);$align='R';}
                $cells[]='<td width="'.$widths[$i].'%" align="'.$align.'">'.$value.'</td>';
            }
            $html.='<tr style="'.$style.'">'.implode('',$cells).'</tr>';
        }
        return$html;
    }
    private function metadataRows(array $group):string
    {
        $opd=$this->user['nama_opd']??$this->user['opd']??$this->user['kd_opd']??'-';$year=(int)($this->user['tahun']??0);
        $rows=[['Urusan Pemerintahan',$group['bidang']??'-'],['Program',$group['program']??'-'],['Kegiatan',$group['kegiatan']??'-'],['Organisasi',$opd],['Sub Kegiatan',($group['kd_sub_keg']??'').' '.($group['nama_sub_kegiatan']??'')],['Tahun Anggaran',(string)$year]];
        $html='';foreach($rows as [$label,$value])$html.='<tr><td width="23%"><b>'.$this->e($label).'</b></td><td width="2%">:</td><td width="75%">'.$this->e($value).'</td></tr>';return $html;
    }

    public function monthlyPlan(string $logical,int $anggaranId):array
    {
        if(!in_array($logical,['dpa','dppa'],true))throw new InvalidArgumentException('Rencana bulanan hanya untuk DPA/DPPA');$table=$this->table($logical);[$scope,$p]=$this->assignedScope('a');$p[]=$anggaranId;
        $item=$this->db->query("SELECT a.id,a.kd_sub_keg,a.kd_akun,a.jumlah,a.kunci,a.setujui FROM `$table` a WHERE $scope AND a.id=?",$p)->fetch();if(!$item)throw new RuntimeException('Rincian anggaran tidak ditemukan');
        $rows=$this->db->query('SELECT bulan,nilai FROM rencana_realisasi_anggaran_neo WHERE dokumen=? AND anggaran_id=? AND is_deleted=0 ORDER BY bulan',[$logical,$anggaranId])->fetchAll();$months=array_fill(1,12,0.0);foreach($rows as $r)$months[(int)$r['bulan']]=(float)$r['nilai'];return ['item'=>$item,'months'=>$months,'total'=>array_sum($months)];
    }
    public function saveMonthlyPlan(string $logical,int $anggaranId,array $months):array
    {
        $this->assertCanWrite(); BudgetScheduleService::assertOpen($this->db, $this->user, $logical);
        $plan=$this->monthlyPlan($logical,$anggaranId);$this->assertMonthlyWrite($logical,$plan['item']['kd_sub_keg']);$values=[];for($m=1;$m<=12;$m++){$v=(float)($months[$m]??$months[(string)$m]??0);if($v<0)throw new InvalidArgumentException('Nilai rencana bulanan tidak boleh negatif');$values[$m]=$v;}if(array_sum($values)>(float)$plan['item']['jumlah']+0.01)throw new InvalidArgumentException('Total rencana bulanan melebihi pagu rincian');$u=$this->user['username']??'system';$this->db->begin();try{$this->assertMonthlyWrite($logical,$plan['item']['kd_sub_keg'],true);foreach($values as $m=>$v)$this->db->query('INSERT INTO rencana_realisasi_anggaran_neo(dokumen,anggaran_id,kd_wilayah,kd_opd,tahun,kd_sub_keg,kd_akun,jenis,bulan,nilai,username_insert,is_deleted) VALUES(?,?,?,?,?,?,?,?,?,?,?,0) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),tgl_update=NOW(),username_update=VALUES(username_insert),is_deleted=0',[$logical,$anggaranId,$this->user['kd_wilayah'],$this->user['kd_opd'],$this->user['tahun'],$plan['item']['kd_sub_keg'],$plan['item']['kd_akun'],'belanja',$m,$v,$u]);$this->db->commit();}catch(Throwable $e){$this->db->rollback();throw $e;}return $this->monthlyPlan($logical,$anggaranId);
    }

    public function accountMonthlyRows(string $logical,string $subCode):array
    {
        if(!in_array($logical,['dpa','dppa'],true))throw new InvalidArgumentException('Rencana rekening hanya untuk DPA/DPPA');
        BudgetDetailAccess::assertAssignment($this->db, $this->user, $subCode, 'view');
        $table=$this->table($logical);[$scope,$params]=$this->assignedScope('a');$params[]=$subCode;
        $rows=$this->db->query("SELECT a.kd_akun,MAX(COALESCE(k.uraian,a.kd_akun)) uraian,SUM(a.jumlah) pagu,COUNT(*) jumlah_uraian FROM `$table` a LEFT JOIN akun_neo k ON k.kode=a.kd_akun AND k.is_deleted=0 WHERE $scope AND a.kd_sub_keg=? AND a.kd_akun IS NOT NULL AND a.kd_akun<>'' GROUP BY a.kd_akun ORDER BY a.kd_akun",$params)->fetchAll();
        foreach($rows as &$row){$plan=$this->db->query('SELECT bulan,nilai FROM rencana_rekening_anggaran_neo WHERE dokumen=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND kd_sub_keg=? AND kd_akun=? AND jenis=? AND is_deleted=0 ORDER BY bulan',[$logical,$this->user['kd_wilayah'],$this->user['kd_opd'],$this->user['tahun'],$subCode,$row['kd_akun'],'belanja'])->fetchAll();$months=array_fill(1,12,0.0);foreach($plan as $value)$months[(int)$value['bulan']]=(float)$value['nilai'];$row['pagu']=(float)$row['pagu'];$row['months']=$months;$row['total_rencana']=array_sum($months);$row['sisa']=$row['pagu']-$row['total_rencana'];}unset($row);return$rows;
    }

    public function saveAccountMonthly(string $logical,string $subCode,string $account,array $months,string $kind='belanja'):array
    {
        $this->assertCanWrite(); BudgetScheduleService::assertOpen($this->db, $this->user, $logical);
        if($kind!=='belanja')throw new InvalidArgumentException('Rencana pendapatan akan mengikuti rekening pendapatan pada DPA Pendapatan; rincian ini adalah rekening belanja');
        $this->assertMonthlyWrite($logical,$subCode);
        $rows=$this->accountMonthlyRows($logical,$subCode);$target=null;foreach($rows as $row)if($row['kd_akun']===$account){$target=$row;break;}if(!$target)throw new RuntimeException('Kode rekening level akhir tidak ditemukan pada sub kegiatan');
        $values=[];for($month=1;$month<=12;$month++){$value=(float)($months[$month]??$months[(string)$month]??0);if($value<0)throw new InvalidArgumentException('Nilai bulanan tidak boleh negatif');$values[$month]=$value;}if(array_sum($values)>$target['pagu']+0.01)throw new InvalidArgumentException('Total pembagian bulanan melebihi pagu rekening Rp '.number_format($target['pagu'],0,',','.'));
        $this->db->begin();try{$this->assertMonthlyWrite($logical,$subCode,true);foreach($values as $month=>$value)$this->db->query('INSERT INTO rencana_rekening_anggaran_neo(dokumen,kd_wilayah,kd_opd,tahun,kd_sub_keg,kd_akun,jenis,bulan,nilai,username_insert,is_deleted) VALUES(?,?,?,?,?,?,?,?,?,?,0) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),tgl_update=NOW(),username_update=VALUES(username_insert),is_deleted=0',[$logical,$this->user['kd_wilayah'],$this->user['kd_opd'],$this->user['tahun'],$subCode,$account,$kind,$month,$value,$this->user['username']??'system']);$this->db->commit();}catch(Throwable $e){$this->db->rollback();throw$e;}return$this->accountMonthlyRows($logical,$subCode);
    }
    public function setApproval(string $logical, string $subCode, bool $approved, string $scenario = 'KUNCI'): array
    {
        $role = $this->user['type_user'] ?? 'viewer';
        $regional = in_array($role, ['super_admin','admin_wilayah','tapd'], true);
        if (!$regional && !in_array($role, ['kepala_opd','pa_kpa'], true)) {
            throw new RuntimeException('Role tidak memiliki kewenangan persetujuan dokumen');
        }
        BudgetScheduleService::assertOpen($this->db, $this->user, $logical);
        if (!$regional && in_array($logical, ['rkpd','rkpd_p'], true)) {
            throw new RuntimeException('Validasi pagu RKPD merupakan kewenangan TAPD');
        }
        if ($regional && empty($this->user['kd_opd'])) {
            throw new RuntimeException('Pilih satu OPD terlebih dahulu sebelum memberikan persetujuan');
        }
        $subCode = trim($subCode);
        if ($subCode === '') throw new InvalidArgumentException('Sub kegiatan wajib dipilih');
        $scenario = $approved ? strtoupper($scenario) : 'BUKA';
        if ($approved && !in_array($scenario, ['KUNCI','KUNCI_SALIN','KUNCI_GANTI_TUJUAN'], true)) {
            throw new InvalidArgumentException('Skenario persetujuan tidak valid');
        }
        $copyRequested = in_array($scenario, ['KUNCI_SALIN','KUNCI_GANTI_TUJUAN'], true);
        if ($copyRequested && !$regional) {
            throw new RuntimeException('Salin otomatis ke tahap berikutnya hanya menjadi kewenangan TAPD');
        }
        $next = ['renja'=>'rka','rka'=>'dpa','dpa'=>'renja_p','renja_p'=>'rka_p','rka_p'=>'dppa'][$logical] ?? null;
        if ($copyRequested && !$next) throw new InvalidArgumentException('Dokumen ini tidak memiliki tahap penyalinan berikutnya.');

        $table = $this->table($logical);
        [$scope, $params] = $this->scope('a');
        $params[] = $subCode;
        $where = "$scope AND a.kd_sub_keg=?";
        $lock = (int)$approved;
        $actor = $this->user['username'] ?? 'system';
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) $this->db->begin();
        try {
            $rows = $this->db->query("SELECT a.id FROM `$table` a WHERE $where FOR UPDATE", $params)->fetchAll(PDO::FETCH_COLUMN);
            if (!$rows) throw new RuntimeException('Sub kegiatan tidak ditemukan dalam lingkup pengguna');

            $this->db->query(
                "UPDATE `$table` a SET setujui=?,kunci=?,tgl_update=?,username_update=? WHERE $where",
                [$lock, $lock, date('Y-m-d H:i:s'), $actor, ...$params]
            );
            $copy = null;
            if ($copyRequested) {
                require_once __DIR__ . '/AnggaranCopyService.php';
                $copy = (new AnggaranCopyService($this->user))->copy(
                    $logical, $next, (int)$this->user['tahun'], null, $subCode, $scenario === 'KUNCI_GANTI_TUJUAN'
                );
            }
            $this->db->insert('anggaran_approval_log_neo', [
                'kd_wilayah' => $this->user['kd_wilayah'], 'kd_opd' => $this->user['kd_opd'],
                'tahun' => $this->user['tahun'], 'dokumen' => $logical, 'kd_sub_keg' => $subCode,
                'aksi' => $scenario, 'dokumen_tujuan' => $next, 'jumlah_sumber' => count($rows),
                'jumlah_baru' => $copy['copied'] ?? 0, 'jumlah_diperbarui' => $copy['updated'] ?? 0,
                'jumlah_dihapus' => $copy['removed'] ?? 0, 'username' => $actor,
            ]);
            if ($ownsTransaction) $this->db->commit();
        } catch (Throwable $error) {
            if ($ownsTransaction) $this->db->rollback();
            throw $error;
        }
        return ['kd_sub_keg' => $subCode, 'setujui' => $lock, 'kunci' => $lock,
            'scenario' => $scenario, 'next' => $next, 'copy' => $copy];
    }
    public function activeTapd(?string $date=null):array
    {
        $date=$date?:date('Y-m-d');return $this->db->query('SELECT nama,nip,jabatan,urutan FROM tapd_penugasan_neo WHERE kd_wilayah=? AND tahun=? AND aktif=1 AND is_deleted=0 AND tanggal_mulai<=? AND tanggal_selesai>=? ORDER BY urutan,nama',[$this->user['kd_wilayah'],$this->user['tahun'],$date,$date])->fetchAll();
    }
    public function recapRows(string $logical):array
    {
        if(str_starts_with($logical,'rkpd'))throw new InvalidArgumentException('Rekap rincian harga berlaku untuk Renja sampai DPPA');$table=$this->table($logical);[$scope,$p]=$this->assignedScope('a');$change=$this->isChange($logical);$before=$change?'COALESCE(SUM(a.jumlah_awal),0)':'0';return $this->db->query("SELECT a.kd_sub_keg,MAX(a.uraian) uraian,COALESCE(a.kd_akun,'-') kd_akun,$before sebelum,COALESCE(SUM(a.jumlah),0) sesudah,COALESCE(SUM(CASE WHEN a.kd_akun LIKE '5.1%' THEN a.jumlah ELSE 0 END),0) operasi,COALESCE(SUM(CASE WHEN a.kd_akun LIKE '5.2%' THEN a.jumlah ELSE 0 END),0) modal FROM `$table` a WHERE $scope GROUP BY a.kd_sub_keg,a.kd_akun ORDER BY a.kd_sub_keg,a.kd_akun",$p)->fetchAll();
    }
    public function monthlySummary(string $logical,?string $subCode=null):array
    {
        $subCode=$subCode??$this->currentSubCode;[$scope,$p]=$this->assignedScope('r');$p[]=$logical;$extra='';if($subCode!==null){$extra=' AND r.kd_sub_keg=?';$p[]=$subCode;}$rows=$this->db->query("SELECT r.bulan,SUM(r.nilai) nilai FROM rencana_rekening_anggaran_neo r WHERE $scope AND r.dokumen=? AND r.jenis='belanja'$extra GROUP BY r.bulan ORDER BY r.bulan",$p)->fetchAll();$out=array_fill(1,12,0.0);foreach($rows as $r)$out[(int)$r['bulan']]=(float)$r['nilai'];return$out;
    }
    public function exportRecapExcel(string $logical):string
    {
        if(str_starts_with($logical,'rkpd'))return $this->exportRkpdExcel($logical);
        $rows=$this->recapRows($logical);$change=$this->isChange($logical);$book=new Spreadsheet();$sheet=$book->getActiveSheet();$sheet->setTitle(strtoupper($logical).'-BELANJA');$last=$change?'J':'H';
        $sheet->mergeCells("A1:{$last}1")->setCellValue('A1','REKAPITULASI DOKUMEN PELAKSANAAN '.($change?'PERGESERAN ':'').'BELANJA BERDASARKAN PROGRAM, KEGIATAN, DAN SUB KEGIATAN');$headers=$change?['KODE SUB KEGIATAN','URAIAN','KODE REKENING','SEBELUM','BELANJA OPERASI','BELANJA MODAL','SETELAH','BERTAMBAH/(BERKURANG)','%','KETERANGAN']:['KODE SUB KEGIATAN','URAIAN','KODE REKENING','BELANJA OPERASI','BELANJA MODAL','JUMLAH','SUMBER DANA','LOKASI'];$sheet->fromArray($headers,null,'A3',true);$r=4;foreach($rows as $x){if($change){$before=(float)$x['sebelum'];$after=(float)$x['sesudah'];$delta=$after-$before;$sheet->fromArray([$x['kd_sub_keg'],$x['uraian'],$x['kd_akun'],$before,$x['operasi'],$x['modal'],$after,$delta,abs($before)>.000001?($delta/$before):0,''],null,"A$r",true);}else $sheet->fromArray([$x['kd_sub_keg'],$x['uraian'],$x['kd_akun'],$x['operasi'],$x['modal'],$x['sesudah'],'',''],null,"A$r",true);$r++;}$sheet->getStyle("A1:{$last}1")->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle("A1:{$last}1")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF174A68');$sheet->getStyle("A3:{$last}3")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle("A3:{$last}3")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');$sheet->getStyle("A3:{$last}".max(3,$r-1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);$sheet->getStyle("D4:I$r")->getNumberFormat()->setFormatCode('#,##0.00');foreach(range('A',$last) as $c)$sheet->getColumnDimension($c)->setWidth(in_array($c,['B','J'])?38:18);$sheet->freezePane('A4');PageSetupService::applyExcel($sheet,PageSetupService::current($this->user),'L');if($change)$sheet->getStyle('I4:I'.max(4,$r-1))->getNumberFormat()->setFormatCode('0.00%');$sheetReference = "'".$sheet->getTitle()."'!";
        $totals = ['='.($rows ? 'SUM('.$sheetReference.($change ? 'D' : 'F').'4:'.($change ? 'D' : 'F').($r - 1).')' : '0')];
        if ($change) $totals[] = $rows ? '=SUM('.$sheetReference.'G4:G'.($r - 1).')' : '=0';
        $this->writeSkpdSummary($book, $logical, [], $totals);
        $book->setActiveSheetIndex(0);
        ExcelPresentationService::apply($book,$this->user);
    $tmp=tempnam(sys_get_temp_dir(),'rekap_').'.xlsx';(new Xlsx($book))->save($tmp);return$tmp;
    }

    public function exportPdf(string $logical):string
    {
        $groups=$this->groups($logical);$change=$this->isChange($logical);$orientation=$change?'L':'P';
        require_once __DIR__.'/../../vendor/tecnickcom/tcpdf/tcpdf.php';
        $pdf=PageSetupService::createPdf(PageSetupService::current($this->user),$orientation);$pdf->SetCreator('seSendok');$pdf->SetAuthor((string)($this->user['nama_opd']??'Pemerintah Daerah'));$pdf->SetTitle($this->documentLabel($logical));$pdf->SetMargins(8,8,8);$pdf->SetAutoPageBreak(true,12);PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[8,8,8,12]);
        if(!$groups){$pdf->AddPage();$pdf->SetFont('helvetica','B',12);$pdf->Cell(0,10,'TIDAK ADA DATA DALAM LINGKUP PENGGUNA',0,1,'C');return $pdf->Output('','S');}
        foreach($groups as $group){$this->currentSubCode=(string)$group['kd_sub_keg'];$details=$this->details($logical,(string)$group['kd_sub_keg']);$pdf->AddPage();$pdf->SetFont('helvetica','',7.2);
            $title=$change?'DOKUMEN PELAKSANAAN PERGESERAN ANGGARAN':'DOKUMEN PELAKSANAAN ANGGARAN<br>SATUAN KERJA PERANGKAT DAERAH';
            $form=$change?'FORMULIR '.$this->documentLabel($logical).'<br>RINCIAN BELANJA SKPD':'FORMULIR '.$this->documentLabel($logical).'<br>RINCIAN BELANJA SKPD';
            $html='<table border="1" cellpadding="3"><tr><td width="72%" align="center" style="font-size:12px"><b>'.$title.'</b></td><td width="28%" align="center" style="font-size:10px"><b>'.$form.'</b></td></tr></table>';
            $html.='<table border="1" cellpadding="2">'.$this->metadataRows($group).'</table>';
            $html.='<table border="1" cellpadding="2"><tr><td width="25%"><b>Indikator</b></td><td width="45%"><b>Tolak Ukur Kinerja</b></td><td width="30%"><b>Target Kinerja</b></td></tr><tr><td>Capaian Sub Kegiatan</td><td>'.$this->e($group['nama_sub_kegiatan']??'-').'</td><td>'.$this->e(count($details)).' rincian belanja</td></tr></table>';
            $afterHierarchy=$this->hierarchyTotals($details,'jumlah');$beforeHierarchy=$change?$this->hierarchyTotals($details,'jumlah_awal'):[];$printedAccounts=[];
            if($change){$html.='<table border="1" cellpadding="2"><thead><tr style="background-color:#e8e8e8;font-weight:bold"><th width="11%" rowspan="2">Kode Rekening</th><th width="25%" rowspan="2">Uraian</th><th width="25%" colspan="3" align="center">Sebelum Perubahan</th><th width="25%" colspan="3" align="center">Sesudah Perubahan</th><th width="14%" rowspan="2">Bertambah/<br>(Berkurang)</th></tr><tr style="background-color:#e8e8e8;font-weight:bold"><th width="7%">Volume</th><th width="8%">Harga</th><th width="10%">Jumlah</th><th width="7%">Volume</th><th width="8%">Harga</th><th width="10%">Jumlah</th></tr></thead><tbody>';
                $before=0;$after=0;foreach($details as $d){$html.=$this->hierarchyHtml((string)($d['kd_akun']??''),true,$afterHierarchy,$beforeHierarchy,9,$printedAccounts);$ba=(float)($d['jumlah_awal']??0);$aa=(float)($d['jumlah']??0);$before+=$ba;$after+=$aa;$html.='<tr><td></td><td>'.$this->itemDescriptionHtml($d).'</td><td align="right">'.$this->money($d['volume_awal']??0).'</td><td align="right">'.$this->money($d['harga_satuan_awal']??0).'</td><td align="right">'.$this->money($ba).'</td><td align="right">'.$this->money($d['volume']??0).'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="right">'.$this->money($aa).'</td><td align="right">'.$this->money($aa-$ba).'</td></tr>';}$html.='<tr style="font-weight:bold"><td colspan="2">Jumlah Anggaran Sub Kegiatan</td><td colspan="3" align="right">'.$this->money($before).'</td><td colspan="3" align="right">'.$this->money($after).'</td><td align="right">'.$this->money($after-$before).'</td></tr></tbody></table>';
            }else{$html.='<table border="1" cellpadding="2"><thead><tr style="background-color:#e8e8e8;font-weight:bold"><th width="16%">Kode Rekening</th><th width="37%">Uraian</th><th width="12%">Koefisien/Volume</th><th width="10%">Satuan</th><th width="12%">Harga</th><th width="13%">Jumlah</th></tr></thead><tbody>';$total=0;foreach($details as $d){$html.=$this->hierarchyHtml((string)($d['kd_akun']??''),false,$afterHierarchy,[],6,$printedAccounts);$total+=(float)($d['jumlah']??0);$html.='<tr><td></td><td>'.$this->itemDescriptionHtml($d).'</td><td align="right">'.$this->e($d['koefisien_keterangan']?:$this->money($d['volume']??0)).'</td><td>'.$this->e($d['sat_5']?:($d['sat_1']??'-')).'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="right">'.$this->money($d['jumlah']??0).'</td></tr>';}$html.='<tr style="font-weight:bold"><td colspan="5">Jumlah Anggaran Sub Kegiatan</td><td align="right">'.$this->money($total).'</td></tr></tbody></table>';}
            $signature=$this->e($this->user['nama_lengkap']??$this->user['nama']??'KEPALA SKPD');$months=$this->monthlySummary($logical);$names=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];$monthHtml='<table border="1" cellpadding="2"><tr style="font-weight:bold;background-color:#e8e8e8"><td>Bulan</td><td align="right">Rencana Penarikan Dana</td></tr>';foreach($months as $m=>$v)$monthHtml.='<tr><td>'.$names[$m-1].'</td><td align="right">Rp'.$this->money($v).'</td></tr>';$monthHtml.='<tr style="font-weight:bold"><td>Jumlah</td><td align="right">Rp'.$this->money(array_sum($months)).'</td></tr></table>';$html.='<br><table cellpadding="3"><tr><td width="50%"><b>Rencana Penarikan Dana per Bulan</b>'.$monthHtml.'</td><td width="50%" align="center">'.date('d-m-Y').'<br>Kepala SKPD<br><br><br><b><u>'.$signature.'</u></b><br>NIP. ................................</td></tr></table>';
            $tapd=$this->activeTapd();$html.='<br><b>Tim Anggaran Pemerintah Daerah</b><table border="1" cellpadding="2"><tr style="font-weight:bold;background-color:#e8e8e8"><td width="6%">No.</td><td width="34%">Nama</td><td width="24%">NIP</td><td width="24%">Jabatan</td><td width="12%">Tanda Tangan</td></tr>';foreach($tapd as $i=>$person)$html.='<tr><td>'.($i+1).'.</td><td>'.$this->e($person['nama']).'</td><td>'.$this->e($person['nip']).'</td><td>'.$this->e($person['jabatan']).'</td><td></td></tr>';if(!$tapd)$html.='<tr><td colspan="5">Belum ada penugasan TAPD yang berlaku pada tanggal cetak.</td></tr>';$html.='</table>';
            $pdf->writeHTML($html,true,false,true,false,'');
        }return $pdf->Output('','S');
    }

    public function exportOfficialPdf(string $logical):string
    {
        $groups=$this->groups($logical);$change=$this->isChange($logical);$pdf=PageSetupService::createPdf(PageSetupService::current($this->user),'L');$pdf->SetMargins(7,7,7);$pdf->SetAutoPageBreak(true,10);PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[7,7,7,10]);$pdf->SetFont('helvetica','',6.8);
        foreach($groups as $group){$code=(string)$group['kd_sub_keg'];$this->currentSubCode=$code;$details=$this->details($logical,$code);$pdf->AddPage();$label=$this->documentLabel($logical);$html='<table border="1" cellpadding="2"><tr><td width="72%" align="center" style="font-size:11px"><b>'.($change?'DOKUMEN PELAKSANAAN PERGESERAN ANGGARAN':'DOKUMEN PELAKSANAAN ANGGARAN').'<br>SATUAN KERJA PERANGKAT DAERAH</b></td><td width="28%" align="center" style="font-size:9px"><b>FORMULIR '.$this->e($label).'<br>RINCIAN BELANJA SKPD</b></td></tr></table><table border="1" cellpadding="2">'.$this->metadataRows($group).'</table>';
            if($change)$html.='<table border="1" cellpadding="2"><thead><tr style="font-weight:bold;background-color:#e7e7e7"><th width="12%" rowspan="2">Kode Rekening</th><th width="28%" rowspan="2">Uraian</th><th width="24%" colspan="3" align="center">Sebelum Perubahan</th><th width="24%" colspan="3" align="center">Sesudah Perubahan</th><th width="12%" rowspan="2">Bertambah/<br>(Berkurang)</th></tr><tr style="font-weight:bold;background-color:#e7e7e7"><th width="7%">Volume</th><th width="8%">Harga</th><th width="9%">Jumlah</th><th width="7%">Volume</th><th width="8%">Harga</th><th width="9%">Jumlah</th></tr></thead><tbody>';
            else $html.='<table border="1" cellpadding="2"><thead><tr style="font-weight:bold;background-color:#e7e7e7"><th width="14%">Kode Rekening</th><th width="38%">Uraian</th><th width="12%">Koefisien/Volume</th><th width="10%">Satuan</th><th width="13%">Harga</th><th width="13%">Jumlah</th></tr></thead><tbody>';
            $afterHierarchy=$this->hierarchyTotals($details,'jumlah');$beforeHierarchy=$change?$this->hierarchyTotals($details,'jumlah_awal'):[];$printedAccounts=[];$last='';$before=0;$after=0;foreach($details as $d){$account=(string)($d['kd_akun']??'');if($account!==$last){$html.=$this->hierarchyHtml($account,$change,$afterHierarchy,$beforeHierarchy,$change?9:6,$printedAccounts);$last=$account;}$ba=(float)($d['jumlah_awal']??0);$aa=(float)($d['jumlah']??0);$before+=$ba;$after+=$aa;$description='<b>'.$this->e($d['komponen']??$d['uraian']??'-').'</b>'.(!empty($d['spesifikasi'])?'<br>Spesifikasi: '.$this->e($d['spesifikasi']):'');if($change)$html.='<tr><td></td><td>'.$description.'</td><td align="right">'.$this->money($d['volume_awal']??0).'</td><td align="right">'.$this->money($d['harga_satuan_awal']??0).'</td><td align="right">'.$this->money($ba).'</td><td align="right">'.$this->money($d['volume']??0).'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="right">'.$this->money($aa).'</td><td align="right">'.$this->money($aa-$ba).'</td></tr>';else $html.='<tr><td></td><td>'.$description.'</td><td align="right">'.$this->money($d['volume']??0).'</td><td>'.$this->e($d['sat_1']??'-').'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="right">'.$this->money($aa).'</td></tr>';}
            $html.=$change?'<tr style="font-weight:bold"><td colspan="2">Jumlah Anggaran Sub Kegiatan</td><td colspan="3" align="right">'.$this->money($before).'</td><td colspan="3" align="right">'.$this->money($after).'</td><td align="right">'.$this->money($after-$before).'</td></tr></tbody></table>':'<tr style="font-weight:bold"><td colspan="5">Jumlah Anggaran Sub Kegiatan</td><td align="right">'.$this->money($after).'</td></tr></tbody></table>';
            $months=$this->monthlySummary($logical,$code);$names=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];$html.='<br><table cellpadding="2"><tr><td width="50%"><b>Rencana Penarikan Dana per Bulan</b><table border="1" cellpadding="1">';foreach($months as $m=>$v)$html.='<tr><td>'.$names[$m-1].'</td><td align="right">Rp'.$this->money($v).'</td></tr>';$html.='<tr style="font-weight:bold"><td>Jumlah</td><td align="right">Rp'.$this->money(array_sum($months)).'</td></tr></table></td><td width="50%" align="center">'.date('d-m-Y').'<br>Kepala SKPD<br><br><br><b><u>'.$this->e($this->user['nama_lengkap']??$this->user['nama']??'KEPALA SKPD').'</u></b><br>NIP. ................................</td></tr></table>';
            $tapd=$this->activeTapd();$html.='<br><b>Tim Anggaran Pemerintah Daerah</b><table border="1" cellpadding="2"><tr style="font-weight:bold;background-color:#e7e7e7"><td width="6%">No.</td><td width="34%">Nama</td><td width="25%">NIP</td><td width="23%">Jabatan</td><td width="12%">Tanda Tangan</td></tr>';foreach($tapd as $i=>$p)$html.='<tr><td>'.($i+1).'.</td><td>'.$this->e($p['nama']).'</td><td>'.$this->e($p['nip']).'</td><td>'.$this->e($p['jabatan']).'</td><td></td></tr>';$html.='</table>';$pdf->writeHTML($html,true,false,true,false,'');}
        return$pdf->Output('','S');
    }
    public function exportRecapPdf(string $logical):string
    {
        $rows=$this->recapRows($logical);$setup=PageSetupService::current($this->user);$pdf=PageSetupService::createPdf($setup,'L');$pdf->SetMargins(7,7,7);PageSetupService::applyPdf($pdf,$setup,[7,7,7,10]);$pdf->AddPage();$pdf->SetFont('helvetica','',7);$change=$this->isChange($logical);
        $widths=$change?[13,25,12,12,12,12,12,12]:[13,27,15,15,15,15];$labels=$change?['Kode Sub Kegiatan','Uraian','Kode Rekening','Sebelum','Belanja Operasi','Belanja Modal','Jumlah','Bertambah/(Berkurang)']:['Kode Sub Kegiatan','Uraian','Kode Rekening','Belanja Operasi','Belanja Modal','Jumlah'];
        $html='<h2 align="center">DOKUMEN PELAKSANAAN '.($change?'PERGESERAN ':'').'ANGGARAN<br>REKAPITULASI BELANJA BERDASARKAN PROGRAM, KEGIATAN, DAN SUB KEGIATAN</h2><table border="1" cellpadding="2"><tr style="font-weight:bold;background-color:#e8e8e8">';foreach($labels as $i=>$label)$html.='<td width="'.$widths[$i].'%">'.$label.'</td>';$html.='</tr>';$total=0;
        foreach($rows as $r){$delta=(float)$r['sesudah']-(float)$r['sebelum'];$total+=(float)$r['sesudah'];$values=$change?[$r['kd_sub_keg'],$r['uraian'],$r['kd_akun'],$this->money($r['sebelum']),$this->money($r['operasi']),$this->money($r['modal']),$this->money($r['sesudah']),$this->money($delta)]:[$r['kd_sub_keg'],$r['uraian'],$r['kd_akun'],$this->money($r['operasi']),$this->money($r['modal']),$this->money($r['sesudah'])];$html.='<tr>';foreach($values as $i=>$value)$html.='<td width="'.$widths[$i].'%"'.($i>2?' align="right"':'').'>'.$this->e($value).'</td>';$html.='</tr>';}
        $html.='<tr style="font-weight:bold"><td colspan="'.(count($widths)-1).'">JUMLAH BELANJA</td><td width="'.$widths[array_key_last($widths)].'%" align="right">'.$this->money($total).'</td></tr></table>';$pdf->writeHTML($html,true,false,true,false,'');return$pdf->Output('','S');
    }

    public function exportRegulatoryPdf(string $logical, ?string $sub = null):string
    {
        $groups=$this->groups($logical);
        if ($sub !== null) {
            $groups = array_values(array_filter($groups, fn($group) => $group['kd_sub_keg'] === $sub));
            if (!$groups) throw new InvalidArgumentException('Subkegiatan tidak ditemukan dalam lingkup aktif.');
        }
        $change=$this->isChange($logical);require_once __DIR__.'/../../vendor/tecnickcom/tcpdf/tcpdf.php';
        $pdf=PageSetupService::createPdf(PageSetupService::current($this->user),$change?'L':'P');$pdf->SetMargins(7,7,7);$pdf->SetAutoPageBreak(true,10);PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[7,7,7,10]);$pdf->SetFont('helvetica','',6.4);
        if(!$groups){$pdf->AddPage();$pdf->Cell(0,8,'TIDAK ADA DATA DALAM LINGKUP PENGGUNA',0,1,'C');return$pdf->Output('','S');}
        foreach($groups as $group){$details=$this->details($logical,(string)$group['kd_sub_keg']);$pdf->AddPage();$label=$this->documentLabel($logical);$heading=$change?'DOKUMEN PELAKSANAAN PERGESERAN ANGGARAN':'DOKUMEN PELAKSANAAN ANGGARAN';
            $html='<table border="1" cellpadding="2"><tr><td width="72%" align="center" style="font-size:10px"><b>'.$heading.'<br>SATUAN KERJA PERANGKAT DAERAH</b></td><td width="28%" align="center" style="font-size:8px"><b>FORMULIR<br>'.$this->e($label).' RINCIAN BELANJA SKPD</b></td></tr></table><table border="1" cellpadding="2">'.$this->metadataRows($group).'</table>';
            if($change)$html.='<table border="1" cellpadding="2"><thead><tr style="font-weight:bold;background-color:#e8e8e8"><th width="11%" rowspan="2">Kode Rekening</th><th width="19%" rowspan="2">Uraian</th><th width="29.5%" colspan="5" align="center">Sebelum</th><th width="29.5%" colspan="5" align="center">Setelah</th><th width="11%" rowspan="2">Bertambah/<br>Berkurang (Rp)</th></tr><tr style="font-weight:bold;background-color:#e8e8e8"><th width="8%">Koefisien / Volume</th><th width="5%">Satuan</th><th width="7%">Harga</th><th width="3.5%">PPN</th><th width="6%">Jumlah</th><th width="8%">Koefisien / Volume</th><th width="5%">Satuan</th><th width="7%">Harga</th><th width="3.5%">PPN</th><th width="6%">Jumlah</th></tr></thead><tbody>';
            else$html.='<table border="1" cellpadding="2"><thead><tr style="font-weight:bold;background-color:#e8e8e8"><th width="14%">Kode Rekening</th><th width="36%">Uraian</th><th width="12%">Koefisien / Volume</th><th width="8%">Satuan</th><th width="12%">Harga</th><th width="6%">PPN</th><th width="12%">Jumlah</th></tr></thead><tbody>';
            $afterHierarchy=$this->hierarchyTotals($details,'jumlah');$beforeHierarchy=$change?$this->hierarchyTotals($details,'jumlah_awal'):[];$printedAccounts=[];$last='';$before=$after=0;foreach($details as $d){$account=(string)($d['kd_akun']??'');if($account!==$last){$html.=$this->hierarchyHtml($account,$change,$afterHierarchy,$beforeHierarchy,$change?13:7,$printedAccounts);$last=$account;}$ba=(float)($d['jumlah_awal']??0);$aa=(float)($d['jumlah']??0);$before+=$ba;$after+=$aa;$description='<b>'.$this->e($d['komponen']??$d['uraian']??'-').'</b>'.(!empty($d['spesifikasi'])?'<br>Spesifikasi: '.$this->e($d['spesifikasi']):'');$unit=$this->e($d['sat_1']??'-');if($change)$html.='<tr><td></td><td>'.$description.'</td><td align="right">'.$this->money($d['volume_awal']??0).'</td><td>'.$unit.'</td><td align="right">'.$this->money($d['harga_satuan_awal']??0).'</td><td align="center">0%</td><td align="right">'.$this->money($ba).'</td><td align="right">'.$this->money($d['volume']??0).'</td><td>'.$unit.'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="center">0%</td><td align="right">'.$this->money($aa).'</td><td align="right">'.$this->money($aa-$ba).'</td></tr>';else$html.='<tr><td></td><td>'.$description.'</td><td align="right">'.$this->money($d['volume']??0).'</td><td>'.$unit.'</td><td align="right">'.$this->money($d['harga_satuan']??0).'</td><td align="center">0%</td><td align="right">'.$this->money($aa).'</td></tr>';}
            $html.=$change?'<tr style="font-weight:bold"><td colspan="2">Jumlah Anggaran Sub Kegiatan</td><td colspan="5" align="right">'.$this->money($before).'</td><td colspan="5" align="right">'.$this->money($after).'</td><td align="right">'.$this->money($after-$before).'</td></tr></tbody></table>':'<tr style="font-weight:bold"><td colspan="6">Jumlah Anggaran Sub Kegiatan</td><td align="right">'.$this->money($after).'</td></tr></tbody></table>';
            $pdf->writeHTML($html,true,false,true,false,'');
        }return$pdf->Output('','S');
    }
    private function exportRkpdExcel(string $logical):string
    {
        $change = $this->isChange($logical);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle($change ? 'RKPD Perubahan' : 'RKPD');
        $last = $change ? 'J' : 'H';
        $sheet->mergeCells("A1:{$last}1")->setCellValue('A1', strtoupper($sheet->getTitle()).' — TARGET DAN PAGU SUB KEGIATAN');
        $headers = ['KODE SUB KEGIATAN','SUB KEGIATAN','INDIKATOR','TARGET',$change ? 'PAGU SESUDAH' : 'PAGU ANGGARAN','LOKASI','KELOMPOK SASARAN','KETERANGAN'];
        if ($change) array_push($headers, 'PAGU SEBELUM', 'SELISIH PAGU');
        $sheet->fromArray($headers, null, 'A3', true);
        $row = 4;
        foreach ($this->groups($logical) as $group) {
            foreach ($this->details($logical, $group['kd_sub_keg']) as $item) {
                $values = [$group['kd_sub_keg'],$group['nama_sub_kegiatan'],$item['uraian'],(float)$item['volume'],(float)$item['jumlah'],$item['lokasi'],$item['kelompok_sasaran'],$item['keterangan']];
                if ($change) array_push($values, (float)$item['jumlah_awal'], "=E$row-I$row");
                $sheet->fromArray($values, null, "A$row", true);
                $row++;
            }
        }
        $sheet->setCellValue("A$row", 'TOTAL PAGU');
        $sheet->setCellValue("E$row", $row > 4 ? '=SUM(E4:E'.($row - 1).')' : '=0');
        if ($change) {
            $sheet->setCellValue("I$row", $row > 4 ? '=SUM(I4:I'.($row - 1).')' : '=0');
            $sheet->setCellValue("J$row", "=E$row-I$row");
        }
        $sheet->getStyle("A$row:$last$row")->getFont()->setBold(true);
        $reference = "'".$sheet->getTitle()."'!";
        $totals = $change ? ["={$reference}I$row","={$reference}E$row"] : ["={$reference}E$row"];
        $this->writeSkpdSummary($book, $logical, [], $totals);
        $book->setActiveSheetIndex(0);
        ExcelPresentationService::apply($book,$this->user);$file=tempnam(sys_get_temp_dir(),'rkpd_').'.xlsx';(new Xlsx($book))->save($file);return$file;
    }
    private function excelSumRows(string $column, array $rows): string
    {
        if (!$rows) return '=0';
        $ranges = [];
        $first = $last = array_shift($rows);
        foreach ($rows as $row) {
            if ($row === $last + 1) {
                $last = $row;
                continue;
            }
            $ranges[] = $column.$first.($last === $first ? '' : ':'.$column.$last);
            $first = $last = $row;
        }
        $ranges[] = $column.$first.($last === $first ? '' : ':'.$column.$last);
        return $this->excelSumReferences($ranges);
    }

    private function excelSumReferences(array $references): string
    {
        if (!$references) return '=0';
        return '='.implode('+', array_map(fn($chunk) => 'SUM('.implode(',', $chunk).')', array_chunk($references, 255)));
    }



    private function rkaRevenueRows(): array
    {
        if (UserSubActivityAssignments::isScoped($this->user)) return [];
        // Databases set up before the RKA Pendapatan import can still export RKA.
        if (!$this->db->query("SHOW TABLES LIKE 'rka\_pendapatan\_neo'")->fetchColumn()) return [];
        [$scope, $params] = $this->scope('p', false);
        return $this->db->query(
            "SELECT kd_opd,kd_akun,uraian,spesifikasi,volume,satuan,tarif,jumlah
             FROM rka_pendapatan_neo p WHERE $scope ORDER BY kd_akun,kd_opd,id", $params
        )->fetchAll();
    }

    private function writeRkaRevenueSheet(Spreadsheet $book, array $revenue, string $organization, bool $isRka): array
    {
        $sheet = $book->createSheet(1)->setTitle('Pendapatan');
        $sheet->mergeCells('A1:F1')->setCellValue('A1', 'RINCIAN ANGGARAN PENDAPATAN SKPD');
        $sheet->mergeCells('A2:F2')->setCellValue('A2', $organization);
        $sheet->mergeCells('A3:F3')->setCellValue('A3', 'Tahun Anggaran '.($this->user['tahun'] ?? ''));
        if (!$isRka) {
            $sheet->mergeCells('A4:F4')->setCellValue('A4', 'Sumber pendapatan: RKA awal pada tahun dan lingkup yang sama.');
        }
        $sheet->fromArray(['KODE REKENING','URAIAN','VOLUME','SATUAN','TARIF','JUMLAH'], null, 'A5', true);
        $row = 6;
        $printed = $accounts = $children = $rootRows = [];
        foreach ($revenue as $item) {
            $account = $item['kd_akun'];
            foreach ($this->newAccountHierarchy($account, $printed) as $depth => $node) {
                $code = $node['kode'];
                $accounts[$code] = ['row' => $row, 'label' => $node['uraian']];
                if ($depth === 0) {
                    $rootRows[] = $row;
                } else {
                    $parent = substr($code, 0, strrpos($code, '.'));
                    $children[$accounts[$parent]['row']][] = $row;
                }
                $sheet->fromArray([$code, $node['uraian']], null, "A$row", true);
                $sheet->mergeCells("B$row:E$row");
                $sheet->getStyle("A$row:F$row")->getFont()->setBold(true);
                $sheet->getStyle("A$row:F$row")->getFill()->setFillType('solid')
                    ->getStartColor()->setARGB($depth < 2 ? 'FFD9EAF7' : 'FFEEF5FA');
                $row++;
            }
            $children[$accounts[$account]['row']][] = $row;
            $label = $item['uraian'];
            if ($item['spesifikasi'] && $item['spesifikasi'] !== $label) $label .= "\n".$item['spesifikasi'];
            if (empty($this->user['kd_opd']) || $this->user['kd_opd'] === '0') $label .= "\nOPD ".$item['kd_opd'];
            $sheet->setCellValueExplicit("B$row", $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $volume = (float)$item['volume'];
            $tariff = (float)$item['tarif'];
            $amount = (float)$item['jumlah'];
            $formula = abs(round($volume * $tariff, 4) - $amount) < 0.00005 ? "=ROUND(C$row*E$row,4)" : $amount;
            $sheet->fromArray([$volume, $item['satuan'], $tariff, $formula], null, "C$row", true);
            $row++;
        }
        foreach ($children as $accountRow => $directRows) {
            $sheet->setCellValue("F$accountRow", $this->excelSumRows('F', $directRows));
        }
        $sheet->setCellValue("B$row", 'JUMLAH PENDAPATAN');
        $sheet->setCellValue("F$row", $this->excelSumRows('F', $rootRows));
        $sheet->getStyle("A$row:F$row")->getFont()->setBold(true);
        $sheet->getStyle("E6:F$row")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('A6');
        return [$accounts, $row];
    }

    private function writeSkpdSummary(Spreadsheet $book, string $logical, array $expense, array $expenseTotals): void
    {
        $change = $this->isChange($logical);
        $isRka = $logical === 'rka';
        $isRkpd = str_starts_with($logical, 'rkpd');
        $organization = 'Organisasi '.(!empty($this->user['kd_opd']) && $this->user['kd_opd'] !== '0'
            ? ($this->user['nama_opd'] ?? $this->user['nama_org'] ?? $this->user['kd_opd'])
            : 'seluruh OPD dalam wilayah '.$this->user['kd_wilayah']);
        $sheet = $book->createSheet(0)->setTitle('Rekapitulasi SKPD');
        $revenue = $this->rkaRevenueRows();
        [$revenueAccounts, $revenueTotal] = $revenue
            ? $this->writeRkaRevenueSheet($book, $revenue, $organization, $isRka)
            : [[], null];

        $last = $change ? 'E' : 'C';
        $sheet->mergeCells("A1:{$last}1")->setCellValue('A1', 'RINGKASAN ANGGARAN PENDAPATAN DAN BELANJA SKPD');
        $sheet->mergeCells("A2:{$last}2")->setCellValue('A2', $organization);
        $sheet->mergeCells("A3:{$last}3")->setCellValue('A3', 'Tahun Anggaran '.($this->user['tahun'] ?? ''));
        if ($revenue && !$isRka) {
            $note = $change ? 'Sumber: RKA awal. Data perubahan pendapatan belum tersedia.' : 'Sumber pendapatan: RKA awal.';
            $sheet->mergeCells("A4:{$last}4")->setCellValue('A4', $note);
        }
        $sheet->fromArray($change
            ? ['KODE REKENING','URAIAN','SEBELUM (RP)','SESUDAH (RP)','SELISIH (RP)']
            : ['KODE REKENING','URAIAN','JUMLAH (RP)'], null, 'A5', true);

        $row = 6;
        foreach ($revenueAccounts as $code => $node) {
            if (substr_count((string)$code, '.') > 2) continue;
            $sheet->fromArray([(string)$code, $node['label'], "='Pendapatan'!F".$node['row']], null, "A$row", true);
            $row++;
        }
        if (!$revenueTotal) {
            $sheet->setCellValue("B$row", 'Data pendapatan belum tersedia');
            $row++;
        }
        $incomeRow = $row++;
        $sheet->setCellValue("B$incomeRow", 'JUMLAH PENDAPATAN');
        if ($revenueTotal) $sheet->setCellValue("C$incomeRow", "='Pendapatan'!F$revenueTotal");

        $row++;
        $sheet->fromArray(['5', $isRkpd ? 'PAGU SUBKEGIATAN' : 'BELANJA DAERAH', $expenseTotals[0]], null, "A$row", true);
        if ($change) {
            $sheet->setCellValue("D$row", $expenseTotals[1]);
            $sheet->setCellValue("E$row", "=D$row-C$row");
        }
        $root = $row++;
        ksort($expense, SORT_STRING);
        foreach ($expense as $code => $node) {
            $sheet->fromArray([$code, $node['label'], $this->excelSumReferences($node['references'])], null, "A$row", true);
            if ($change) {
                $sheet->setCellValue("D$row", $this->excelSumReferences($node['after_references']));
                $sheet->setCellValue("E$row", "=D$row-C$row");
            }
            $row++;
        }
        $expenseRow = $row++;
        $sheet->fromArray([null, $isRkpd ? 'JUMLAH PAGU SUBKEGIATAN' : 'JUMLAH BELANJA DENGAN RINCIAN', "=C$root"], null, "A$expenseRow", true);
        if ($change) {
            $sheet->setCellValue("D$expenseRow", "=D$root");
            $sheet->setCellValue("E$expenseRow", "=E$root");
        }

        [$scope, $params] = $this->assignedScope('p');
        $pending = !$isRka ? [] : $this->db->query(
            "SELECT p.kd_sub_keg,p.uraian,p.jumlah_pagu FROM sub_keg_renja_neo p
             WHERE $scope AND p.jumlah_rincian IS NULL AND p.jumlah_pagu>0
             AND NOT EXISTS (
                 SELECT 1 FROM rka_neo r WHERE r.kd_wilayah=p.kd_wilayah AND r.kd_opd=p.kd_opd
                   AND r.tahun=p.tahun AND r.kd_sub_keg=p.kd_sub_keg AND r.is_deleted=0
             ) ORDER BY p.kd_sub_keg", $params
        )->fetchAll();
        $budgetRow = $expenseRow;
        if ($pending) {
            $row++;
            $sheet->setCellValue("B$row", 'PAGU SUBKEGIATAN TANPA RINCIAN RKA');
            $sheet->getStyle("A$row:C$row")->getFont()->setBold(true);
            $firstPending = ++$row;
            foreach ($pending as $item) {
                $sheet->fromArray([$item['kd_sub_keg'], $item['uraian'], (float)$item['jumlah_pagu']], null, "A$row", true);
                $row++;
            }
            $lastPending = $row - 1;
            $budgetRow = $row++;
            $sheet->fromArray([null, 'JUMLAH BELANJA TERMASUK PAGU TANPA RINCIAN', "=SUM(C$expenseRow,C$firstPending:C$lastPending)"], null, "A$budgetRow", true);
        }
        if ($isRka) {
            $sheet->setCellValue("B$row", 'SURPLUS / (DEFISIT)');
            if ($revenueTotal) $sheet->setCellValue("C$row", "=C$incomeRow-C$budgetRow");
        }

        foreach (array_unique([$incomeRow, $root, $expenseRow, $budgetRow, $row]) as $totalRow) {
            $sheet->getStyle("A$totalRow:$last$totalRow")->getFont()->setBold(true);
            $sheet->getStyle("A$totalRow:$last$totalRow")->getFill()->setFillType('solid')->getStartColor()->setARGB('FFD9EAF7');
        }
        $sheet->getStyle("C6:$last$row")->getNumberFormat()->setFormatCode('#,##0.00;(#,##0.00)');
        $sheet->freezePane('A6');
    }

    public function exportExcel(string $logical): string
    {
        if (str_starts_with($logical, 'rkpd')) return $this->exportRkpdExcel($logical);

        $groups = $this->groups($logical);
        $change = $this->isChange($logical);
        $expenseSummary = [];
        $book = new Spreadsheet();
        $recap = $book->getActiveSheet();
        $recap->setTitle($groups ? 'Rekapitulasi' : 'Kosong');
        $recapLast = $change ? 'E' : 'C';
        $recapRow = 4;
        $recapParents = [];
        $recapChildren = [];
        $recapLevels = [1 => 'urusan', 2 => 'bidang', 3 => 'program', 5 => 'kegiatan'];
        if ($groups) {
            $recap->mergeCells("A1:{$recapLast}1")->setCellValue('A1', 'REKAPITULASI BELANJA '.$this->documentLabel($logical));
            $recap->setCellValue('A2', 'Tahun Anggaran '.($this->user['tahun'] ?? ''));
            $recap->fromArray($change
                ? ['KODE','URAIAN','JUMLAH SEBELUM','JUMLAH SESUDAH','BERTAMBAH/(BERKURANG)']
                : ['KODE','URAIAN','JUMLAH'], null, 'A3', true);
        } else {
            $recap->setCellValue('A1', 'Tidak ada data dalam lingkup pengguna.');
        }

        $used = ['rekapitulasi' => true, 'rekapitulasi skpd' => true, 'pendapatan' => true];
        foreach ($groups as $index => $group) {
            $code = (string)$group['kd_sub_keg'];
            $base = str_replace(['\\','/','?','*','[',']',':'], '-', mb_substr($code, 0, 25)) ?: 'SubKegiatan-'.($index + 1);
            $name = $base;
            for ($suffix = 2; isset($used[mb_strtolower($name)]); $suffix++) {
                $tail = '-'.$suffix;
                $name = mb_substr($base, 0, 31 - strlen($tail)).$tail;
            }
            $used[mb_strtolower($name)] = true;
            $sheet = $book->createSheet()->setTitle($name);
            $details = $this->details($logical, $code);
            $last = $change ? 'M' : 'G';
            $sheet->mergeCells("A1:{$last}1")->setCellValue('A1',($change?'DOKUMEN PELAKSANAAN PERGESERAN ANGGARAN':'DOKUMEN PELAKSANAAN ANGGARAN').' — SATUAN KERJA PERANGKAT DAERAH');$sheet->mergeCells("A2:{$last}2")->setCellValue('A2','FORMULIR '.$this->documentLabel($logical).' RINCIAN BELANJA SKPD');$meta=[['Urusan Pemerintahan',$group['bidang']??'-'],['Program',$group['program']??'-'],['Kegiatan',$group['kegiatan']??'-'],['Organisasi',$this->user['nama_opd']??$this->user['nama_org']??$this->user['kd_opd']??'-'],['Sub Kegiatan',$code.' '.($group['nama_sub_kegiatan']??'')],['Tahun Anggaran',(int)($this->user['tahun']??0)]];$row=3;foreach($meta as[$label,$value]){$sheet->setCellValue("A$row",$label)->setCellValue("B$row",':')->mergeCells("C$row:{$last}$row")->setCellValue("C$row",$value);$row++;}$head=$row+1;
            if ($change) {
                $sheet->mergeCells("A$head:A".($head+1))->mergeCells("B$head:B".($head+1))
                    ->mergeCells("C$head:G$head")->mergeCells("H$head:L$head")->mergeCells("M$head:M".($head+1));
                $sheet->fromArray(['KODE REKENING','URAIAN','SEBELUM PERUBAHAN','','','','','SESUDAH PERUBAHAN','','','','','BERTAMBAH/(BERKURANG)'], null, "A$head", true);
                $sheet->fromArray(['','','KOEFISIEN/VOLUME','SATUAN','HARGA','PPN','JUMLAH','KOEFISIEN/VOLUME','SATUAN','HARGA','PPN','JUMLAH',''], null, 'A'.($head+1), true);
            } else {
                $sheet->fromArray(['KODE REKENING','URAIAN','KOEFISIEN/VOLUME','SATUAN','HARGA','PPN','JUMLAH'], null, "A$head", true);
            }

            $row = $head + ($change ? 2 : 1);
            $printedAccounts = [];
            $accountRows = [];
            $summaryRows = [];
            $children = [];
            $rootRows = [];
            foreach ($details as $detail) {
                $account = (string)($detail['kd_akun'] ?? '');
                foreach ($this->newAccountHierarchy($account, $printedAccounts) as $depth => $node) {
                    $nodeCode = $node['kode'];
                    $accountRows[$nodeCode] = $row;
                    if ($depth > 0 && $depth <= 2 && str_starts_with($nodeCode, '5.')) {
                        $summaryRows[$nodeCode] = $row;
                        $expenseSummary[$nodeCode]['label'] = $node['uraian'];
                    }
                    if ($depth === 0) {
                        $rootRows[] = $row;
                    } else {
                        $parent = substr($nodeCode, 0, strrpos($nodeCode, '.'));
                        $children[$accountRows[$parent]][] = $row;
                    }
                    $sheet->setCellValue("A$row", $nodeCode)->setCellValue("B$row", $node['uraian']);
                    $sheet->mergeCells("B$row:F$row");
                    if ($change) $sheet->mergeCells("H$row:K$row");
                    $sheet->getStyle("A$row:$last$row")->getFont()->setBold(true);
                    $sheet->getStyle("A$row:$last$row")->getFill()->setFillType('solid')
                        ->getStartColor()->setARGB($depth < 2 ? 'FFD9EAF7' : 'FFEEF5FA');
                    $row++;
                }

                $hierarchy = $detail['akun_hierarchy'];
                $leaf = $hierarchy ? $hierarchy[array_key_last($hierarchy)]['kode'] : null;
                if ($leaf === null) {
                    $rootRows[] = $row;
                } else {
                    $children[$accountRows[$leaf]][] = $row;
                }
                $desc = trim(($detail['komponen'] ?? $detail['uraian'] ?? '').(!empty($detail['spesifikasi']) ? ' — Spesifikasi: '.$detail['spesifikasi'] : ''));
                $unit = $detail['sat_1'] ?? '-';
                $after = [(float)($detail['volume'] ?? 0), $unit, (float)($detail['harga_satuan'] ?? 0), 0, (float)($detail['jumlah'] ?? 0)];
                $amounts = $change
                    ? [(float)($detail['volume_awal'] ?? 0), $unit, (float)($detail['harga_satuan_awal'] ?? 0), 0, (float)($detail['jumlah_awal'] ?? 0), ...$after, "=L$row-G$row"]
                    : $after;
                $sheet->fromArray(['', $desc, ...$amounts], null, "A$row", true);
                $row++;
            }

            $sheet->setCellValue("A$row", 'JUMLAH ANGGARAN SUB KEGIATAN');
            $children[$row] = $rootRows;
            foreach ($children as $subtotalRow => $directRows) {
                $sheet->setCellValue("G$subtotalRow", $this->excelSumRows('G', $directRows));
                if ($change) {
                    $sheet->setCellValue("L$subtotalRow", $this->excelSumRows('L', $directRows));
                    $sheet->setCellValue("M$subtotalRow", "=L$subtotalRow-G$subtotalRow");
                }
            }

            $belanjaRow = $accountRows['5'] ?? $row;
            $sheetReference = "'".str_replace("'", "''", $sheet->getTitle())."'!";
            foreach ($summaryRows as $account => $accountRow) {
                $expenseSummary[$account]['references'][] = $sheetReference.'G'.$accountRow;
                if ($change) $expenseSummary[$account]['after_references'][] = $sheetReference.'L'.$accountRow;
            }
            $parentRow = 0;
            $parts = explode('.', $code);
            $depth = 0;
            foreach ($recapLevels as $length => $level) {
                if ($length >= count($parts)) break;
                $prefix = implode('.', array_slice($parts, 0, $length));
                if (!isset($recapParents[$prefix])) {
                    $recapParents[$prefix] = $recapRow;
                    $recapChildren[$parentRow][] = $recapRow;
                    $label = preg_replace('/^(?:'.preg_quote($prefix, '/').'\s+(?:-\s*)?)+/u', '', $group[$level] ?? '');
                    $recap->fromArray([$prefix, $label ?: ucfirst($level === 'bidang' ? 'bidang urusan' : $level)], null, "A$recapRow", true);
                    $recap->getStyle("A$recapRow")->getAlignment()->setIndent($depth);
                    $recap->getStyle("A$recapRow:$recapLast$recapRow")->getFont()->setBold(true);
                    $recap->getStyle("A$recapRow:$recapLast$recapRow")->getFill()->setFillType('solid')
                        ->getStartColor()->setARGB($depth < 2 ? 'FFD9EAF7' : 'FFEEF5FA');
                    $recapRow++;
                }
                $parentRow = $recapParents[$prefix];
                $depth++;
            }
            $recapChildren[$parentRow][] = $recapRow;
            $recap->fromArray([$code, $group['nama_sub_kegiatan'] ?? '', "={$sheetReference}G$belanjaRow"], null, "A$recapRow", true);
            $recap->getStyle("A$recapRow")->getAlignment()->setIndent($depth);
            if ($change) {
                $recap->setCellValue("D$recapRow", "={$sheetReference}L$belanjaRow");
                $recap->setCellValue("E$recapRow", "=D$recapRow-C$recapRow");
            }
            $recapRow++;

            $header="A$head:$last".($change?$head+1:$head);$range="A$head:$last$row";$sheet->getStyle("A1:{$last}1")->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle("A1:{$last}1")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF174A68');$sheet->getStyle("A2:{$last}2")->getFont()->setBold(true);$sheet->getStyle($header)->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle($header)->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');$sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF708090');$sheet->getStyle("A1:$last$row")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);$sheet->getStyle("A$row:$last$row")->getFont()->setBold(true);$sheet->getStyle($change?"C".($head+2).":M$row":"C".($head+1).":G$row")->getNumberFormat()->setFormatCode('#,##0.00');$sheet->getStyle($change?"F".($head+2).":F$row":"F".($head+1).":F$row")->getNumberFormat()->setFormatCode('0%');$sheet->freezePane('A'.($head+($change?2:1)));foreach(range('A',$last)as$col)$sheet->getColumnDimension($col)->setWidth($col==='B'?44:(in_array($col,['A','M'],true)?19:14));PageSetupService::applyExcel($sheet,PageSetupService::current($this->user),$change?'L':'P');$sheet->getPageMargins()->setTop(.3)->setBottom(.3)->setLeft(.25)->setRight(.25);
        }
        if ($groups) {
            $recap->setCellValue("B$recapRow", 'TOTAL BELANJA');
            $recapChildren[$recapRow] = $recapChildren[0];
            unset($recapChildren[0]);
            foreach ($recapChildren as $subtotalRow => $directRows) {
                $recap->setCellValue("C$subtotalRow", $this->excelSumRows('C', $directRows));
                if ($change) {
                    $recap->setCellValue("D$subtotalRow", $this->excelSumRows('D', $directRows));
                    $recap->setCellValue("E$subtotalRow", "=D$subtotalRow-C$subtotalRow");
                }
            }
            $recap->getStyle("C4:$recapLast$recapRow")->getNumberFormat()->setFormatCode('#,##0.00');
            $recap->getStyle("A$recapRow:$recapLast$recapRow")->getFont()->setBold(true);
            $recap->freezePane('A4');
        }

        $expenseTotals = [$groups ? "='Rekapitulasi'!C$recapRow" : '=0'];
        if ($change) $expenseTotals[] = $groups ? "='Rekapitulasi'!D$recapRow" : '=0';
        $this->writeSkpdSummary($book, $logical, $expenseSummary, $expenseTotals);
        $book->setActiveSheetIndex(0);
        ExcelPresentationService::apply($book, $this->user);
        if ($groups) $recap->getColumnDimension('A')->setWidth(34);
        $file = tempnam(sys_get_temp_dir(), 'anggaran_');
        (new Xlsx($book))->save($file);
        return $file;
    }
    public function exportSamePriceExcel(string $logical):string
    {
        if(str_starts_with($logical,'rkpd'))throw new InvalidArgumentException('Rekap harga satuan berlaku untuk Renja sampai DPPA');$groups=$this->groups($logical);$book=new Spreadsheet();$book->removeSheetByIndex(0);$used=[];
        foreach($groups as$i=>$group){$code=(string)$group['kd_sub_keg'];$title=str_replace(['\\','/','?','*','[',']',':'],'-',substr($code,0,25))?:'SubKegiatan-'.($i+1);while(isset($used[$title]))$title=substr($title,0,27).'-'.($i+1);$used[$title]=1;$sheet=$book->createSheet();$sheet->setTitle($title);$sheet->mergeCells('A1:F1')->setCellValue('A1','REKAP URAIAN DENGAN HARGA SATUAN YANG SAMA');$sheet->mergeCells('A2:F2')->setCellValue('A2',$code.' - '.($group['nama_sub_kegiatan']??''));$sheet->fromArray(['DAFTAR URAIAN','SATUAN','HARGA SATUAN','JUMLAH ITEM','TOTAL VOLUME','TOTAL NILAI'],null,'A4',true);$row=5;foreach($this->samePriceGroups($this->details($logical,$code))as$g){$sheet->fromArray([implode("\n",$g['uraian']),$g['satuan'],$g['harga_satuan'],$g['jumlah_item'],$g['volume'],$g['jumlah']],null,"A$row",true);$row++;}$sheet->getStyle('A1:F1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle('A1:F1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF174A68');$sheet->getStyle('A4:F4')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');$sheet->getStyle('A4:F4')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');$sheet->getStyle('A4:F'.max(4,$row-1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);$sheet->getStyle('A1:F'.max(4,$row-1))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);$sheet->getStyle('C5:F'.$row)->getNumberFormat()->setFormatCode('#,##0.00');$sheet->getColumnDimension('A')->setWidth(58);foreach(['B','C','D','E','F']as$c)$sheet->getColumnDimension($c)->setWidth(18);$sheet->freezePane('A5');}
        if(!$groups){$s=$book->createSheet();$s->setTitle('Kosong');$s->setCellValue('A1','Tidak ada data.');}$book->setActiveSheetIndex(0);ExcelPresentationService::apply($book,$this->user);
    $tmp=tempnam(sys_get_temp_dir(),'harga_sama_').'.xlsx';(new Xlsx($book))->save($tmp);return$tmp;
    }
}
