<?php
require_once __DIR__.'/BudgetApprovalService.php';
require_once __DIR__.'/ContractListReportService.php';
require_once __DIR__.'/RabTotalService.php';
require_once __DIR__.'/RabImportService.php';
require_once __DIR__ . '/ExcelPresentationService.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../../vendor/tecnickcom/tcpdf/tcpdf.php';
require_once __DIR__ . '/PageSetupService.php';
require_once __DIR__.'/ContractAccessService.php';
require_once __DIR__.'/ContractAddendumEffectiveService.php';
require_once __DIR__ . '/RealisasiKeuanganService.php';
require_once __DIR__ . '/ProcurementDocumentService.php';
require_once __DIR__ . '/OfficialLetterheadPdfService.php';
require_once __DIR__ . '/ProcurementFixedPdfService.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Border;

class KontrakRealisasiService
{
  public const READ_ONLY_ROLES = ['tapd', 'viewer', 'user'];

  private DB $db;
  private array $user;
  private ?array $lraBudgetRowsCache = null;
  public function __construct(array $user)
  {
    $this->db = DB::getInstance();
    $this->user = Auth::scopedUser() ?: $user;
  }

  private function scope(): array
  {
    $w = $this->user['kd_wilayah'] ?? '';
    $o = $this->user['kd_opd'] ?? '';
    $y = (int)($this->user['tahun'] ?? 0);
    if (!$w || !$y) throw new RuntimeException('Scope pengguna tidak lengkap');
    return [$w, $o, $y];
  }

  private function assertCanWrite(): void
  {
    if (in_array($this->user['type_user']??'viewer',self::READ_ONLY_ROLES,true)) throw new RuntimeException('Role ini hanya dapat membaca dan mengekspor data kontrak/realisasi.');
  }

  public function summary(): array
  {
    [$w, $o, $y] = $this->scope();
    $opdSql = $o && $o !== '0' ? ' AND k.kd_opd=?' : '';
    $params = [$w, $y];
    if ($opdSql) $params[] = $o;
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user);$opdSql.=$accessSql;array_push($params,...$accessParams);
    $totals = $this->db->query("SELECT COUNT(*) jumlah_kontrak,COALESCE(SUM(k.total_anggaran),0) total_anggaran,COALESCE(SUM(k.nilai_kontrak),0) nilai_kontrak,COALESCE(SUM(r.realisasi),0) realisasi FROM kontrak_neo k LEFT JOIN (SELECT dr.kontrak_id,SUM(CASE WHEN t.jenis_transaksi='GU' THEN 0 ELSE dr.jumlah END) realisasi FROM daftar_realisasi_neo dr LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE dr.is_deleted=0 GROUP BY dr.kontrak_id) r ON r.kontrak_id=k.id WHERE k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0$opdSql", $params)->fetch();
    $monthly = array_fill(1, 12, 0.0);
    $rows = $this->db->query("SELECT MONTH(dr.tanggal) bulan,SUM(dr.jumlah) nilai FROM daftar_realisasi_neo dr JOIN kontrak_neo k ON k.id=dr.kontrak_id LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0 AND dr.is_deleted=0 AND COALESCE(t.jenis_transaksi,'')<>'GU'$opdSql GROUP BY MONTH(dr.tanggal)", $params)->fetchAll();
    foreach ($rows as $row) $monthly[(int)$row['bulan']] = (float)$row['nilai'];
    $status = $this->db->query("SELECT COALESCE(status_kontrak,'Belum ditetapkan') label,COUNT(*) jumlah FROM kontrak_neo k WHERE k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0$opdSql GROUP BY status_kontrak", $params)->fetchAll();
    return ['totals' => $totals, 'monthly' => array_values($monthly), 'status' => $status];
  }

  public function availableSubActivities(int $contractId = 0, string $search = ''): array
  {
    [$w, $o, $y] = $this->scope();
    $opd = ($o && $o !== '0') ? ' AND b.kd_opd=?' : '';
    $dpaParams = [$w, $y];
    if ($opd) $dpaParams[] = $o;
    $dppaParams = [$w, $y];
    if ($opd) $dppaParams[] = $o;
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user,'b');$opd.=$accessSql;array_push($dpaParams,...$accessParams);array_push($dppaParams,...$accessParams);
        $sql = "SELECT b.kd_sub_keg,MAX(CONVERT(COALESCE(h.uraian,r.uraian,'') USING utf8mb4) COLLATE utf8mb4_general_ci) nama_sub_kegiatan,MAX(CONVERT(COALESCE(b.uraian,'') USING utf8mb4) COLLATE utf8mb4_general_ci) contoh_uraian,COUNT(*) jumlah_uraian,SUM(b.jumlah) pagu,'dppa' sumber FROM dppa_neo b LEFT JOIN rekening_kegiatan r ON CONVERT(r.kode USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_sub_keg USING utf8mb4) COLLATE utf8mb4_general_ci AND r.level='sub_kegiatan' LEFT JOIN rekening_kegiatan_historis h ON h.tahun=b.tahun AND CONVERT(h.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(h.kode USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_sub_keg USING utf8mb4) COLLATE utf8mb4_general_ci AND h.level='sub_kegiatan' WHERE b.kd_wilayah=? AND b.tahun=?$opd AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0 GROUP BY b.kd_sub_keg
          UNION ALL SELECT b.kd_sub_keg,MAX(CONVERT(COALESCE(h.uraian,r.uraian,'') USING utf8mb4) COLLATE utf8mb4_general_ci),MAX(CONVERT(COALESCE(b.uraian,'') USING utf8mb4) COLLATE utf8mb4_general_ci),COUNT(*),SUM(b.jumlah),'dpa' FROM dpa_neo b LEFT JOIN rekening_kegiatan r ON CONVERT(r.kode USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_sub_keg USING utf8mb4) COLLATE utf8mb4_general_ci AND r.level='sub_kegiatan' LEFT JOIN rekening_kegiatan_historis h ON h.tahun=b.tahun AND CONVERT(h.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(h.kode USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(b.kd_sub_keg USING utf8mb4) COLLATE utf8mb4_general_ci AND h.level='sub_kegiatan' WHERE b.kd_wilayah=? AND b.tahun=?$opd AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0 GROUP BY b.kd_sub_keg";
    $rows = $this->db->query("SELECT kd_sub_keg,MAX(nama_sub_kegiatan) nama_sub_kegiatan,MAX(contoh_uraian) contoh_uraian,SUM(jumlah_uraian) jumlah_uraian,SUM(pagu) pagu,MAX(sumber) sumber FROM ($sql) x GROUP BY kd_sub_keg ORDER BY CASE WHEN MAX(sumber)='dppa' THEN 0 ELSE 1 END,kd_sub_keg", array_merge($dppaParams, $dpaParams))->fetchAll();
    $needle = trim(mb_strtolower($search));
    if ($needle === '') return $rows;
    return array_values(array_filter($rows, static function (array $row) use ($needle): bool {
      $haystack = mb_strtolower(implode(' ', [(string)($row['kd_sub_keg'] ?? ''), (string)($row['nama_sub_kegiatan'] ?? ''), (string)($row['contoh_uraian'] ?? '')]));
      return mb_strpos($haystack, $needle) !== false;
    }));
  }

  public function availableItems(string $search = '', int $contractId = 0, string $subActivity = '', int $limit = 50,string $contractDate='',string $chosenOpd=''): array
  {
    if($contractId){$context=$this->contractHeader($contractId);if($contractDate!=='')$context['tanggal_kontrak']=$contractDate;}
    else{[$cw,$co,$cy]=$this->scope();$context=['kd_wilayah'=>$cw,'kd_opd'=>$co&&$co!=='0'?$co:$chosenOpd,'tahun'=>$cy,'tanggal_kontrak'=>$contractDate];}
    if(!empty($context['kd_opd'])&&$context['kd_opd']!=='0'&&$context['tanggal_kontrak']){
      $approval=BudgetApprovalService::forContract($context);
      if($approval){$stage=BudgetApprovalService::stage($approval);$params=[$approval['id']];$where='s.pengesahan_id=?';if($subActivity!==''){$where.=' AND s.kd_sub_keg=?';$params[]=$subActivity;}if(trim($search)!==''){$where.=' AND (s.uraian LIKE ? OR s.kd_sub_keg LIKE ? OR s.kd_akun LIKE ?)';array_push($params,...array_fill(0,3,'%'.trim($search).'%'));}
        [$access,$accessParams]=ContractAccessService::condition($this->user,'a');$where.=str_replace('a.kd_sub_keg','s.kd_sub_keg',$access);array_push($params,...$accessParams);
        $rows=$this->db->query('SELECT s.tahap,s.anggaran_id,s.kd_sub_keg,s.kd_akun,s.uraian,s.pagu,s.pengesahan_id pengesahan_anggaran_id FROM anggaran_pengesahan_rincian_neo s JOIN anggaran_pengesahan_neo a ON a.id=s.pengesahan_id WHERE '.$where.' ORDER BY s.kd_sub_keg,s.kd_akun,s.uraian LIMIT '.max(10,min($limit,100)),$params)->fetchAll();
        foreach($rows as&$r){$used=(float)($this->db->query('SELECT COALESCE(SUM(i.nilai_kontrak),0) n FROM kontrak_item_neo i JOIN kontrak_neo k ON k.id=i.kontrak_id AND k.is_deleted=0 AND '.ContractAddendumEffectiveService::RESERVED.' WHERE i.tahap=? AND i.anggaran_id=? AND i.kontrak_id<>? AND i.is_deleted=0',[$stage,$r['anggaran_id'],$contractId])->fetch()['n']??0);$r['pagu']=(float)$r['pagu'];$r['nilai_terpakai']=$used;$r['pagu_tersedia']=max(0,$r['pagu']-$used);$r['dokumen_anggaran']=BudgetApprovalService::label($approval);}unset($r);return$rows;
      }
    }
    [$w, $o, $y] = $this->scope();
    $params = [];
    $scope = 'b.kd_wilayah=? AND b.tahun=? AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0';
    $params[] = $w;
    $params[] = $y;
    if ($o && $o !== '0') {
      $scope .= ' AND b.kd_opd=?';
      $params[] = $o;
    }
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user,'b');$scope.=$accessSql;array_push($params,...$accessParams);
    $needle = '%' . trim($search) . '%';
    $limit = max(10, min($limit, 100));
    $sql = function (string $table, string $stage) use ($scope, $contractId): string {
      $fallback = $stage === 'dpa'
        ? ""
        : '';
      return "SELECT '$stage' tahap,b.id anggaran_id,b.kd_sub_keg,b.kd_akun,b.uraian,b.jumlah pagu,
                    COALESCE(ci.nilai_terpakai,0) nilai_terpakai,
                    GREATEST(b.jumlah-COALESCE(ci.nilai_terpakai,0),0) pagu_tersedia
              FROM $table b
              LEFT JOIN (SELECT i.tahap,i.anggaran_id,SUM(i.nilai_kontrak) nilai_terpakai
                         FROM kontrak_item_neo i JOIN kontrak_neo k ON k.id=i.kontrak_id AND k.is_deleted=0 AND ".ContractAddendumEffectiveService::RESERVED."
                         WHERE i.is_deleted=0" . ($contractId > 0 ? ' AND i.kontrak_id<>' . (int)$contractId : '') . "
                         GROUP BY i.tahap,i.anggaran_id) ci ON ci.tahap='$stage' AND ci.anggaran_id=b.id
             WHERE $scope$fallback AND (?='' OR b.kd_sub_keg=?) AND (b.kd_sub_keg LIKE ? OR b.kd_akun LIKE ? OR b.uraian LIKE ? OR CAST(b.jumlah AS CHAR) LIKE ?)
               AND GREATEST(b.jumlah-COALESCE(ci.nilai_terpakai,0),0)>0";
    };
    $dpaParams = array_merge($params, [$subActivity, $subActivity, $needle, $needle, $needle, $needle]);
    $dppaParams = array_merge($params, [$subActivity, $subActivity, $needle, $needle, $needle, $needle]);
    $rows = $this->db->query('(' . $sql('dpa_neo', 'dpa') . ') UNION ALL (' . $sql('dppa_neo', 'dppa') . ') ORDER BY kd_sub_keg,kd_akun,uraian LIMIT ' . $limit, array_merge($dpaParams, $dppaParams))->fetchAll();
    return array_map(static function (array $row): array {
      $row['pagu'] = (float)$row['pagu'];
      $row['nilai_terpakai'] = (float)$row['nilai_terpakai'];
      $row['pagu_tersedia'] = (float)$row['pagu_tersedia'];
      return $row;
    }, $rows);
  }

  public function realizationContracts(): array
  {
    [$w, $o, $y] = $this->scope();
    $params = [$w, $y];
    $opd = '';
    if ($o && $o !== '0') {
      $opd = ' AND k.kd_opd=?';
      $params[] = $o;
    }
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user);$opd.=$accessSql;array_push($params,...$accessParams);
    return $this->db->query("SELECT k.id,k.nomor_kontrak,k.uraian_kontrak,k.nilai_kontrak,COALESCE(SUM(CASE WHEN t.jenis_transaksi='GU' THEN 0 ELSE dr.jumlah END),0) realisasi FROM kontrak_neo k LEFT JOIN daftar_realisasi_neo dr ON dr.kontrak_id=k.id AND dr.is_deleted=0 LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE k.kd_wilayah=? AND k.tahun=?$opd AND k.is_deleted=0 GROUP BY k.id ORDER BY k.nomor_kontrak", $params)->fetchAll();
  }

  public function realizationItems(int $contractId): array
  {
    $header = $this->contractHeader($contractId);
    $items = $this->contractItems($contractId);
    foreach ($items as &$item) {
      $sum = $this->db->query("SELECT COALESCE(SUM(CASE WHEN t.jenis_transaksi='GU' THEN 0 ELSE dr.jumlah END),0) total FROM daftar_realisasi_neo dr LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE dr.kontrak_id=? AND dr.dok=? AND dr.id_dok_anggaran=? AND dr.is_deleted=0", [$contractId, $item['tahap'], $item['anggaran_id']])->fetch();
      $item['realisasi'] = (float)($sum['total'] ?? 0);
      $item['nilai_kontrak'] = (float)$item['nilai_kontrak'];
      $item['pagu'] = (float)$item['pagu'];
      $item['persen_keuangan'] = $item['nilai_kontrak'] > 0 ? round($item['realisasi'] / $item['nilai_kontrak'] * 100, 2) : 0;
      $item['program'] = $this->hierarchyLabel($item['kd_sub_keg'], 'program');
      $item['kegiatan'] = $this->hierarchyLabel($item['kd_sub_keg'], 'kegiatan');
      $item['sub_kegiatan'] = $this->hierarchyLabel($item['kd_sub_keg'], 'sub_kegiatan');
      $account = $this->db->query('SELECT CONCAT(kode," ",uraian) label FROM akun_neo WHERE kode=? AND is_deleted=0 LIMIT 1', [$item['kd_akun']])->fetch();
      $item['rekening'] = $account['label'] ?? $item['kd_akun'];
    }
    unset($item);
    $effective = new ContractAddendumEffectiveService($this->db);
    $current = $effective->current($contractId);
    return ['contract' => ['id' => $header['id'], 'nomor_kontrak' => $header['nomor_kontrak'], 'nilai_kontrak' => (float)$header['nilai_kontrak']],
        'items' => $items, 'addendum_berlaku' => $current, 'rab_berlaku' => $current ? $effective->rab($contractId) : []];
  }

  public function realizationDetail(int $id): array
  {
    [$w,$o,$y]=$this->scope();$params=[$id,$w,$y];$sql='SELECT * FROM daftar_realisasi_neo WHERE id=? AND kd_wilayah=? AND tahun=? AND is_deleted=0';
    if($o&&$o!=='0'){$sql.=' AND kd_opd=?';$params[]=$o;}$anchor=$this->db->query($sql.' LIMIT 1',$params)->fetch();if(!$anchor)throw new RuntimeException('Transaksi realisasi tidak ditemukan');
    $this->contractHeader((int)$anchor['kontrak_id']);
    $uuid=(string)($anchor['transaksi_uuid']??'');$rows=$uuid!==''?$this->db->query('SELECT * FROM daftar_realisasi_neo WHERE transaksi_uuid=? AND kontrak_id=? AND is_deleted=0 ORDER BY id',[$uuid,$anchor['kontrak_id']])->fetchAll():[$anchor];
    $files=$uuid!==''?$this->db->query('SELECT id,nama_file_asli,mime_type,ukuran,tgl_insert FROM realisasi_dokumen_neo WHERE transaksi_uuid=? AND kontrak_id=? AND is_deleted=0 ORDER BY id DESC',[$uuid,$anchor['kontrak_id']])->fetchAll():[];
    return ['id'=>$id,'transaksi_uuid'=>$uuid,'contract_id'=>(int)$anchor['kontrak_id'],'tanggal'=>$anchor['tanggal'],'uraian_transaksi'=>$anchor['uraian_progress']?:$anchor['ket_uraian_paket'],'keterangan'=>$anchor['keterangan'],'jumlah'=>array_sum(array_map(fn($r)=>(float)$r['jumlah'],$rows)),'items'=>array_map(fn($r)=>['tahap'=>$r['dok'],'anggaran_id'=>(int)$r['id_dok_anggaran'],'jumlah'=>(float)$r['jumlah'],'nilai_lra'=>(float)($r['nilai_lra']??0),'progress_fisik'=>(float)$r['progress_fisik']],$rows),'keuangan'=>(new RealisasiKeuanganService($this->user))->detail($uuid),'files'=>$files];
  }

  public function saveRealization(array $payload, array $items, array $files=[]): array
  {
    $this->assertCanWrite();
    $realizationId = (int)($payload['realization_id'] ?? 0);
    $editing = $realizationId > 0;
    $anchor = $editing ? $this->realizationDetail($realizationId) : null;
    $contractId = $editing ? (int)$anchor['contract_id'] : (int)($payload['contract_id'] ?? 0);
    $date = trim((string)($payload['tanggal'] ?? ''));
    $description = trim((string)($payload['uraian_transaksi'] ?? ''));
    $note = trim((string)($payload['keterangan'] ?? ''));
    $financialData = $payload['keuangan'] ?? [];
    if (is_string($financialData)) $financialData = json_decode($financialData, true);
    if (!is_array($financialData)) throw new InvalidArgumentException('Rincian penelusuran keuangan tidak valid.');
    $transactionType = strtoupper(trim((string)($financialData['jenis_transaksi'] ?? 'PROGRES')));
    $countsTowardContract = $transactionType !== 'GU';
    if (!$contractId || !$date || !$description) throw new InvalidArgumentException('Kontrak, tanggal, dan uraian transaksi wajib diisi');
    $transactionDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($transactionDate === false || $transactionDate->format('Y-m-d') !== $date) throw new InvalidArgumentException('Tanggal transaksi tidak valid');
    $stored = [];
    $ownsTransaction = !$this->db->inTransaction();
    if ($ownsTransaction) $this->db->begin();
    try {
      $header = $this->contractHeader($contractId,true,true);
      if ((int)$transactionDate->format('Y') !== (int)$header['tahun']) throw new InvalidArgumentException('Tanggal realisasi harus berada pada tahun kontrak.');
      $old = $editing ? $this->realizationDetail($realizationId) : null;
      $contractItems = $this->contractItems($contractId);
      $lookup = [];
      foreach ($contractItems as $item) $lookup[$item['tahap'] . ':' . $item['anggaran_id']] = $item;
      $total = 0.0;
      $rows = [];
      foreach ($items as $index => $item) {
        $stage = strtolower(trim((string)($item['tahap'] ?? '')));
        $budgetId = (int)($item['anggaran_id'] ?? 0);
        $amount = (float)($item['jumlah'] ?? 0);
        $rawLraAmount = $item['nilai_lra'] ?? 0;
        if (!is_numeric($rawLraAmount)) throw new InvalidArgumentException('Nilai belanja LRA per rekening harus berupa angka.');
        $lraAmount = (float)$rawLraAmount;
        $physical = (float)($item['progress_fisik'] ?? 0);
        $key = $stage . ':' . $budgetId;
        if (!$amount) continue;
        if (!isset($lookup[$key])) throw new InvalidArgumentException('Uraian realisasi ke-' . ($index + 1) . ' bukan bagian dari kontrak');
        if ($amount < 0) throw new InvalidArgumentException('Jumlah realisasi tidak boleh negatif');
        if (!is_finite($lraAmount) || $lraAmount < 0) throw new InvalidArgumentException('Nilai belanja LRA per rekening tidak valid.');
        if ($physical < 0 || $physical > 100) throw new InvalidArgumentException('Persentase fisik harus 0 sampai 100');
        $total += $amount;
        $rows[] = ['item' => $lookup[$key], 'jumlah' => $amount, 'nilai_lra' => $lraAmount, 'progress_fisik' => $physical];
      }
      if (!$rows) throw new InvalidArgumentException('Isi jumlah realisasi minimal pada satu uraian');
      $lraTotal = array_sum(array_column($rows, 'nilai_lra'));
      if (in_array($transactionType, ['LS', 'UANG_MUKA_KONTRAK', 'UP', 'TU'], true) && $lraTotal <= 0) {
        throw new InvalidArgumentException('Isi nilai pengeluaran belanja LRA per rekening berdasarkan SP2D atau SPJ yang sah.');
      }
      if (in_array($transactionType, ['PROGRES', 'GU'], true) && $lraTotal > 0) {
        throw new InvalidArgumentException('Progres dan SP2D GU tidak boleh menambah nilai belanja LRA.');
      }
      $oldTotal = $editing && ($old['keuangan']['jenis_transaksi'] ?? '') !== 'GU' ? (float)$old['jumlah'] : 0.0;
      $existing = (float)($this->db->query("SELECT COALESCE(SUM(CASE WHEN t.jenis_transaksi='GU' THEN 0 ELSE dr.jumlah END),0) total FROM daftar_realisasi_neo dr LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE dr.kontrak_id=? AND dr.is_deleted=0", [$contractId])->fetch()['total'] ?? 0)-$oldTotal;
      if ($existing + ($countsTowardContract ? $total : 0) > (float)$header['nilai_kontrak'] + 0.01) throw new InvalidArgumentException('Total realisasi melebihi nilai kontrak');
      $effective = new ContractAddendumEffectiveService($this->db);
      if ($countsTowardContract && $effective->current($contractId)) {
        $previous = $effective->realizationByBudget($contractId,['uuid'=>$old['transaksi_uuid'] ?? '', 'id'=>$realizationId]);
        foreach ($rows as $line) {
          $item = $line['item'];
          $key = $item['tahap'].':'.$item['anggaran_id'];
          $previous[$key] = ($previous[$key] ?? 0) + $line['jumlah'];
          if (round($previous[$key],2) > round((float)$item['nilai_kontrak'],2)) {
            throw new InvalidArgumentException('Realisasi melebihi alokasi addendum pada '.$item['uraian'].'.');
          }
        }
      }
      $transactionUuid=$editing&&$old['transaksi_uuid']!==''?$old['transaksi_uuid']:$this->uuid();$stored=$this->storeRealizationFiles($header,$transactionUuid,$files);
      if($editing){if($old['transaksi_uuid']!=='')$this->db->update('daftar_realisasi_neo',['is_deleted'=>1,'tgl_update'=>date('Y-m-d H:i:s'),'username_update'=>$this->user['username']??'system'],'WHERE transaksi_uuid=? AND kontrak_id=?',[$old['transaksi_uuid'],$contractId]);else $this->db->update('daftar_realisasi_neo',['is_deleted'=>1,'tgl_update'=>date('Y-m-d H:i:s'),'username_update'=>$this->user['username']??'system'],'WHERE id=?',[$realizationId]);}
      foreach ($rows as $row) {
        $item = $row['item'];
        $this->db->insert('daftar_realisasi_neo', [
          'tahun' => $header['tahun'], 'kd_wilayah' => $header['kd_wilayah'], 'kd_opd' => $header['kd_opd'],
          'kd_sub_keg' => $item['kd_sub_keg'], 'kd_akun' => $item['kd_akun'], 'id_paket' => 0, 'kontrak_id' => $contractId, 'transaksi_uuid'=>$transactionUuid,
          'ket_paket' => (string)($header['uraian_kontrak'] ?? ''), 'id_uraian_paket' => $item['id'], 'id_dok_anggaran' => $item['anggaran_id'], 'dok' => $item['tahap'],
          'vol' => 0, 'jumlah' => $row['jumlah'], 'tanggal' => $date, 'periode' => (int)date('n', strtotime($date)),
          'nilai_lra' => $row['nilai_lra'],
          'progress_fisik' => $row['progress_fisik'], 'uraian_progress' => $description, 'ket_uraian_paket' => $description,
          'keterangan' => $note, 'username_insert' => $this->user['username'] ?? 'system', 'is_deleted' => 0
        ]);
      }
      foreach($stored as $file)$this->db->insert('realisasi_dokumen_neo',array_merge($file,['transaksi_uuid'=>$transactionUuid,'kontrak_id'=>$contractId,'kd_wilayah'=>$header['kd_wilayah'],'kd_opd'=>$header['kd_opd'],'tahun'=>$header['tahun'],'username_insert'=>$this->user['username']??'system','is_deleted'=>0]));
      $trace = (new RealisasiKeuanganService($this->user))->save($transactionUuid, $contractId, $financialData, $total);
      if($ownsTransaction)$this->db->commit();
    } catch (Throwable $e) {
      if($ownsTransaction)$this->db->rollback();
      foreach($stored as $file)if(is_file(dirname(__DIR__,2).'/'.$file['path_file']))@unlink(dirname(__DIR__,2).'/'.$file['path_file']);
      throw $e;
    }
    return ['id'=>$realizationId,'transaksi_uuid'=>$transactionUuid,'contract_id' => $contractId, 'jumlah' => $total, 'realisasi_sebelumnya' => $existing, 'realisasi_sekarang' => $existing + ($countsTowardContract ? $total : 0), 'keuangan' => $trace];
  }

  public function realizationDocument(int $id):array
  {
    [$w,$o,$y]=$this->scope();$params=[$id,$w,$y];$sql='SELECT * FROM realisasi_dokumen_neo WHERE id=? AND kd_wilayah=? AND tahun=? AND is_deleted=0';if($o&&$o!=='0'){$sql.=' AND kd_opd=?';$params[]=$o;}$row=$this->db->query($sql.' LIMIT 1',$params)->fetch();if(!$row)throw new RuntimeException('File transaksi tidak ditemukan');$this->contractHeader((int)$row['kontrak_id']);return$row;
  }
  public function deleteRealizationDocument(int $id):array
  {
    $this->assertCanWrite();$row=$this->realizationDocument($id);$this->contractHeader((int)$row['kontrak_id'],true);$this->db->update('realisasi_dokumen_neo',['is_deleted'=>1,'tgl_update'=>date('Y-m-d H:i:s'),'username_update'=>$this->user['username']??'system'],'WHERE id=?',[$id]);if(!empty($row['transaksi_uuid']))$this->db->update('laporan_keuangan_transaksi_neo',['status_verifikasi'=>'MENUNGGU_VERIFIKASI','username_verifikasi'=>null,'tgl_verifikasi'=>null],'WHERE transaksi_uuid=? AND kd_wilayah=? AND kd_opd=? AND tahun=?',[$row['transaksi_uuid'],$row['kd_wilayah'],$row['kd_opd'],$row['tahun']]);$path=dirname(__DIR__,2).'/'.$row['path_file'];if(is_file($path)&&!unlink($path))throw new RuntimeException('File transaksi gagal dihapus dari penyimpanan.');return['id'=>$id];
  }
  private function storeRealizationFiles(array $header,string $uuid,array $files):array
  {
    $stored=[];$allowed=['application/pdf','image/jpeg','image/png','image/webp','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    foreach($files as $file){if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new InvalidArgumentException('Upload file transaksi gagal');if((int)($file['size']??0)>15*1024*1024)throw new InvalidArgumentException('Setiap file transaksi maksimal 15 MB');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);if(!in_array($mime,$allowed,true))throw new InvalidArgumentException('File transaksi harus PDF, JPG, PNG, WebP, XLSX, atau DOCX');$scope=preg_replace('/[^A-Za-z0-9._-]/','_',($header['kd_wilayah']??'wilayah').'-'.($header['kd_opd']??'opd'));$relative='storage/uploads/'.$scope.'/'.$header['tahun'].'/realisasi/'.$uuid;$directory=dirname(__DIR__,2).'/'.$relative;if(!is_dir($directory)&&!mkdir($directory,0770,true))throw new RuntimeException('Folder file transaksi tidak dapat dibuat');$ext=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));$name=date('YmdHis').'-'.bin2hex(random_bytes(6)).($ext?'.'.$ext:'');if(!move_uploaded_file($file['tmp_name'],$directory.'/'.$name))throw new RuntimeException('File transaksi gagal disimpan');$stored[]=['nama_file_asli'=>basename((string)$file['name']),'path_file'=>$relative.'/'.$name,'mime_type'=>$mime,'ukuran'=>(int)$file['size']];}
    return$stored;
  }
  private function uuid():string{$b=random_bytes(16);$b[6]=chr((ord($b[6])&0x0f)|0x40);$b[8]=chr((ord($b[8])&0x3f)|0x80);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}

  private function hierarchyLabel(string $code, string $level): string
  {
    $condition = $level === 'sub_kegiatan' ? 'r.kode=?' : "? LIKE CONCAT(r.kode,'.%')";
    return (string)($this->db->query("SELECT CONCAT(r.kode,' ',r.uraian) label FROM rekening_kegiatan r WHERE r.level=? AND $condition ORDER BY CHAR_LENGTH(r.kode) DESC LIMIT 1", [$level, $code])->fetch()['label'] ?? '');
  }

  public function budgetContext(int $id,string $date='',string $opd=''):array
  {
    $c=$id?$this->contractHeader($id):['kd_wilayah'=>$this->user['kd_wilayah'],'kd_opd'=>$this->user['kd_opd']??'','tahun'=>$this->user['tahun']];
    if(!$id&&BudgetScheduleService::canManage($this->user)&&$opd!=='')$c['kd_opd']=$opd;
    if($date!=='')$c['tanggal_kontrak']=$date;
    $approval=BudgetApprovalService::forContract($c);
    return ['approval'=>$approval?['id'=>$approval['id'],'label'=>BudgetApprovalService::label($approval)]:null,'rab'=>$id?RabTotalService::totals($id):[]];
  }

  public function delivery(int $contractId): array
  {
    $header = $this->contractHeader($contractId);
    $rab = $this->db->query('SELECT * FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0 AND khusus_addendum=0 ORDER BY COALESCE(NULLIF(urutan,0),id),id', [$contractId])->fetchAll();
    $effective = new ContractAddendumEffectiveService($this->db);
    $current = $effective->current($contractId);
    $activeRab = $current ? $effective->rab($contractId) : $rab;
    $schedule = $this->db->query('SELECT j.* FROM kontrak_jadwal_neo j LEFT JOIN rab_paket_neo r ON r.id=j.rab_id AND r.kontrak_id=j.kontrak_id WHERE j.kontrak_id=? AND j.is_deleted=0 AND (j.rab_id IS NULL OR r.id IS NOT NULL) ORDER BY COALESCE(r.nomor,\'\'),j.rab_id,j.minggu_ke,j.id', [$contractId])->fetchAll();
    $documents = $this->db->query('SELECT id,jenis_dokumen,nomor_dokumen,tanggal_dokumen,judul,nama_file_asli,path_file,mime_type,ukuran,versi,keterangan,tgl_insert FROM kontrak_dokumen_neo WHERE kontrak_id=? AND is_deleted=0 ORDER BY jenis_dokumen,versi DESC', [$contractId])->fetchAll();
    if ($current) {
      $activeIds = array_fill_keys(array_column($activeRab,'id'),true);
      $schedule = array_values(array_filter($schedule, static fn($week) => isset($activeIds[$week['rab_id']])));
    }
    return ['contract' => $header, 'rab_totals'=>RabTotalService::totals($contractId), 'rab' => $activeRab, 'rab_awal' => $rab,
        'addendum_berlaku' => $current, 'addendum_mengunci_rab' => $current !== null || $effective->hasAddendum($contractId), 'schedule' => $schedule, 'curve' => $this->contractCurve($activeRab, $schedule), 'documents' => $documents, 'can_manage_documents' => !in_array($this->user['type_user'] ?? 'viewer', ['tapd', 'viewer', 'user'], true) && ContractAccessService::canInput($this->user,$header)];
  }

  public function saveRabTotal(int $id,string $stage,?float $value):array
  {
    $this->assertCanWrite();$header=$this->contractHeader($id,true);
    if(!in_array($stage,['hps','penawaran','negoisasi'],true))throw new InvalidArgumentException('Tahap RAB tidak valid.');
    $ownsTransaction = !$this->db->inTransaction();
    if ($ownsTransaction) $this->db->begin();
    try {
      (new ContractAddendumEffectiveService($this->db))->assertOriginalEditable($id);
      $totals = RabTotalService::totals($id);
      if ($value !== null) {
        RabTotalService::validate($value,$totals['stages'][$stage]['raw'],(float)$header['total_anggaran']);
        $this->db->query('INSERT INTO kontrak_rab_total_neo(kontrak_id,tahap,nilai,username_update) VALUES(?,?,?,?)
            ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),username_update=VALUES(username_update),tgl_update=CURRENT_TIMESTAMP',
            [$id,$stage,round($value,2),$this->user['username']??'']);
      } else {
        $this->db->query('DELETE FROM kontrak_rab_total_neo WHERE kontrak_id=? AND tahap=?',[$id,$stage]);
      }
      if ($ownsTransaction) $this->db->commit();
    } catch (Throwable $e) {
      if ($ownsTransaction) $this->db->rollback();
      throw $e;
    }
    return RabTotalService::totals($id);
  }

  public function saveRab(int $contractId, array $items,string $stage='negoisasi',bool $transaction=true,?float $importRounded=null): array
  {
    if(!in_array($stage,['hps','penawaran','negoisasi'],true))throw new InvalidArgumentException('Tahap RAB tidak valid.');
    $this->assertCanWrite();
    $header = $this->contractHeader($contractId,true);
    if (!$items) throw new InvalidArgumentException('RAB minimal memiliki satu uraian');
    $existing = $this->db->query('SELECT * FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0', [$contractId])->fetchAll();
    $existingIds = array_map('intval', array_column($existing, 'id'));
    $existingLookup = [];
    foreach ($existing as $existingRow) $existingLookup[(int)$existingRow['id']] = $existingRow;
    $total = 0.0;
    foreach ($items as $i => &$row) {
      $row['id'] = (int)($row['id'] ?? 0);
      if ($row['id'] && !isset($existingLookup[$row['id']])) throw new InvalidArgumentException('Item RAB ke-' . ($i + 1) . ' tidak termasuk kontrak ini');
      $row['uraian'] = trim((string)($row['uraian'] ?? ''));
      $row['type']=(string)($row['type']??$existingLookup[$row['id']]['type']??'PEKERJAAN');
      if($row['type']==='KETERANGAN'){
        if($row['uraian']==='')throw new InvalidArgumentException('Uraian keterangan RAB wajib diisi');
        $row['satuan']='';$row[('vol_'.$stage)]=null;$row[('harga_sat_'.$stage)]=null;$row['pajak']=null;$row[('jumlah_'.$stage)]=null;continue;
      }
      $row['satuan'] = trim((string)($row['satuan'] ?? ''));
      $row[('vol_'.$stage)] = (float)($row['volume'] ?? $row[('vol_'.$stage)] ?? 0);
      $row[('harga_sat_'.$stage)] = (float)($row['harga_satuan'] ?? $row[('harga_sat_'.$stage)] ?? 0);
      $row['pajak'] = (float)($row['pajak'] ?? $existingLookup[$row['id']]['pajak'] ?? 0);
      if($row['pajak']<0||$row['pajak']>100)throw new InvalidArgumentException('Pajak RAB ke-'.($i+1).' tidak valid');
      $row[('jumlah_'.$stage)] = round($row[('vol_'.$stage)] * $row[('harga_sat_'.$stage)] * (1+$row['pajak']/100),2);
      $old = $existingLookup[$row['id']] ?? [];
      $inactiveInsurance = strcasecmp($row['uraian'], 'JKK/JKM') === 0
        && strcasecmp($old['uraian'] ?? '', 'JKK/JKM') === 0
        && isset($old['harga_sat_'.$stage]) && (float)$old['harga_sat_'.$stage] === 0.0
        && strtoupper($row['satuan']) === 'LS' && $row['pajak'] === 0.0
        && $row['vol_'.$stage] === 1.0 && $row['harga_sat_'.$stage] === 0.0;
      if (!$inactiveInsurance && (!$row['uraian'] || !$row['satuan'] || $row['vol_'.$stage] <= 0 || $row['harga_sat_'.$stage] <= 0)) {
        throw new InvalidArgumentException('Uraian RAB ke-' . ($i + 1) . ' belum lengkap');
      }
      $total += $row[('jumlah_'.$stage)];
    }
    unset($row);
    $limit=(float)$header['total_anggaran'];
    if($importRounded!==null)RabTotalService::validate($importRounded,$total,$limit);
    if (($importRounded??$total) > $limit + 0.01) throw new InvalidArgumentException('Total RAB Rp ' . number_format($total, 0, ',', '.') . ' melebihi batas kontrak/pagu Rp ' . number_format($limit, 0, ',', '.'));
    $kept = [];
    if($transaction)$this->db->begin();
    try {
      (new ContractAddendumEffectiveService($this->db))->assertOriginalEditable($contractId);
      foreach ($items as $i => $row) {
        $old = (int)$row['id'] > 0 ? ($existingLookup[(int)$row['id']] ?? []) : [];
        $values = ['kontrak_id' => $contractId, 'kontrak_item_id' => array_key_exists('kontrak_item_id', $row) ? (!empty($row['kontrak_item_id']) ? (int)$row['kontrak_item_id'] : null) : ($old['kontrak_item_id'] ?? null), 'tahun' => $header['tahun'], 'kd_wilayah' => $header['kd_wilayah'], 'kd_opd' => $header['kd_opd'], 'id_renja_p' => (int)($row['id_renja_p'] ?? $old['id_renja_p'] ?? 0), 'id_dpa' => (int)($row['id_dpa'] ?? $old['id_dpa'] ?? 0), 'id_dppa' => (int)($row['id_dppa'] ?? $old['id_dppa'] ?? 0), 'nomor' => (string)($row['nomor'] ?? ($i + 1)), 'uraian' => $row['uraian'], 'satuan' => $row['satuan'], 'type' => (string)($row['type'] ?? $old['type'] ?? 'PEKERJAAN'), ('vol_'.$stage) => $row[('vol_'.$stage)], ('harga_sat_'.$stage) => $row[('harga_sat_'.$stage)], 'pajak' => $row['pajak'], ('jumlah_'.$stage) => $row[('jumlah_'.$stage)], 'bobot' => $total > 0 ? ($row[('jumlah_'.$stage)] / $total * 100) : 0, 'keterangan' => (string)($row['keterangan'] ?? $old['keterangan'] ?? ''), 'is_deleted' => 0];
        if($stage!=='negoisasi')unset($values['bobot']);
        $values['urutan']=$i+1;
        if($row['type']==='KETERANGAN'){foreach(['hps','penawaran','negoisasi'] as $noteStage)foreach(['vol_','harga_sat_','jumlah_'] as $prefix)$values[$prefix.$noteStage]=null;$values['bobot']=0;}
        if ((int)$row['id'] > 0) {
          $values['username_update'] = $this->user['username'] ?? 'system';
          $values['tgl_update'] = date('Y-m-d H:i:s');
          $this->db->update('rab_paket_neo', $values, 'WHERE id=? AND kontrak_id=?', [(int)$row['id'], $contractId]);
          $kept[] = (int)$row['id'];
        } else {
          if (strcasecmp($row['uraian'], 'JKK/JKM') === 0 && strtoupper($row['satuan']) === 'LS' && $row['pajak'] === 0.0 && $row['vol_'.$stage] === 1.0) {
            // Set the inactive stages to zero so Penawaran does not inherit the Negosiasi charge.
            foreach (array_diff(['hps','penawaran','negoisasi'], [$stage]) as $inactiveStage) {
              $values['vol_'.$inactiveStage] = 1;
              $values['harga_sat_'.$inactiveStage] = 0;
              $values['jumlah_'.$inactiveStage] = 0;
            }
          }
          $values['username_insert'] = $this->user['username'] ?? 'system';
          $values['tgl_insert'] = date('Y-m-d H:i:s');
          $kept[] = (int)$this->db->insert('rab_paket_neo', $values);
        }
      }
      $removed = array_values(array_diff($existingIds, $kept));
      if ($removed) {
        $marks = implode(',', array_fill(0, count($removed), '?'));
        $this->db->query("DELETE FROM kontrak_jadwal_neo WHERE kontrak_id=? AND rab_id IN ($marks)", array_merge([$contractId], $removed));
        $this->db->query("DELETE FROM rab_paket_neo WHERE kontrak_id=? AND id IN ($marks)", array_merge([$contractId], $removed));
      }
      $this->db->query('DELETE FROM kontrak_rab_total_neo WHERE kontrak_id=? AND tahap=?',[$contractId,$stage]);
      if($transaction)$this->db->commit();
    } catch (Throwable $e) {
      if($transaction)$this->db->rollback();
      throw $e;
    }
    return ['total' => $total, 'items' => $this->delivery($contractId)['rab']];
  }

  public function saveSchedule(int $contractId, array $weeks): array
  {
    $this->assertCanWrite();
    $header = $this->contractHeader($contractId,true);
    if (!$weeks) throw new InvalidArgumentException('Time schedule minimal memiliki satu periode pada item RAB');
    $effective = new ContractAddendumEffectiveService($this->db);
    $current = $effective->current($contractId);
    $rabRows = $current ? $effective->rab($contractId) : $this->db->query("SELECT id,bobot,nomor,uraian FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0 AND COALESCE(type,'')<>'KETERANGAN'", [$contractId])->fetchAll();
    if (!$rabRows) throw new InvalidArgumentException('Simpan RAB terlebih dahulu sebelum membuat Time Schedule');
    $rabById = [];
    foreach ($rabRows as $row) $rabById[(int)$row['id']] = $row;
    $grouped = [];
    foreach ($weeks as $i => $week) {
      $rabId = (int)($week['rab_id'] ?? 0);
      if (!$rabId || !isset($rabById[$rabId])) throw new InvalidArgumentException('Jadwal ke-' . ($i + 1) . ' tidak terhubung ke item RAB kontrak');
      $weekNo = (int)($week['minggu_ke'] ?? 0);
      $start = trim((string)($week['tanggal_mulai'] ?? ''));
      $finish = trim((string)($week['tanggal_selesai'] ?? ''));
      $plan = (float)($week['bobot_rencana'] ?? 0);
      $actual = (float)($week['bobot_realisasi'] ?? 0);
      if ($weekNo < 1) throw new InvalidArgumentException('Minggu/periode jadwal harus lebih besar dari nol');
      if (!$start || !$finish) throw new InvalidArgumentException('Tanggal mulai dan selesai jadwal wajib diisi');
      if (strtotime($finish) < strtotime($start)) throw new InvalidArgumentException('Tanggal selesai jadwal tidak boleh lebih awal dari tanggal mulai');
      if (!empty($header['tanggal_mulai']) && $start < $header['tanggal_mulai']) throw new InvalidArgumentException('Tanggal mulai jadwal tidak boleh mendahului tanggal mulai kontrak');
      if (!empty($header['tanggal_selesai']) && $finish > $header['tanggal_selesai']) throw new InvalidArgumentException('Tanggal selesai jadwal tidak boleh melewati tanggal selesai kontrak');
      if ($plan < 0 || $plan > 100 || $actual < 0 || $actual > 100) throw new InvalidArgumentException('Rencana dan realisasi item RAB harus berada pada rentang 0 sampai 100%');
      $grouped[$rabId][] = ['rab_id' => $rabId, 'minggu_ke' => $weekNo, 'tanggal_mulai' => $start, 'tanggal_selesai' => $finish, 'bobot_rencana' => $plan, 'bobot_realisasi' => $actual, 'keterangan' => (string)($week['keterangan'] ?? '')];
    }
    foreach ($grouped as $rabId => &$rows) {
      usort($rows, static fn($a, $b) => [$a['minggu_ke'], $a['tanggal_mulai']] <=> [$b['minggu_ke'], $b['tanggal_mulai']]);
      $seen = [];
      $planned = 0.0;
      $actual = 0.0;
      foreach ($rows as &$row) {
        if (isset($seen[$row['minggu_ke']])) throw new InvalidArgumentException('Minggu ' . $row['minggu_ke'] . ' pada item RAB ' . $rabById[$rabId]['nomor'] . ' dipakai lebih dari satu kali');
        $seen[$row['minggu_ke']] = true;
        $planned += $row['bobot_rencana'];
        $actual += $row['bobot_realisasi'];
        if ($planned > 100.01 || $actual > 100.01) throw new InvalidArgumentException('Kumulatif progres item RAB ' . $rabById[$rabId]['nomor'] . ' tidak boleh melebihi 100%');
        $row['rencana_kumulatif'] = $planned;
        $row['realisasi_kumulatif'] = $actual;
      }
      unset($row);
    }
    unset($rows);
    $this->db->begin();
    try {
      $this->contractHeader($contractId,true,true);
      if (($effective->current($contractId)['id'] ?? null) !== ($current['id'] ?? null)) {
        throw new InvalidArgumentException('Addendum berlaku sudah berubah. Muat ulang jadwal terlebih dahulu.');
      }
      if ($current) {
        $this->db->query('DELETE j FROM kontrak_jadwal_neo j JOIN rab_paket_neo r ON r.id=j.rab_id AND r.kontrak_id=j.kontrak_id WHERE j.kontrak_id=? AND j.is_deleted=0 AND r.urutan_addendum IS NOT NULL',[$contractId]);
      } else {
        $this->db->query('DELETE FROM kontrak_jadwal_neo WHERE kontrak_id=?', [$contractId]);
      }
      foreach ($grouped as $rows) foreach ($rows as $row) $this->db->insert('kontrak_jadwal_neo', ['kontrak_id' => $contractId, 'rab_id' => $row['rab_id'], 'minggu_ke' => $row['minggu_ke'], 'tanggal_mulai' => $row['tanggal_mulai'], 'tanggal_selesai' => $row['tanggal_selesai'], 'bobot_rencana' => $row['bobot_rencana'], 'bobot_realisasi' => $row['bobot_realisasi'], 'rencana_kumulatif' => $row['rencana_kumulatif'], 'realisasi_kumulatif' => $row['realisasi_kumulatif'], 'keterangan' => $row['keterangan'], 'kd_wilayah' => $header['kd_wilayah'], 'kd_opd' => $header['kd_opd'], 'tahun' => $header['tahun'], 'username_insert' => $this->user['username'] ?? 'system', 'is_deleted' => 0]);
      $this->db->commit();
    } catch (Throwable $e) {
      $this->db->rollback();
      throw $e;
    }
    return $this->delivery($contractId)['schedule'];
  }

  private function contractCurve(array $rab, array $schedule): array
  {
    if (!$rab || !$schedule) return [];
    $weights = [];
    foreach ($rab as $row) $weights[(int)$row['id']] = (float)$row['bobot'];
    $byItem = [];
    $weekSet = [];
    foreach ($schedule as $row) {
      $rabId = (int)($row['rab_id'] ?? 0);
      if (!$rabId || !isset($weights[$rabId])) continue;
      $week = (int)$row['minggu_ke'];
      $byItem[$rabId][$week] = ['plan' => (float)$row['rencana_kumulatif'], 'actual' => (float)$row['realisasi_kumulatif']];
      $weekSet[$week] = true;
    }
    ksort($weekSet);
    $last = [];
    $curve = [];
    foreach (array_keys($weekSet) as $week) {
      $plan = 0.0;
      $actual = 0.0;
      foreach ($weights as $rabId => $weight) {
        if (isset($byItem[$rabId][$week])) $last[$rabId] = $byItem[$rabId][$week];
        $progress = $last[$rabId] ?? ['plan' => 0.0, 'actual' => 0.0];
        $plan += $weight * $progress['plan'] / 100;
        $actual += $weight * $progress['actual'] / 100;
      }
      $curve[] = ['minggu_ke' => $week, 'rencana_kumulatif' => round($plan, 4), 'realisasi_kumulatif' => round($actual, 4)];
    }
    return $curve;
  }

  public function rabExcel(int $contractId): string
  {
    $data=$this->delivery($contractId);$book=new Spreadsheet();$s=$book->getActiveSheet();$s->setTitle('RAB');
    $s->fromArray(['NO','URAIAN','SATUAN','VOLUME','HARGA SATUAN SEBELUM PAJAK','PAJAK %','JUMLAH TERMASUK PAJAK','BOBOT %'],null,'A1',true);
    $r=2;$labels=[];
    foreach($data['rab'] as$i=>$x){
      $s->setCellValueExplicit('A'.$r,(string)(($x['type']??'')==='KETERANGAN'?($x['nomor']??''):($x['nomor']?:$i+1)),\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $s->setCellValueExplicit('B'.$r,(string)$x['uraian'],\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      if(($x['type']??'')==='KETERANGAN'){$s->getStyle("A$r:H$r")->getFont()->setBold(true);$s->getStyle("A$r:H$r")->getFill()->setFillType('solid')->getStartColor()->setARGB('FFDCEAF2');$r++;continue;}
      $labels[(int)$x['id']]=($x['nomor']?:$i+1).' - '.$x['uraian'];
      $s->fromArray([$x['satuan'],(float)$x['vol_negoisasi'],(float)$x['harga_sat_negoisasi'],(float)$x['pajak'],(float)$x['jumlah_negoisasi'],(float)$x['bobot']],null,'C'.$r++,true);
    }
    for($itemRow=2;$itemRow<$r;$itemRow++){if($s->getCell('C'.$itemRow)->getValue()!==null&&$s->getCell('C'.$itemRow)->getValue()!==''){$s->setCellValue('G'.$itemRow,"=ROUND(D{$itemRow}*E{$itemRow}*(1+F{$itemRow}/100),2)");$lastItem=$r-1;$s->setCellValue('H'.$itemRow,"=IF(SUM(G2:G{$lastItem})=0,0,G{$itemRow}/SUM(G2:G{$lastItem})*100)");}}
    $s->setCellValue('B'.$r,'TOTAL RAB')->setCellValue('G'.$r,$r>2?'=SUM(G2:G'.($r-1).')':0);
    $s->getStyle("A$r:H$r")->getFont()->setBold(true);
    $s->getStyle('F2:F'.$r)->getNumberFormat()->setFormatCode('0.00"%"');$s->getStyle('H2:H'.$r)->getNumberFormat()->setFormatCode('0.00"%"');
    $schedule=$book->createSheet();$schedule->setTitle('Jadwal');$schedule->fromArray(['ITEM RAB','MINGGU','MULAI','SELESAI','RENCANA ITEM %','REALISASI ITEM %','RENCANA KUM. ITEM %','REALISASI KUM. ITEM %'],null,'A1',true);$r=2;
    foreach($data['schedule']as$x){$schedule->fromArray([$labels[(int)($x['rab_id']??0)]??'Jadwal lama/tanpa item',$x['minggu_ke'],$x['tanggal_mulai'],$x['tanggal_selesai'],(float)$x['bobot_rencana'],(float)$x['bobot_realisasi'],(float)$x['rencana_kumulatif'],(float)$x['realisasi_kumulatif']],null,'A'.$r++,true);}
    $curve=$book->createSheet();$curve->setTitle('Kurva S');$curve->fromArray(['MINGGU','RENCANA KUMULATIF %','REALISASI KUMULATIF %'],null,'A1',true);$r=2;
    foreach($data['curve']as$x)$curve->fromArray([$x['minggu_ke'],(float)$x['rencana_kumulatif'],(float)$x['realisasi_kumulatif']],null,'A'.$r++,true);
    $book->setActiveSheetIndex(0);
    ExcelPresentationService::apply($book,$this->user,'RAB — '.($data['contract']['nomor_kontrak']??$contractId));
    $tmp=tempnam(sys_get_temp_dir(),'rab_').'.xlsx';(new Xlsx($book))->save($tmp);return$tmp;
  }

  public function importRab(int $contractId,string $filePath,array $rounding=[]):array
  {
    $this->assertCanWrite();$this->contractHeader($contractId,true);
    if(!is_file($filePath))throw new InvalidArgumentException('File RAB tidak ditemukan');
    $combined=RabImportService::parse($filePath);
    if($combined){
      $existing=$this->db->query('SELECT id,nomor,uraian FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0',[$contractId])->fetchAll();$used=[];
      foreach($combined as&$r){$matches=array_values(array_filter($existing,fn($x)=>!isset($used[$x['id']])&&(string)$x['nomor']===(string)$r['nomor']&&(string)$x['uraian']===(string)$r['uraian']));if(count($matches)===1){$r['id']=$matches[0]['id'];$used[$r['id']]=true;}}unset($r);
      $this->db->begin();try{
        foreach(['hps','penawaran','negoisasi']as$stage){$items=array_map(fn($r)=>$r+['volume'=>$r['vol_'.$stage]??null,'harga_satuan'=>$r['harga_sat_'.$stage]??null],$combined);$rounded=$rounding[$stage]??null;if($rounded!==null&&$rounded!==''&&!is_numeric($rounded))throw new InvalidArgumentException('Pembulatan impor harus angka.');$saved=$this->saveRab($contractId,$items,$stage,false,$rounded!==null&&$rounded!==''?(float)$rounded:null);
          // Reuse IDs assigned to new rows in all three stages.
          foreach($saved['items']as$i=>$row)$combined[$i]['id']=$row['id'];
        }
        foreach($rounding as$stage=>$value)if($value!==''&&$value!==null){if(!is_numeric($value))throw new InvalidArgumentException('Pembulatan impor harus angka.');$this->saveRabTotal($contractId,$stage,(float)$value);}
        $this->db->commit();return ['imported'=>count($combined),'stages'=>3,'totals'=>RabTotalService::totals($contractId)];
      }catch(Throwable$e){$this->db->rollback();throw$e;}
    }
    $book=IOFactory::load($filePath);$sheet=$book->getSheetByName('RAB')??$book->getActiveSheet();
    $rows=$sheet->toArray(null,true,false,true);$items=[];$map=[];$header=0;
    $normalize=fn($v)=>preg_replace('/[^a-z0-9]/','',strtolower(trim((string)$v)));
    foreach(array_slice($rows,0,50,true)as$index=>$row){
      $candidate=[];foreach($row as$col=>$v){$key=$normalize($v);if(in_array($key,['uraian','jenisbarangjasa','uraiankegiatan'],true))$candidate['uraian']=$col;elseif(in_array($key,['no','nomor','noitem'],true))$candidate['nomor']=$col;elseif(in_array($key,['satuan','satuanunit'],true))$candidate['satuan']=$col;elseif(in_array($key,['volume','volumenegoisasi','volumepenawaran'],true))$candidate['volume']=$col;elseif(in_array($key,['hargasatuan','hargasatuansebelumpajak'],true))$candidate['harga_satuan']=$col;elseif(in_array($key,['pajak','pajakpersen','ppn'],true))$candidate['pajak']=$col;}
      if(count(array_intersect(['uraian','satuan','volume','harga_satuan'],array_keys($candidate)))===4){$map=$candidate;$header=$index;break;}
    }
    if(!$map&&strtoupper(trim((string)$sheet->getCell('G1')->getValue()))==='SATUAN'){$map=['nomor'=>'A','uraian'=>'B','satuan'=>'G','volume'=>'F','harga_satuan'=>'J','pajak'=>'K'];$header=2;}
    if(!$map)throw new InvalidArgumentException('Header RAB tidak dikenali. Wajib ada Uraian, Satuan, Volume dan Harga Satuan.');
    foreach($rows as$index=>$row){
      if($index<=$header)continue;
      $description=trim((string)($row[$map['uraian']]??''));$number=trim((string)($row[$map['nomor']??'A']??''));
      if(preg_match('/^(TOTAL RAB|JUMLAH(?: TOTAL)?|ITEM RAB|KURVA S KONTRAK|MINGGU)$/i',$description)||in_array(strtoupper($number),['ITEM RAB','KURVA S KONTRAK','MINGGU'],true))break;
      if($description==='')continue;
      $unit=trim((string)($row[$map['satuan']]??''));$volume=$row[$map['volume']]??null;$price=$row[$map['harga_satuan']]??null;
      if($unit===''&&($volume===null||$volume===''||$volume===0)&&($price===null||$price===''||$price===0)){$items[]=['nomor'=>$number,'uraian'=>$description,'type'=>'KETERANGAN'];continue;}
      foreach(['volume'=>$volume,'harga_satuan'=>$price,'pajak'=>$row[$map['pajak']??'ZZ']??0]as$key=>$value){
        if(is_string($value)&&!is_numeric($value)){$value=str_replace(['Rp','rp',' ',"\xc2\xa0"],'',$value);if(str_contains($value,','))$value=str_replace(',','.',str_replace('.','',$value));}
        if(!is_numeric($value))throw new InvalidArgumentException("Excel baris $index: $key harus berupa angka.");
        $values[$key]=(float)$value;
      }
      if($unit===''||$values['volume']<=0||$values['harga_satuan']<=0||$values['pajak']<0||$values['pajak']>100)throw new InvalidArgumentException("Data item Excel baris $index belum lengkap atau nilainya tidak valid.");
      $items[]=['nomor'=>$number?:count($items)+1,'uraian'=>$description,'satuan'=>$unit]+$values;
    }
    if(!$items)throw new InvalidArgumentException('Tidak ada baris RAB yang dapat diimpor.');
    $existing=$this->delivery($contractId)['rab'];$used=[];
    foreach($items as &$item){
      $matches=array_values(array_filter($existing,fn($x)=>!isset($used[$x['id']])&&(string)$x['nomor']===(string)$item['nomor']));
      if(count($matches)!==1)$matches=array_values(array_filter($existing,fn($x)=>!isset($used[$x['id']])&&(string)$x['uraian']===(string)$item['uraian']));
      if(count($matches)===1){$item['id']=(int)$matches[0]['id'];$used[$item['id']]=true;if(!isset($map['pajak'])&&($item['type']??'')!=='KETERANGAN')$item['pajak']=(float)($matches[0]['pajak']??0);}
    }unset($item);
    $result=$this->saveRab($contractId,$items);$result['imported']=count($items);return$result;
  }

  public function rabPdf(int $contractId): string
  {
    $data = $this->delivery($contractId);
    $d = $data['contract'];
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user),'L');
    $pdf->SetMargins(10, 10, 10);
    PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[10,10,10,10]);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 13);
    $pdf->Cell(0, 7, 'RENCANA ANGGARAN BIAYA (RAB)', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->Cell(0, 6, 'Kontrak: ' . ($d['nomor_kontrak'] ?? '-') . ' — ' . ($d['uraian_kontrak'] ?? '-'), 0, 1, 'C');
    $html = '<br><table border="1" cellpadding="4"><tr style="font-weight:bold;background-color:#dcecff"><th width="6%">No</th><th width="38%">Uraian</th><th width="10%">Satuan</th><th width="10%">Volume</th><th width="14%">Harga Satuan</th><th width="14%">Jumlah</th><th width="8%">Bobot</th></tr>';
    $total = 0;
    foreach ($data['rab'] as $x) {
      if(($x['type']??'')==='KETERANGAN'){$html.='<tr style="font-weight:bold;background-color:#eef2f5"><td>'.htmlspecialchars((string)$x['nomor']).'</td><td>'.htmlspecialchars((string)$x['uraian']).'</td><td></td><td></td><td></td><td></td><td></td></tr>';continue;}
      $total += (float)$x['jumlah_negoisasi'];
      $html .= '<tr><td>' . htmlspecialchars((string)$x['nomor']) . '</td><td>' . htmlspecialchars((string)$x['uraian']) . '</td><td>' . htmlspecialchars((string)$x['satuan']) . '</td><td align="right">' . number_format((float)$x['vol_negoisasi'], 2, ',', '.') . '</td><td align="right">' . number_format((float)$x['harga_sat_negoisasi'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$x['jumlah_negoisasi'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$x['bobot'], 2, ',', '.') . '%</td></tr>';
    }
    $html .= '<tr style="font-weight:bold;background-color:#eef6ff"><td colspan="5" align="right">TOTAL</td><td align="right">' . number_format($total, 0, ',', '.') . '</td><td align="right">100,00%</td></tr></table>';
    $pdf->writeHTML($html, true, false, true, false, '');
    if ($data['schedule']) {
      $rabLabel = [];
      foreach ($data['rab'] as $x) $rabLabel[(int)$x['id']] = ($x['nomor'] ?? '') . ' - ' . ($x['uraian'] ?? '');
      $pdf->Ln(4);
      $pdf->SetFont('helvetica', 'B', 10);
      $pdf->Cell(0, 6, 'TIME SCHEDULE PER ITEM RAB', 0, 1);
      $pdf->SetFont('helvetica', '', 7);
      $chart = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dff5ec"><th>Item RAB</th><th>Minggu</th><th>Mulai</th><th>Selesai</th><th>Rencana Item</th><th>Realisasi Item</th><th>Kum. Rencana</th><th>Kum. Realisasi</th></tr>';
      foreach ($data['schedule'] as $x) $chart .= '<tr><td>' . htmlspecialchars($rabLabel[(int)($x['rab_id'] ?? 0)] ?? 'Jadwal lama/tanpa item') . '</td><td>' . $x['minggu_ke'] . '</td><td>' . $x['tanggal_mulai'] . '</td><td>' . $x['tanggal_selesai'] . '</td><td>' . $x['bobot_rencana'] . '%</td><td>' . $x['bobot_realisasi'] . '%</td><td>' . $x['rencana_kumulatif'] . '%</td><td>' . $x['realisasi_kumulatif'] . '%</td></tr>';
      $pdf->writeHTML($chart . '</table>', true, false, true, false, '');
      if ($data['curve']) {
        $summary = '<br><table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#eef6ff"><th>Minggu</th><th>Rencana Kumulatif Kontrak</th><th>Realisasi Kumulatif Kontrak</th></tr>';
        foreach ($data['curve'] as $x) $summary .= '<tr><td>' . $x['minggu_ke'] . '</td><td>' . $x['rencana_kumulatif'] . '%</td><td>' . $x['realisasi_kumulatif'] . '%</td></tr>';
        $pdf->writeHTML($summary . '</table>', true, false, true, false, '');
      }
    }
    return $pdf->Output('', 'S');
  }

  public function termsPdf(int $contractId, string $type): string
  {
    $type = strtoupper($type);
    if (!in_array($type, ['SSKK', 'SSUK'], true)) throw new InvalidArgumentException('Jenis syarat kontrak tidak valid');
    $data = $this->delivery($contractId);
    $d = $data['contract'];
    $d['print_settings']=ContractPrintSettingsService::get($contractId);
    ProcurementMiniCompetitionTermsService::variant($d);
    $master = $this->db->query('SELECT id,kode,nama,orientasi FROM master_dokumen_pengadaan_neo WHERE kode=? AND aktif=1 AND is_deleted=0 ORDER BY id DESC LIMIT 1', [$type])->fetch() ?: [];
    $sections = $master ? $this->db->query('SELECT kode_bagian,judul,urutan,isi_template isi FROM master_dokumen_pengadaan_bagian_neo WHERE master_id=? AND is_deleted=0 ORDER BY urutan,id', [(int)$master['id']])->fetchAll() : [];
    $document = [
      'kode_dokumen' => $type,
      'judul' => $type === 'SSKK' ? 'Syarat-Syarat Khusus Kontrak' : 'Syarat-Syarat Umum SPK',
      'nomor_dokumen' => $d['nomor_kontrak'] ?? null,
      'tanggal_dokumen' => $d['tanggal_kontrak'] ?? date('Y-m-d'),
      'orientasi' => $master['orientasi'] ?? 'P',
      'sections' => $sections,
    ];
    return (new ProcurementFixedPdfService($this->user))->render($document, $d, PageSetupService::current($this->user));
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user),'P');
    $pdf->SetMargins(18, 15, 18);
    $pdf->SetAutoPageBreak(true, 18);
    PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[18,15,18,18]);
    $pdf->AddPage();
    OfficialLetterheadPdfService::draw($pdf,$this->user);
    $pdf->SetFont('helvetica', 'B', 13);
    $title = $type === 'SSKK' ? 'SYARAT-SYARAT KHUSUS KONTRAK (SSKK)' : 'SYARAT-SYARAT UMUM KONTRAK (SSUK)';
    $pdf->MultiCell(0, 7, $title, 0, 'C');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->MultiCell(0, 6, 'Nomor Kontrak: ' . ($d['nomor_kontrak'] ?? '-') . ' | Pekerjaan: ' . ($d['uraian_kontrak'] ?? '-'), 0, 'C');
    $pdf->Ln(4);
    $special = [['Para Pihak', 'PPK ' . ($d['nama_ppk'] ?? '-') . ' dan Penyedia ' . ($d['nama_penyedia'] ?? '-') . '.'], ['Ruang Lingkup', 'Seluruh uraian pekerjaan, spesifikasi, volume, RAB, gambar, dan keluaran yang menjadi bagian kontrak.'], ['Nilai Kontrak', 'Rp ' . number_format((float)($d['nilai_kontrak'] ?? 0), 0, ',', '.') . ' termasuk pajak dan biaya yang sah.'], ['Jangka Waktu', ($d['tanggal_mulai'] ?? '-') . ' sampai ' . ($d['tanggal_selesai'] ?? '-') . ' (' . ($d['waktu_pelaksanaan'] ?? '-') . ' hari kalender).'], ['Pembayaran', 'Pembayaran dilakukan berdasarkan prestasi pekerjaan yang telah diverifikasi, dokumen bukti lengkap, dan tidak melampaui nilai kontrak.'], ['Pelaporan', 'Penyedia menyerahkan laporan kemajuan, realisasi fisik/keuangan, foto, Kurva S, dan dokumen mutu sesuai jadwal.'], ['Serah Terima', 'PHO/BAST dilakukan setelah pekerjaan dinyatakan selesai; FHO dilakukan setelah masa pemeliharaan berakhir.'], ['Jaminan dan Denda', 'Jenis, nilai, masa berlaku jaminan, denda keterlambatan, serta retensi mengikuti data kontrak dan peraturan pengadaan yang berlaku.'], ['Perubahan Kontrak', 'Adendum hanya dapat dilakukan secara tertulis oleh para pihak dengan alasan, nilai, waktu, dan ruang lingkup yang dapat dipertanggungjawabkan.']];
    $general = [['Definisi dan Penafsiran', 'Istilah dalam kontrak dibaca bersama surat perjanjian, spesifikasi, gambar, daftar kuantitas/RAB, jadwal, dan dokumen pemilihan.'], ['Urutan Dokumen', 'Apabila terdapat pertentangan, dokumen berlaku menurut urutan yang ditetapkan dalam kontrak dan adendum terakhir.'], ['Hak dan Kewajiban', 'Para pihak wajib bertindak profesional, beritikad baik, menjaga integritas, dan memenuhi seluruh kewajiban hukum.'], ['Pelaksanaan dan Pengendalian', 'Penyedia melaksanakan pekerjaan sesuai mutu, volume, keselamatan, jadwal, serta instruksi tertulis PPK.'], ['Personel, Peralatan, dan Subkontrak', 'Personel/peralatan utama harus tersedia; penggantian dan subkontrak memerlukan persetujuan sesuai ketentuan.'], ['Pemeriksaan dan Pengujian', 'PPK/pengawas dapat memeriksa bahan, hasil pekerjaan, dokumen mutu, dan meminta perbaikan atas ketidaksesuaian.'], ['Pembayaran dan Pajak', 'Pembayaran dilakukan atas prestasi terverifikasi setelah pajak, denda, pengembalian, dan kewajiban lainnya diperhitungkan.'], ['Keadaan Kahar', 'Pihak terdampak wajib memberi pemberitahuan dan bukti; akibat terhadap waktu/biaya ditetapkan melalui evaluasi dan adendum.'], ['Penghentian dan Pemutusan', 'Kontrak dapat dihentikan atau diputus berdasarkan alasan dan prosedur dalam peraturan pengadaan serta kontrak.'], ['Penyelesaian Perselisihan', 'Perselisihan diselesaikan bertahap melalui musyawarah, mediasi/konsiliasi, arbitrase, atau pengadilan sesuai pilihan dalam SSKK.'], ['Larangan Korupsi dan Benturan Kepentingan', 'Para pihak dilarang melakukan korupsi, kolusi, nepotisme, gratifikasi, pemalsuan, dan benturan kepentingan.'], ['Audit dan Penyimpanan Dokumen', 'Dokumen kontrak dan transaksi wajib tersedia untuk pemeriksaan APIP/BPK serta disimpan sesuai retensi arsip.']];
    $clauses = $type === 'SSKK' ? $special : $general;
    $html = '<table border="1" cellpadding="5"><tr style="font-weight:bold;background-color:#dcecff"><th width="8%">No</th><th width="27%">Ketentuan</th><th width="65%">Isi</th></tr>';
    foreach ($clauses as $i => [$name, $body]) $html .= '<tr><td>' . ($i + 1) . '</td><td><b>' . htmlspecialchars($name) . '</b></td><td>' . htmlspecialchars($body) . '</td></tr>';
    $pdf->writeHTML($html . '</table>', true, false, true, false, '');
    $pdf->Ln(8);
    $pdf->writeHTML('<table><tr><td width="50%" align="center">PPK<br><br><br><b>' . htmlspecialchars((string)($d['nama_ppk'] ?? '-')) . '</b></td><td width="50%" align="center">Penyedia<br><br><br><b>' . htmlspecialchars((string)($d['nama_penyedia'] ?? '-')) . '</b></td></tr></table>', true, false, true, false, '');
    return $pdf->Output('', 'S');
  }

  public function uploadDocument(int $contractId, array $meta, array $file): array
  {
    $this->assertCanWrite();
    $header = $this->contractHeader($contractId,true);
    $types = ['KONTRAK', 'SPK', 'SPMK', 'SSKK', 'SSUK', 'RAB', 'JADWAL', 'KURVA_S', 'GAMBAR', 'BAST', 'PHO', 'FHO', 'ADENDUM', 'JAMINAN', 'LAPORAN', 'LAINNYA'];
    $type = strtoupper((string)($meta['jenis_dokumen'] ?? ''));
    if (!in_array($type, $types, true)) throw new InvalidArgumentException('Jenis dokumen kontrak tidak valid');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('File dokumen belum dipilih atau gagal diunggah');
    if (($file['size'] ?? 0) > 25 * 1024 * 1024) throw new InvalidArgumentException('Ukuran file maksimal 25 MB');
    $allowed = ['application/pdf', 'image/jpeg', 'image/png', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel.sheet.macroEnabled.12', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $allowed, true)) throw new InvalidArgumentException('Format file harus PDF, JPG, PNG, XLSX, XLSM, DOCX, atau ZIP');
    $safeScope = preg_replace('/[^A-Za-z0-9._-]/', '_', ($header['kd_wilayah'] ?? 'wilayah') . '-' . ($header['kd_opd'] ?? 'opd'));
    $relative = 'storage/uploads/' . $safeScope . '/' . $header['tahun'] . '/kontrak/' . $contractId . '/' . strtolower($type);
    $directory = dirname(__DIR__, 2) . '/' . $relative;
    if (!is_dir($directory) && !mkdir($directory, 0775, true)) throw new RuntimeException('Folder dokumen kontrak tidak dapat dibuat');
    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $stored = date('YmdHis') . '-' . bin2hex(random_bytes(5)) . ($extension ? '.' . $extension : '');
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $stored)) throw new RuntimeException('File gagal dipindahkan ke penyimpanan kontrak');
    $version = (int)($this->db->query('SELECT COALESCE(MAX(versi),0)+1 versi FROM kontrak_dokumen_neo WHERE kontrak_id=? AND jenis_dokumen=?', [$contractId, $type])->fetch()['versi'] ?? 1);
    $id = $this->db->insert('kontrak_dokumen_neo', ['kontrak_id' => $contractId, 'jenis_dokumen' => $type, 'nomor_dokumen' => $meta['nomor_dokumen'] ?? null, 'tanggal_dokumen' => $meta['tanggal_dokumen'] ?? null, 'judul' => trim((string)($meta['judul'] ?? $type)), 'nama_file_asli' => basename((string)$file['name']), 'path_file' => $relative . '/' . $stored, 'mime_type' => $mime, 'ukuran' => (int)$file['size'], 'versi' => $version, 'keterangan' => $meta['keterangan'] ?? null, 'kd_wilayah' => $header['kd_wilayah'], 'kd_opd' => $header['kd_opd'], 'tahun' => $header['tahun'], 'username_insert' => $this->user['username'] ?? 'system']);
    return ['id' => $id, 'versi' => $version, 'path' => $relative . '/' . $stored];
  }

  public function document(int $id): array
  {
    [$w, $o, $y] = $this->scope();
    $sql = 'SELECT d.* FROM kontrak_dokumen_neo d JOIN kontrak_neo k ON k.id=d.kontrak_id WHERE d.id=? AND d.is_deleted=0 AND k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0';
    $p = [$id, $w, $y];
    if ($o && $o !== '0') {
      $sql .= ' AND k.kd_opd=?';
      $p[] = $o;
    }
    $row = $this->db->query($sql . ' LIMIT 1', $p)->fetch();
    if (!$row) throw new RuntimeException('Dokumen tidak ditemukan');
    $this->contractHeader((int)$row['kontrak_id']);
    return $row;
  }

  public function deleteDocument(int $id): array
  {
    $this->assertCanWrite();
    $document = $this->document($id);
    $this->contractHeader((int)$document['kontrak_id'],true);
    $root = realpath(dirname(__DIR__, 2) . '/storage/uploads');
    $path = realpath(dirname(__DIR__, 2) . '/' . ltrim((string)$document['path_file'], '/'));
    if (!$root || !$path || ($path !== $root && !str_starts_with($path, $root . DIRECTORY_SEPARATOR)))
      throw new RuntimeException('Lokasi fisik dokumen tidak aman atau tidak ditemukan');
    if (!is_file($path) || !unlink($path))
      throw new RuntimeException('File fisik dokumen tidak dapat dihapus');
    $this->db->update('kontrak_dokumen_neo', [
      'is_deleted' => 1,
      'tgl_update' => date('Y-m-d H:i:s'),
      'username_update' => $this->user['username'] ?? 'system'
    ], 'WHERE id=?', [$id]);
    return ['id' => $id, 'physical_file_deleted' => true];
  }

  public function contractItems(int $contractId): array
  {
    $this->contractHeader($contractId);
    return $this->db->query('SELECT id,kontrak_id,tahap,anggaran_id,pengesahan_anggaran_id,kd_sub_keg,kd_akun,uraian,pagu,nilai_kontrak FROM kontrak_item_neo WHERE kontrak_id=? AND is_deleted=0 ORDER BY kd_sub_keg,kd_akun,uraian', [$contractId])->fetchAll();
  }

  public function saveContractItems(int $contractId, array $items): array
  {
    $this->assertCanWrite();
    $header = $this->contractHeader($contractId,true);
    if (!$items) throw new InvalidArgumentException('Pilih minimal satu uraian DPA/DPPA untuk kontrak');
    $seen = [];
    $validated = [];
    $totalPagu = 0.0;
    $totalContract = 0.0;
    foreach ($items as $index => $item) {
      $stage = ($item['tahap'] ?? '') === 'dppa' ? 'dppa' : 'dpa';
      $budgetId = (int)($item['anggaran_id'] ?? 0);
      $value = (float)($item['nilai_kontrak'] ?? 0);
      $key = $stage . ':' . $budgetId;
      if (!$budgetId || isset($seen[$key])) throw new InvalidArgumentException('Uraian kontrak ke-' . ($index + 1) . ' tidak valid atau dipilih dua kali');
      if ($value <= 0) throw new InvalidArgumentException('Nilai kontrak uraian ke-' . ($index + 1) . ' harus lebih besar dari nol');
      $seen[$key] = true;
      $table = $stage === 'dppa' ? 'dppa_neo' : 'dpa_neo';
      $params = [$budgetId, $header['kd_wilayah'], $header['tahun']];
      $opdSql = '';
      if (($header['kd_opd'] ?? '') && $header['kd_opd'] !== '0') {
        $opdSql = ' AND kd_opd=?';
        $params[] = $header['kd_opd'];
      }
      $budget = $this->db->query("SELECT id,kd_sub_keg,kd_akun,uraian,jumlah FROM $table WHERE id=? AND kd_wilayah=? AND tahun=?$opdSql AND setujui=1 AND kunci=1 AND is_deleted=0 LIMIT 1", $params)->fetch();
      $snapshot=BudgetApprovalService::assertBudget($header,$stage,$budgetId,(int)($item['pengesahan_anggaran_id']??$header['pengesahan_anggaran_id']??0));
      if($snapshot)$budget=$snapshot;
      if (!$budget) throw new InvalidArgumentException('Uraian kontrak ke-' . ($index + 1) . ' tidak ditemukan atau DPA/DPPA belum disetujui dan dikunci');
      ContractAccessService::assert($this->user,array_replace($header,['kd_sub_keg'=>$budget['kd_sub_keg']]),'dapat_input');
      $used = (float)($this->db->query('SELECT COALESCE(SUM(ci.nilai_kontrak),0) total FROM kontrak_item_neo ci JOIN kontrak_neo k ON k.id=ci.kontrak_id AND k.is_deleted=0 AND '.ContractAddendumEffectiveService::RESERVED.' WHERE ci.tahap=? AND ci.anggaran_id=? AND ci.kontrak_id<>? AND ci.is_deleted=0', [$stage, $budgetId, $contractId])->fetch()['total'] ?? 0);
      $available = (float)$budget['jumlah'] - $used;
      if ($value > $available) throw new InvalidArgumentException('Nilai kontrak untuk ' . $budget['kd_sub_keg'] . ' / ' . $budget['uraian'] . ' melebihi pagu tersedia Rp ' . number_format($available, 0, ',', '.'));
      $validated[] = ['pengesahan_anggaran_id'=>$snapshot['pengesahan_anggaran_id']??null,'tahap' => $stage, 'anggaran_id' => $budgetId, 'kd_sub_keg' => $budget['kd_sub_keg'], 'kd_akun' => $budget['kd_akun'], 'uraian' => $budget['uraian'], 'pagu' => (float)$budget['jumlah'], 'nilai_kontrak' => $value];
      $totalPagu += (float)$budget['jumlah'];
      $totalContract += $value;
    }
    $this->db->begin();
    try {
      (new ContractAddendumEffectiveService($this->db))->assertOriginalEditable($contractId);
      $this->db->query('DELETE FROM kontrak_item_neo WHERE kontrak_id=?', [$contractId]);
      foreach ($validated as $row) {
        $this->db->insert('kontrak_item_neo', array_merge($row, ['kontrak_id' => $contractId, 'kd_wilayah' => $header['kd_wilayah'], 'kd_opd' => $header['kd_opd'], 'tahun' => $header['tahun'], 'username_insert' => $this->user['username'] ?? 'system', 'is_deleted' => 0]));
      }
      $first = $validated[0];
      $form = ProcurementDocumentService::recommendForm((string)($header['cara_pengadaan'] ?? 'PENYEDIA'), (string)($header['jenis_pengadaan'] ?? 'BARANG'), (string)($header['metode_pemilihan'] ?? ''), $totalContract, $header['tipe_swakelola'] ?? null);
      $this->db->update('kontrak_neo', ['tahap' => $first['tahap'], 'anggaran_id' => $first['anggaran_id'], 'kd_sub_keg' => $first['kd_sub_keg'], 'total_anggaran' => $totalPagu, 'nilai_kontrak' => $totalContract, 'bentuk_kontrak' => $form, 'tgl_update' => date('Y-m-d H:i:s'), 'username_update' => $this->user['username'] ?? 'system'], 'WHERE id=?', [$contractId]);
      $this->db->commit();
    } catch (Throwable $e) {
      $this->db->rollback();
      throw $e;
    }
    return ['items' => $validated, 'total_anggaran' => $totalPagu, 'nilai_kontrak' => $totalContract];
  }

  private function contractHeader(int $id, bool $write=false, bool $lock=false): array
  {
    [$w, $o, $y] = $this->scope();
    $sql = 'SELECT * FROM kontrak_neo WHERE id=? AND kd_wilayah=? AND tahun=? AND is_deleted=0';
    $params = [$id, $w, $y];
    if ($o && $o !== '0') {
      $sql .= ' AND kd_opd=?';
      $params[] = $o;
    }
    $row = $this->db->query($sql . ' LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), $params)->fetch();
    if (!$row) throw new RuntimeException('Kontrak tidak ditemukan atau bukan dalam lingkup pengguna');
    ContractAccessService::assert($this->user,$row,$write?'dapat_input':'dapat_lihat');
    return ContractOfficialService::resolve($row);
  }

  public function contractPdf(int $id): string
  {
    $this->contractHeader($id);
    [$w, $o, $y] = $this->scope();
    $sql = "SELECT k.*,r.nama_perusahaan,r.alamat,r.npwp,r.direktur FROM kontrak_neo k LEFT JOIN rekanan_neo r ON r.id=k.rekanan_id WHERE k.id=? AND k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0";
    $params = [$id, $w, $y];
    if ($o && $o !== '0') {
      $sql .= ' AND k.kd_opd=?';
      $params[] = $o;
    }
    $d = $this->db->query($sql, $params)->fetch();
    if (!$d) throw new RuntimeException('Kontrak tidak ditemukan');
    $d=ContractOfficialService::resolve($d);
    if(ProcurementContractFormService::recommend($d)==='SURAT_PERJANJIAN'){
      $documents=new ProcurementDocumentService($this->user);
      $saved=$this->db->query("SELECT id FROM dokumen_pengadaan_neo WHERE kontrak_id=? AND kode_dokumen='SURAT_PERJANJIAN' AND is_deleted=0 ORDER BY id DESC LIMIT 1",[$id])->fetch();
      if($saved)return $documents->pdf((int)$saved['id']);
      $d=$documents->templates($id)['contract'];
    }
    if(ProcurementDocumentFormatService::supports('SPK_KONSULTANSI_KONSTRUKSI',$d))$d=(new ProcurementDocumentService($this->user))->templates($id)['contract'];
    if(($d['cara_pengadaan']??'')==='SWAKELOLA')return (new ProcurementDocumentService($this->user))->swakelolaContractPdf($id);
    return (new ProcurementFixedPdfService($this->user))->directContract($d,PageSetupService::current($this->user));
    $d['nomor_spk'] = $d['nomor_kontrak'];
    $d['tanggal_spk'] = $d['tanggal_kontrak'];
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user),'P');
    $pdf->SetMargins(18, 15, 18);
    PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[18,15,18,15]);
    $pdf->AddPage();
    OfficialLetterheadPdfService::draw($pdf,$this->user);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 8, 'SURAT PERJANJIAN / KONTRAK', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'Nomor: ' . ($d['nomor_kontrak'] ?? '-'), 0, 1, 'C');
    $pdf->Ln(5);
    $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $items = $this->contractItems($id);
    $itemHtml = '<table border="1" cellpadding="4"><tr style="font-weight:bold;background-color:#e8f1fb"><th width="17%">Sub Kegiatan</th><th width="16%">Kode Belanja</th><th width="37%">Uraian</th><th width="15%">Pagu</th><th width="15%">Nilai Kontrak</th></tr>';
    foreach ($items as $item) $itemHtml .= '<tr><td>' . $e($item['kd_sub_keg']) . '</td><td>' . $e($item['kd_akun']) . '</td><td>' . $e($item['uraian']) . '</td><td align="right">' . number_format((float)$item['pagu'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$item['nilai_kontrak'], 0, ',', '.') . '</td></tr>';
    $itemHtml .= '</table>';
    $html = '<table cellpadding="5"><tr><td width="32%"><b>Pekerjaan</b></td><td width="68%">' . $e($d['uraian_kontrak']) . '</td></tr><tr><td><b>Nilai Kontrak</b></td><td>Rp ' . number_format((float)$d['nilai_kontrak'], 2, ',', '.') . '</td></tr><tr><td><b>SPK</b></td><td>' . $e($d['nomor_spk']) . ' tanggal ' . $e($d['tanggal_spk']) . '</td></tr><tr><td><b>SPMK</b></td><td>' . $e($d['nomor_spmk']) . ' tanggal ' . $e($d['tanggal_spmk']) . '</td></tr><tr><td><b>Pelaksanaan</b></td><td>' . $e($d['tanggal_mulai']) . ' s.d. ' . $e($d['tanggal_selesai']) . ' (' . $e($d['waktu_pelaksanaan']) . ' hari)</td></tr><tr><td><b>PPK</b></td><td>' . $e($d['nama_ppk']) . '</td></tr><tr><td><b>Penyedia</b></td><td>' . $e($d['nama_perusahaan'] ?: $d['nama_penyedia']) . '<br>' . $e($d['alamat']) . '<br>NPWP ' . $e($d['npwp']) . '<br>Direktur ' . $e($d['direktur']) . '</td></tr></table><h4>Rincian Uraian Kontrak</h4>' . $itemHtml . '<br><p>Para pihak sepakat melaksanakan pekerjaan tersebut sesuai ruang lingkup, nilai, jadwal, spesifikasi, serta ketentuan peraturan perundang-undangan yang berlaku.</p>';
    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Ln(15);
    $pdf->writeHTML('<table><tr><td width="50%" align="center">Pejabat Pembuat Komitmen<br><br><br><br><b>' . $e($d['nama_ppk']) . '</b></td><td width="50%" align="center">Penyedia<br><br><br><br><b>' . $e($d['direktur']) . '</b></td></tr></table>', true, false, true, false, '');
    return $pdf->Output('', 'S');
  }

  public function reportRows(): array
  {
    [$w, $o, $y] = $this->scope();
    $sql = "SELECT k.*,COALESCE(r.nama_perusahaan,k.nama_penyedia) penyedia,COALESCE(SUM(dr.jumlah),0) realisasi,COALESCE(MAX(dr.progress_fisik),0) progress_fisik FROM kontrak_neo k LEFT JOIN rekanan_neo r ON r.id=k.rekanan_id LEFT JOIN daftar_realisasi_neo dr ON dr.kontrak_id=k.id AND dr.is_deleted=0 WHERE k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0";
    $params = [$w, $y];
    if ($o && $o !== '0') {
      $sql .= ' AND k.kd_opd=?';
      $params[] = $o;
    }
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user);$sql.=$accessSql;array_push($params,...$accessParams);
    return ContractListReportService::enrich($this->db->query($sql . ' GROUP BY k.id ORDER BY k.nomor_kontrak', $params)->fetchAll(),$this->db);
  }

  public function reportPdf(): string
  {
    $rows = $this->reportRows();
    [,, $y] = $this->scope();
    $summary = $this->summary();
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user),'L');
    $pdf->SetMargins(8, 10, 8);
    PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[8,10,8,10]);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 13);
    $pdf->Cell(0, 7, 'LAPORAN KONTRAK DAN REALISASI TAHUN ' . $y, 0, 1, 'C');
    $monthly = $summary['monthly'];
    $max = max(max($monthly), 1);
    $baseY = 48;
    $startX = 18;
    $barWidth = 15;
    $gap = 6;
    $pdf->SetFont('helvetica', '', 6);
    $pdf->SetFillColor(33, 133, 208);
    $pdf->Line($startX, $baseY, $startX + 12 * ($barWidth + $gap), $baseY);
    foreach ($monthly as $i => $value) {
      $height = ((float)$value / $max) * 23;
      $x = $startX + $i * ($barWidth + $gap);
      $pdf->Rect($x, $baseY - $height, $barWidth, $height, 'F');
      $pdf->Text($x + 2, $baseY + 1, (string)($i + 1));
      if ($value > 0) $pdf->Text($x, $baseY - $height - 4, number_format((float)$value / 1000000, 1, ',', '.') . ' jt');
    }
    $pdf->SetY(56);
    $pdf->SetFont('helvetica', '', 7);
    $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#e8f1fb"><th width="4%">No</th><th width="12%">Kontrak</th><th width="22%">Pekerjaan</th><th width="14%">Penyedia</th><th width="12%">Anggaran</th><th width="12%">Kontrak</th><th width="12%">Realisasi</th><th width="6%">Fisik</th><th width="6%">Deviasi</th></tr>';
    foreach ($rows as $i => $r) {
      $dev = (float)$r['nilai_kontrak'] - (float)$r['realisasi'];
      $html .= '<tr><td>' . ($i + 1) . '</td><td>' . htmlspecialchars((string)$r['nomor_kontrak']) . '</td><td>' . htmlspecialchars((string)$r['uraian_kontrak']) . '</td><td>' . htmlspecialchars((string)$r['penyedia']) . '</td><td align="right">' . number_format((float)$r['total_anggaran'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$r['nilai_kontrak'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$r['realisasi'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$r['progress_fisik'], 2, ',', '.') . '%</td><td align="right">' . number_format($dev, 0, ',', '.') . '</td></tr>';
    }
    if (!$rows) $html .= '<tr><td colspan="9" align="center">Tidak ada data</td></tr>';
    $pdf->writeHTML($html . '</table>', true, false, true, false, '');
    ContractListReportService::appendPdf($pdf,$rows);
    return $pdf->Output('', 'S');
  }

  public function reportExcel(): string
  {
    $rows = $this->reportRows();
    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Kontrak dan Realisasi');
    $headers = ['NO', 'TAHAP', 'SUB KEGIATAN', 'NOMOR KONTRAK', 'PEKERJAAN', 'PENYEDIA', 'ANGGARAN', 'NILAI KONTRAK', 'REALISASI', 'PROGRESS FISIK', 'DEVIASI'];
    $sheet->fromArray($headers, null, 'A1',true);
    $row = 2;
    foreach ($rows as $i => $r) {
      $sheet->fromArray([$i + 1, $r['tahap'], $r['kd_sub_keg'], $r['nomor_kontrak'], $r['uraian_kontrak'], $r['penyedia'], (float)$r['total_anggaran'], (float)$r['nilai_kontrak'], (float)$r['realisasi'], (float)$r['progress_fisik'], (float)$r['nilai_kontrak'] - (float)$r['realisasi']], null, 'A' . $row++,true);
    }
    $sheet->getStyle('A1:K1')->getFont()->setBold(true);
    $sheet->getStyle('G2:K' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
    foreach (range('A', 'K') as $c) $sheet->getColumnDimension($c)->setAutoSize(true);
    if ($rows) {
      $labels = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Kontrak dan Realisasi'!\$H\$1", null, 1), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Kontrak dan Realisasi'!\$I\$1", null, 1)];
      $cats = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'Kontrak dan Realisasi'!\$D\$2:\$D\$" . ($row - 1), null, count($rows))];
      $vals = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Kontrak dan Realisasi'!\$H\$2:\$H\$" . ($row - 1), null, count($rows)), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'Kontrak dan Realisasi'!\$I\$2:\$I\$" . ($row - 1), null, count($rows))];
      $series = new DataSeries(DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, range(0, count($vals) - 1), $labels, $cats, $vals);
      $chart = new Chart('realisasi', new Title('Nilai Kontrak vs Realisasi'), new Legend(Legend::POSITION_RIGHT), new PlotArea(null, [$series]));
      $chart->setTopLeftPosition('M2');
      $chart->setBottomRightPosition('U18');
      $sheet->addChart($chart);
    }
    PageSetupService::applyExcel($sheet,PageSetupService::current($this->user),'L');
    ContractListReportService::addSheet($book,$rows,$this->user);
    ExcelPresentationService::apply($book,$this->user);
    $tmp = tempnam(sys_get_temp_dir(), 'phase4_') . '.xlsx';
    (new Xlsx($book))->setIncludeCharts(true)->save($tmp);
    return $tmp;
  }

  public function financialRows(): array
  {
    [$w, $o, $y] = $this->scope();
    $sql = "SELECT dr.id,dr.kontrak_id,dr.tanggal,dr.periode,dr.nomor_bukti,k.nomor_kontrak,k.nilai_kontrak,k.kd_sub_keg,dr.kd_akun,COALESCE(dr.uraian_progress,dr.ket_uraian_paket) uraian,dr.vol,dr.jumlah,dr.progress_fisik,dr.progress_keuangan,COALESCE(r.nama_perusahaan,k.nama_penyedia) penyedia FROM daftar_realisasi_neo dr JOIN kontrak_neo k ON k.id=dr.kontrak_id LEFT JOIN rekanan_neo r ON r.id=k.rekanan_id LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun WHERE dr.is_deleted=0 AND COALESCE(t.jenis_transaksi,'')<>'GU' AND k.is_deleted=0 AND k.kd_wilayah=? AND k.tahun=?";
    $p = [$w, $y];
    if ($o && $o !== '0') {
      $sql .= ' AND k.kd_opd=?';
      $p[] = $o;
    }
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user);$sql.=$accessSql;array_push($p,...$accessParams);
    return $this->db->query($sql . ' ORDER BY dr.tanggal,dr.id', $p)->fetchAll();
  }

  public function lraRows(): array
  {
    [$w, $o, $y] = $this->scope();
    $budget = $this->approvedLraBudgetRows($w, $o, $y);
    if (!$budget) return [];
    $scope = 'k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0 AND dr.is_deleted=0 AND t.status_verifikasi="TERVERIFIKASI" AND dr.nilai_lra>0 AND EXISTS (SELECT 1 FROM realisasi_dokumen_neo f WHERE CONVERT(f.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND f.kontrak_id=dr.kontrak_id AND f.is_deleted=0)';
    $params = [$w, $y];
    if ($o && $o !== '0') {
      $scope .= ' AND k.kd_opd=?';
      $params[] = $o;
    }
    [$accessSql,$accessParams]=ContractAccessService::condition($this->user);$scope.=$accessSql;array_push($params,...$accessParams);
    $actualRows = $this->db->query(
      "SELECT dr.kd_sub_keg,dr.kd_akun,dr.nilai_lra,t.jenis_transaksi,t.status_verifikasi,t.nomor_sp2d,t.tanggal_sp2d,t.nomor_sp2d_sumber,t.nomor_spj,t.tanggal_pengesahan_spj,t.nomor_up_tu
       FROM daftar_realisasi_neo dr
       JOIN kontrak_neo k ON k.id=dr.kontrak_id
       JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci AND t.tahun=dr.tahun
       WHERE $scope",
      $params
    )->fetchAll();
    $actual = [];
    foreach ($actualRows as $row) {
      if (!RealisasiKeuanganService::lraEligible($row, $y)) continue;
      $key = $row['kd_sub_keg'] . '|' . $row['kd_akun'];
      $actual[$key] ??= ['kd_sub_keg' => $row['kd_sub_keg'], 'kd_akun' => $row['kd_akun'], 'realisasi' => 0.0];
      $actual[$key]['realisasi'] += (float)$row['nilai_lra'];
    }
    $grouped = [];
    foreach ($budget as $row) {
      $key = $row['kd_sub_keg'] . '|' . $row['kd_akun'];
      $grouped[$key] = ['kd_sub_keg' => $row['kd_sub_keg'], 'kd_akun' => $row['kd_akun'], 'pagu' => (float)$row['pagu'], 'realisasi' => 0.0];
    }
    foreach ($actual as $key => $row) {
      $grouped[$key] ??= ['kd_sub_keg' => $row['kd_sub_keg'], 'kd_akun' => $row['kd_akun'], 'pagu' => 0.0, 'realisasi' => 0.0];
      $grouped[$key]['realisasi'] = (float)$row['realisasi'];
    }
    foreach ($grouped as &$row) {
      $row['sisa'] = $row['pagu'] - $row['realisasi'];
      $row['persen'] = $row['pagu'] > 0 ? $row['realisasi'] / $row['pagu'] * 100 : 0;
    }
    unset($row);
    return array_values($grouped);
  }

  public function lraBudgetPublished(): bool
  {
    [$w, $o, $y] = $this->scope();
    return $this->approvedLraBudgetRows($w, $o, $y) !== [];
  }

  private function approvedLraBudgetRows(string $region, string $opd, int $year): array
  {
    if ($this->lraBudgetRowsCache !== null) return $this->lraBudgetRowsCache;
    $params = [$region, $year];
    $opdFilter = '';
    if ($opd !== '' && $opd !== '0') {
      $opdFilter = ' AND kd_opd=?';
      $params[] = $opd;
    }
    $approvals = $this->db->query(
      'SELECT * FROM anggaran_pengesahan_neo WHERE kd_wilayah=? AND tahun=? AND status="DISAHKAN" AND tanggal<=CURDATE()' . $opdFilter . ' ORDER BY kd_opd,tanggal,id',
      $params
    )->fetchAll();
    if (!$approvals) return $this->lraBudgetRowsCache = [];

    $byOpd = [];
    foreach ($approvals as $approval) $byOpd[(string)$approval['kd_opd']][] = $approval;
    $selectedIds = [];
    $asOf = date('Y-m-d');
    foreach ($byOpd as $rows) {
      $latest = BudgetApprovalService::latest($rows, $asOf);
      if ($latest) $selectedIds[] = (int)$latest['id'];
    }
    if (!$selectedIds) return $this->lraBudgetRowsCache = [];

    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
    return $this->lraBudgetRowsCache = $this->db->query(
      "SELECT s.kd_sub_keg,s.kd_akun,SUM(s.pagu) pagu
       FROM anggaran_pengesahan_rincian_neo s
       WHERE s.pengesahan_id IN ($placeholders)
       GROUP BY s.kd_sub_keg,s.kd_akun",
      $selectedIds
    )->fetchAll();
  }

  private function accountLevelSummary(array $rows,string $amountField='jumlah'): array
  {
    $totals=[];$codes=[];
    foreach($rows as $row){
      $code=trim((string)($row['kd_akun']??''));if($code==='')continue;
      $parts=array_values(array_filter(explode('.',$code),static fn($v)=>$v!==''));$prefix='';
      foreach($parts as $part){$prefix=$prefix===''?$part:$prefix.'.'.$part;$totals[$prefix]=($totals[$prefix]??0)+(float)($row[$amountField]??0);$codes[$prefix]=true;}
    }
    if(!$codes)return[];$list=array_keys($codes);$holders=implode(',',array_fill(0,count($list),'?'));$names=[];
    foreach($this->db->query("SELECT kode,uraian FROM akun_neo WHERE kode IN ($holders) AND is_deleted=0",$list)->fetchAll() as $row)$names[(string)$row['kode']]=(string)$row['uraian'];
    uksort($totals,'strnatcmp');$out=[];foreach($totals as $code=>$amount)$out[]=['kode'=>$code,'uraian'=>$names[$code]??('Rekening '.$code),'jumlah'=>$amount];return$out;
  }

  public function monthlyFinancialRows(): array
  {
    $details = $this->financialRows();
    $months = [];
    for ($month = 1; $month <= 12; $month++) $months[$month] = ['bulan' => $month, 'realisasi' => 0.0, 'fisik_total' => 0.0, 'keuangan_total' => 0.0, 'transaksi' => 0];
    foreach ($details as $row) {
      $month = (int)($row['periode'] ?: date('n', strtotime($row['tanggal'])));
      if ($month < 1 || $month > 12) continue;
      $months[$month]['realisasi'] += (float)$row['jumlah'];
      $months[$month]['fisik_total'] += (float)$row['progress_fisik'];
      $months[$month]['keuangan_total'] += (float)$row['progress_keuangan'];
      $months[$month]['transaksi']++;
    }
    foreach ($months as &$row) {
      $count = max(1, $row['transaksi']);
      $row['fisik'] = $row['fisik_total'] / $count;
      $row['keuangan'] = $row['keuangan_total'] / $count;
      unset($row['fisik_total'], $row['keuangan_total']);
    }
    unset($row);
    return array_values($months);
  }

  private function physicalReportCategory(string $account): string
  {
    if (str_starts_with($account, '5.1.01')) return 'pegawai';
    if (str_starts_with($account, '5.1.02')) return 'barang_jasa';
    if (str_starts_with($account, '5.2')) return 'modal';
    return 'lainnya';
  }

  private function physicalReportBudgetRows(): array
  {
    [$w, $o, $year] = $this->scope();
    $opdSql = $o && $o !== '0' ? ' AND b.kd_opd=?' : '';
    $params = [$w, $year];
    if ($opdSql) $params[] = $o;
    [$accessSql, $accessParams] = ContractAccessService::condition($this->user, 'b');
    $opdSql .= $accessSql;
    array_push($params, ...$accessParams);

    $dppaCount = $this->db->query(
      "SELECT COUNT(*) jumlah FROM dppa_neo b WHERE b.kd_wilayah=? AND b.tahun=? AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0$opdSql",
      $params
    )->fetch();
    $table = (int)($dppaCount['jumlah'] ?? 0) > 0 ? 'dppa_neo' : 'dpa_neo';
    $rows = $this->db->query(
      "SELECT b.kd_sub_keg,b.kd_akun,MAX(COALESCE(ak.uraian,NULLIF(b.uraian,''),b.kd_akun)) uraian,
              MAX(COALESCE(ak.uraian,b.kd_akun)) uraian_rekening,SUM(b.jumlah) pagu
       FROM `$table` b
       LEFT JOIN akun_neo ak ON ak.kode=b.kd_akun AND ak.is_deleted=0
       WHERE b.kd_wilayah=? AND b.tahun=? AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0$opdSql
       GROUP BY b.kd_sub_keg,b.kd_akun ORDER BY b.kd_sub_keg,b.kd_akun",
      $params
    )->fetchAll();
    foreach ($rows as &$row) {
      $row['pagu'] = (float)$row['pagu'];
      $row['kategori'] = $this->physicalReportCategory((string)$row['kd_akun']);
      $row['realisasi'] = 0.0;
      $row['fisik'] = null;
    }
    unset($row);
    return $rows;
  }

  private function physicalFinancialReportData(int $month): array
  {
    if ($month < 1 || $month > 12) throw new InvalidArgumentException('Bulan laporan harus antara 1 dan 12.');
    [$w, $o, $year] = $this->scope();
    $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $budgetRows = $this->physicalReportBudgetRows();
    $grouped = [];
    foreach ($budgetRows as $row) {
      $key = $row['kd_sub_keg'] . '|' . $row['kd_akun'];
      $grouped[$key] = $row;
    }

    $transactions = $this->financialRows();
    $actualMonthly = array_fill(1, 12, 0.0);
    $actualByDetail = [];
    $actualCumulativeByDetail = [];
    $actualProgress = [];
    $progressRows = [];
    foreach ($transactions as $row) {
      $date = (string)($row['tanggal'] ?? '');
      $period = (int)($row['periode'] ?? 0);
      if ($period < 1 || $period > 12) $period = (int)date('n', strtotime($date));
      if ($period < 1 || $period > 12) continue;
      $amount = (float)$row['jumlah'];
      $actualMonthly[$period] += $amount;
      $key = (string)$row['kd_sub_keg'] . '|' . (string)$row['kd_akun'];
      if ($period <= $month) $actualCumulativeByDetail[$key] = ($actualCumulativeByDetail[$key] ?? 0.0) + $amount;
      if (!isset($grouped[$key])) {
        $grouped[$key] = [
          'kd_sub_keg' => (string)$row['kd_sub_keg'],
          'kd_akun' => (string)$row['kd_akun'],
          'uraian' => (string)($row['uraian'] ?: $row['kd_akun']),
          'uraian_rekening' => (string)$row['kd_akun'],
          'pagu' => 0.0,
          'kategori' => $this->physicalReportCategory((string)$row['kd_akun']),
          'realisasi' => 0.0,
          'fisik' => null,
        ];
      }
      if ($period === $month) {
        $actualByDetail[$key] = ($actualByDetail[$key] ?? 0.0) + $amount;
        $progressRows[$key][] = (float)$row['progress_fisik'];
      }
      $contractId = (int)$row['kontrak_id'];
      $actualProgress[$contractId]['nilai_kontrak'] = (float)$row['nilai_kontrak'];
      $actualProgress[$contractId]['rows'][$period][] = [
        'id' => (int)$row['id'],
        'tanggal' => $date,
        'fisik' => (float)$row['progress_fisik'],
      ];
    }

    foreach ($grouped as $key => &$row) {
      $row['realisasi'] = (float)($actualByDetail[$key] ?? 0.0);
      $row['realisasi_kumulatif'] = (float)($actualCumulativeByDetail[$key] ?? 0.0);
      $row['persen'] = (float)$row['pagu'] > 0 ? $row['realisasi'] / (float)$row['pagu'] * 100 : 0.0;
      if (!empty($progressRows[$key])) $row['fisik'] = array_sum($progressRows[$key]) / count($progressRows[$key]);
    }
    unset($row);

    $logical = 'dpa';
    if ($budgetRows) {
      $dppaOpdSql = $o && $o !== '0' ? ' AND b.kd_opd=?' : '';
      $dppaParams = [$w, $year];
      if ($dppaOpdSql) $dppaParams[] = $o;
      [$dppaAccessSql, $dppaAccessParams] = ContractAccessService::condition($this->user, 'b');
      $dppaOpdSql .= $dppaAccessSql;
      array_push($dppaParams, ...$dppaAccessParams);
      $dppaCount = $this->db->query(
        "SELECT COUNT(*) jumlah FROM dppa_neo b WHERE b.kd_wilayah=? AND b.tahun=? AND b.setujui=1 AND b.kunci=1 AND b.is_deleted=0$dppaOpdSql",
        $dppaParams
      )->fetch();
      if ((int)($dppaCount['jumlah'] ?? 0) > 0) $logical = 'dppa';
    }
    $planOpdSql = $o && $o !== '0' ? ' AND p.kd_opd=?' : '';
    $planParams = [$logical, $w, $year];
    if ($planOpdSql) $planParams[] = $o;
    [$planAccessSql, $planAccessParams] = ContractAccessService::condition($this->user, 'p');
    $planOpdSql .= $planAccessSql;
    array_push($planParams, ...$planAccessParams);
    $plans = $this->db->query(
      "SELECT p.bulan,SUM(p.nilai) nilai,COUNT(*) jumlah FROM rencana_rekening_anggaran_neo p
       WHERE p.dokumen=? AND p.kd_wilayah=? AND p.tahun=? AND p.jenis='belanja' AND p.is_deleted=0$planOpdSql
       GROUP BY p.bulan ORDER BY p.bulan",
      $planParams
    )->fetchAll();
    $plannedMonthly = array_fill(1, 12, 0.0);
    foreach ($plans as $plan) $plannedMonthly[(int)$plan['bulan']] = (float)$plan['nilai'];
    $hasFinancialPlan = count($plans) > 0;

    $scheduleOpdSql = $o && $o !== '0' ? ' AND k.kd_opd=?' : '';
    $scheduleParams = [$w, $year];
    if ($scheduleOpdSql) $scheduleParams[] = $o;
    [$scheduleAccessSql, $scheduleAccessParams] = ContractAccessService::condition($this->user, 'k');
    $scheduleOpdSql .= $scheduleAccessSql;
    array_push($scheduleParams, ...$scheduleAccessParams);
    $scheduleRows = $this->db->query(
      "SELECT k.id kontrak_id,k.nilai_kontrak,r.id rab_id,COALESCE(r.bobot_addendum,r.bobot) bobot,j.tanggal_selesai,j.rencana_kumulatif
       FROM kontrak_neo k
       LEFT JOIN kontrak_addendum_berlaku_neo a ON a.kontrak_id=k.id
       JOIN rab_paket_neo r ON r.kontrak_id=k.id AND r.is_deleted=0
           AND (a.kontrak_id IS NULL OR r.urutan_addendum IS NOT NULL)
       LEFT JOIN kontrak_jadwal_neo j ON j.kontrak_id=k.id AND j.rab_id=r.id AND j.is_deleted=0
       WHERE k.kd_wilayah=? AND k.tahun=? AND k.is_deleted=0
         AND EXISTS (SELECT 1 FROM kontrak_jadwal_neo j0 WHERE j0.kontrak_id=k.id AND j0.is_deleted=0)$scheduleOpdSql
       ORDER BY j.tanggal_selesai,j.id",
      $scheduleParams
    )->fetchAll();
    $scheduleByContract = [];
    foreach ($scheduleRows as $row) {
      $scheduleByContract[(int)$row['kontrak_id']]['nilai_kontrak'] = (float)$row['nilai_kontrak'];
      $scheduleByContract[(int)$row['kontrak_id']]['items'][(int)$row['rab_id']]['bobot'] = (float)$row['bobot'];
      $scheduleByContract[(int)$row['kontrak_id']]['items'][(int)$row['rab_id']]['rows'][] = $row;
    }

    $months = [];
    $actualToDate = 0.0;
    $plannedToDate = 0.0;
    $knownActualProgress = [];
    for ($m = 1; $m <= 12; $m++) {
      $actualToDate += $actualMonthly[$m];
      $plannedToDate += $plannedMonthly[$m];
      $monthEnd = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $m)));
      $physicalPlanNumerator = 0.0;
      $physicalPlanWeight = 0.0;
      foreach ($scheduleByContract as $contract) {
        $totalWeight = 0.0;
        $weightedProgress = 0.0;
        foreach ($contract['items'] as $item) {
          $weight = (float)$item['bobot'];
          if ($weight <= 0) continue;
          $latest = null;
          foreach ($item['rows'] as $scheduleRow) {
            if ((string)$scheduleRow['tanggal_selesai'] <= $monthEnd) {
              $latest = $scheduleRow;
            }
          }
          $totalWeight += $weight;
          if ($latest) $weightedProgress += $weight * (float)$latest['rencana_kumulatif'] / 100;
        }
        if ($totalWeight > 0) {
          $physicalPlanNumerator += (float)$contract['nilai_kontrak'] * $weightedProgress / $totalWeight;
          $physicalPlanWeight += (float)$contract['nilai_kontrak'];
        }
      }
      $targetPhysical = $physicalPlanWeight > 0 ? $physicalPlanNumerator / $physicalPlanWeight * 100 : null;

      foreach ($actualProgress as $contractId => $contract) {
        $rows = $contract['rows'][$m] ?? [];
        if ($rows) {
          usort($rows, static fn(array $a, array $b): int => ($a['tanggal'] <=> $b['tanggal']) ?: ($a['id'] <=> $b['id']));
          $latest = end($rows);
          $knownActualProgress[$contractId] = (float)$latest['fisik'];
        }
      }
      $physicalActualNumerator = 0.0;
      $physicalActualWeight = 0.0;
      foreach ($knownActualProgress as $contractId => $progress) {
        $weight = (float)($actualProgress[$contractId]['nilai_kontrak'] ?? 0);
        $physicalActualNumerator += $weight * $progress;
        $physicalActualWeight += $weight;
      }
      $actualPhysical = $physicalActualWeight > 0 ? $physicalActualNumerator / $physicalActualWeight : null;
      $withinSelectedMonth = $m <= $month;
      $months[] = [
        'bulan' => $m,
        'target_keuangan' => $withinSelectedMonth && $hasFinancialPlan ? $plannedToDate : null,
        'realisasi_keuangan' => $withinSelectedMonth ? $actualToDate : null,
        'target_keuangan_persen' => $withinSelectedMonth && $hasFinancialPlan && array_sum(array_column($budgetRows, 'pagu')) > 0 ? $plannedToDate / array_sum(array_column($budgetRows, 'pagu')) * 100 : null,
        'realisasi_keuangan_persen' => $withinSelectedMonth && array_sum(array_column($budgetRows, 'pagu')) > 0 ? $actualToDate / array_sum(array_column($budgetRows, 'pagu')) * 100 : null,
        'target_fisik' => $withinSelectedMonth ? $targetPhysical : null,
        'realisasi_fisik' => $withinSelectedMonth ? $actualPhysical : null,
      ];
    }

    $categoryNames = [
      'pegawai' => 'Belanja Pegawai',
      'barang_jasa' => 'Belanja Barang dan Jasa',
      'modal' => 'Belanja Modal',
      'lainnya' => 'Belanja Lainnya',
    ];
    $categories = [];
    foreach ($categoryNames as $key => $name) {
      $categories[$key] = ['kategori' => $name, 'pagu' => 0.0, 'realisasi' => 0.0, 'realisasi_kumulatif' => 0.0, 'persen' => 0.0];
    }
    foreach ($grouped as $row) {
      $category = $row['kategori'];
      $categories[$category]['pagu'] += (float)$row['pagu'];
      $categories[$category]['realisasi'] += (float)$row['realisasi'];
      $categories[$category]['realisasi_kumulatif'] += (float)$row['realisasi_kumulatif'];
    }
    foreach ($categories as &$category) {
      $category['persen'] = $category['pagu'] > 0 ? $category['realisasi_kumulatif'] / $category['pagu'] * 100 : 0.0;
    }
    unset($category);
    $detailRows = array_values($grouped);
    usort($detailRows, static fn(array $a, array $b): int => [$a['kd_sub_keg'], $a['kd_akun']] <=> [$b['kd_sub_keg'], $b['kd_akun']]);

    return [
      'tahun' => $year,
      'bulan' => $month,
      'nama_bulan' => $monthNames[$month],
      'sumber_anggaran' => $budgetRows ? strtoupper($logical) : null,
      'ada_rencana_keuangan' => $hasFinancialPlan,
      'ada_rencana_fisik' => count($scheduleRows) > 0,
      'rows' => $detailRows,
      'kategori' => array_values($categories),
      'bulan_kumulatif' => $months,
      'total_pagu' => array_sum(array_column($detailRows, 'pagu')),
      'total_realisasi_bulan' => $actualMonthly[$month],
      'total_realisasi_kumulatif' => array_sum(array_slice($actualMonthly, 0, $month, true)),
    ];
  }

  public function financialReportData(string $format, int $month = 0): array
  {
    [,, $year] = $this->scope();
    if ($format === 'realisasi') {
      $rows = $this->financialRows();
      return [
        'tahun' => $year,
        'rows' => $rows,
        'jumlah_transaksi' => count($rows),
        'total_realisasi' => array_sum(array_column($rows, 'jumlah')),
      ];
    }
    if ($format === 'fisik_keuangan') {
      return $this->physicalFinancialReportData($month ?: (int)date('n'));
    }
    throw new InvalidArgumentException('Jenis laporan realisasi tidak dikenal.');
  }

  private function physicalFinancialExcel(string $format, int $month): string
  {
    $data = $this->physicalFinancialReportData($month);
    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    if ($format === 'fisik_keuangan_detail') {
      $sheet->setTitle('Rincian Fisik Keuangan');
      $headers = ['NO', 'KODE SUB KEGIATAN', 'KODE REKENING', 'URAIAN', 'JUMLAH ANGGARAN', 'REALISASI BULAN INI', 'CAPAIAN KEUANGAN %', 'PROGRES FISIK %'];
      $sheet->mergeCells('A1:H1')->setCellValue('A1', 'RINCIAN REALISASI FISIK DAN KEUANGAN ' . strtoupper($data['nama_bulan']) . ' ' . $data['tahun']);
      $sheet->mergeCells('A2:H2')->setCellValue('A2', 'Sumber pagu: ' . ($data['sumber_anggaran'] ?? 'Dokumen anggaran disahkan belum tersedia') . ' | Dicetak ' . date('d-m-Y H:i'));
      $sheet->fromArray($headers, null, 'A4', true);
      $rowNumber = 5;
      foreach ($data['rows'] as $index => $row) {
        $sheet->fromArray([
          $index + 1,
          $row['kd_sub_keg'],
          $row['kd_akun'],
          $row['uraian'],
          (float)$row['pagu'],
          (float)$row['realisasi'],
          (float)$row['persen'],
          $row['fisik'] === null ? null : (float)$row['fisik'],
        ], null, 'A' . $rowNumber++, true);
      }
      $sheet->setCellValue('A' . $rowNumber, 'TOTAL');
      $sheet->mergeCells('A' . $rowNumber . ':D' . $rowNumber);
      $sheet->setCellValue('E' . $rowNumber, '=SUM(E5:E' . max(5, $rowNumber - 1) . ')');
      $sheet->setCellValue('F' . $rowNumber, '=SUM(F5:F' . max(5, $rowNumber - 1) . ')');
      $sheet->setCellValue('G' . $rowNumber, '=IF(E' . $rowNumber . '=0,0,F' . $rowNumber . '/E' . $rowNumber . '*100)');
      $lastColumn = 'H';
      $sheet->getStyle('E5:F' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');
      $sheet->getStyle('G5:H' . $rowNumber)->getNumberFormat()->setFormatCode('0.00"%"');
      $sheet->setAutoFilter('A4:H' . max(4, $rowNumber - 1));
    } else {
      $sheet->setTitle('Ringkasan Fisik Keuangan');
      $sheet->mergeCells('A1:E1')->setCellValue('A1', 'RINGKASAN FISIK DAN KEUANGAN S.D. ' . strtoupper($data['nama_bulan']) . ' ' . $data['tahun']);
      $sheet->mergeCells('A2:E2')->setCellValue('A2', 'Target diambil dari rencana anggaran bulanan dan jadwal kontrak. Nilai target yang tidak tersedia dibiarkan kosong.');
      $sheet->fromArray(['JENIS BELANJA', 'PAGU', 'REALISASI BULAN INI', 'REALISASI KUMULATIF', 'CAPAIAN KEUANGAN %'], null, 'A4', true);
      $rowNumber = 5;
      foreach ($data['kategori'] as $category) {
        $sheet->fromArray([
          $category['kategori'],
          (float)$category['pagu'],
          array_sum(array_map(static fn(array $row): float => $row['kategori'] === self::categoryKeyForLabel($category['kategori']) ? (float)$row['realisasi'] : 0.0, $data['rows'])),
          (float)$category['realisasi_kumulatif'],
          (float)$category['persen'],
        ], null, 'A' . $rowNumber++, true);
      }
      $sheet->setCellValue('A' . $rowNumber, 'TOTAL');
      $sheet->setCellValue('B' . $rowNumber, '=SUM(B5:B' . ($rowNumber - 1) . ')');
      $sheet->setCellValue('C' . $rowNumber, '=SUM(C5:C' . ($rowNumber - 1) . ')');
      $sheet->setCellValue('D' . $rowNumber, '=SUM(D5:D' . ($rowNumber - 1) . ')');
      $sheet->setCellValue('E' . $rowNumber, '=IF(B' . $rowNumber . '=0,0,D' . $rowNumber . '/B' . $rowNumber . '*100)');
      $sheet->fromArray(['BULAN', 'TARGET KEUANGAN KUMULATIF', 'REALISASI KEUANGAN KUMULATIF', 'TARGET KEUANGAN %', 'REALISASI KEUANGAN %', 'TARGET FISIK %', 'REALISASI FISIK %'], null, 'A11', true);
      $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      $monthRow = 12;
      foreach ($data['bulan_kumulatif'] as $monthly) {
        $sheet->fromArray([
          $monthNames[$monthly['bulan']],
          $monthly['target_keuangan'],
          $monthly['realisasi_keuangan'],
          $monthly['target_keuangan_persen'],
          $monthly['realisasi_keuangan_persen'],
          $monthly['target_fisik'],
          $monthly['realisasi_fisik'],
        ], null, 'A' . $monthRow++, true);
      }
      $lastMonthRow = $monthRow - 1;
      $financialLabels = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$sheet->getTitle()}'!\$B\$11", null, 1), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$sheet->getTitle()}'!\$C\$11", null, 1)];
      $financialValues = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'{$sheet->getTitle()}'!\$B\$12:\$B\$$lastMonthRow", null, 12), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'{$sheet->getTitle()}'!\$C\$12:\$C\$$lastMonthRow", null, 12)];
      $monthCategories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$sheet->getTitle()}'!\$A\$12:\$A\$$lastMonthRow", null, 12)];
      $financialSeries = new DataSeries(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [0, 1], $financialLabels, $monthCategories, $financialValues);
      $financialChart = new Chart('financial_cumulative_chart', new Title('Target dan Realisasi Keuangan Kumulatif'), new Legend(Legend::POSITION_BOTTOM), new PlotArea(null, [$financialSeries]));
      $financialChart->setTopLeftPosition('G3');
      $financialChart->setBottomRightPosition('O18');
      $sheet->addChart($financialChart);

      $physicalLabels = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$sheet->getTitle()}'!\$F\$11", null, 1), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$sheet->getTitle()}'!\$G\$11", null, 1)];
      $physicalValues = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'{$sheet->getTitle()}'!\$F\$12:\$F\$$lastMonthRow", null, 12), new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'{$sheet->getTitle()}'!\$G\$12:\$G\$$lastMonthRow", null, 12)];
      $physicalSeries = new DataSeries(DataSeries::TYPE_LINECHART, DataSeries::GROUPING_STANDARD, [0, 1], $physicalLabels, $monthCategories, $physicalValues);
      $physicalChart = new Chart('physical_cumulative_chart', new Title('Target dan Realisasi Fisik Kumulatif'), new Legend(Legend::POSITION_BOTTOM), new PlotArea(null, [$physicalSeries]));
      $physicalChart->setTopLeftPosition('G20');
      $physicalChart->setBottomRightPosition('O35');
      $sheet->addChart($physicalChart);
      $sheet->getStyle('B5:D' . $rowNumber)->getNumberFormat()->setFormatCode('#,##0.00');
      $sheet->getStyle('E5:E' . $rowNumber)->getNumberFormat()->setFormatCode('0.00"%"');
      $sheet->getStyle('B12:C' . $lastMonthRow)->getNumberFormat()->setFormatCode('#,##0.00');
      $sheet->getStyle('D12:G' . $lastMonthRow)->getNumberFormat()->setFormatCode('0.00"%"');
      $sheet->getStyle('A11:G11')->getFont()->setBold(true);
      $sheet->getStyle('A11:G11')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');
      $sheet->getStyle('A11:G11')->getFont()->getColor()->setARGB('FFFFFFFF');
      $sheet->getStyle('A11:G' . $lastMonthRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
      $lastColumn = 'G';
    }

    $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF174A68');
    $sheet->getStyle('A4:' . $lastColumn . '4')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A4:' . $lastColumn . '4')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');
    $sheet->getStyle('A4:' . $lastColumn . max(4, $rowNumber))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle('A' . $rowNumber . ':' . $lastColumn . $rowNumber)->getFont()->setBold(true);
    foreach (range('A', $lastColumn) as $column) $sheet->getColumnDimension($column)->setAutoSize(true);
    $sheet->freezePane($format === 'fisik_keuangan_detail' ? 'A5' : 'A12');
    PageSetupService::applyExcel($sheet, PageSetupService::current($this->user), 'L');
    ExcelPresentationService::apply($book, $this->user);
    $tmp = tempnam(sys_get_temp_dir(), 'physical_report_') . '.xlsx';
    $writer = new Xlsx($book);
    $writer->setIncludeCharts(true);
    $writer->save($tmp);
    return $tmp;
  }

  private static function categoryKeyForLabel(string $label): string
  {
    return match ($label) {
      'Belanja Pegawai' => 'pegawai',
      'Belanja Barang dan Jasa' => 'barang_jasa',
      'Belanja Modal' => 'modal',
      default => 'lainnya',
    };
  }

  public function financialExcel(string $format, int $month = 0): string
  {
    if (in_array($format, ['fisik_keuangan_detail', 'fisik_keuangan_ringkasan'], true)) {
      return $this->physicalFinancialExcel($format, $month ?: (int)date('n'));
    }
    $format = in_array($format, ['realisasi', 'spj', 'lra', 'bulanan_fisik_keuangan'], true) ? $format : 'lra';
    [,, $year] = $this->scope();
    $book = new Spreadsheet();
    $s = $book->getActiveSheet();
    $titles = ['realisasi' => 'Laporan Realisasi', 'spj' => 'SPJ Bendahara', 'lra' => 'Laporan Realisasi Anggaran', 'bulanan_fisik_keuangan' => 'Bulanan Fisik Keuangan'];
    $s->setTitle($titles[$format]);
    $headers = [];
    $dataRows = [];
    $moneyColumns = [];
    $percentColumns = [];
    if (in_array($format, ['realisasi', 'spj'], true)) {
      $headers = ['NO', 'TANGGAL', 'NOMOR BUKTI', 'NOMOR KONTRAK', 'PENYEDIA', 'URAIAN', 'KODE REKENING', 'JUMLAH'];
      foreach ($this->financialRows() as $i => $x) $dataRows[] = [$i + 1, $x['tanggal'], $x['nomor_bukti'], $x['nomor_kontrak'], $x['penyedia'], $x['uraian'], $x['kd_akun'], (float)$x['jumlah']];
      $moneyColumns = ['H'];
    } elseif ($format === 'lra') {
      $headers = ['NO', 'SUB KEGIATAN', 'KODE REKENING', 'PAGU ANGGARAN', 'REALISASI', 'SISA ANGGARAN', 'CAPAIAN %'];
      foreach ($this->lraRows() as $i => $x) $dataRows[] = [$i + 1, $x['kd_sub_keg'], $x['kd_akun'], $x['pagu'], $x['realisasi'], $x['sisa'], $x['persen']];
      $moneyColumns = ['D', 'E', 'F'];
      $percentColumns = ['G'];
    } else {
      $headers = ['NO', 'BULAN', 'JUMLAH TRANSAKSI', 'REALISASI KEUANGAN', 'PROGRES FISIK %', 'PROGRES KEUANGAN %'];
      $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      foreach ($this->monthlyFinancialRows() as $i => $x) $dataRows[] = [$i + 1, $monthNames[$x['bulan']], $x['transaksi'], $x['realisasi'], $x['fisik'], $x['keuangan']];
      $moneyColumns = ['D'];
      $percentColumns = ['E', 'F'];
    }
    $last = Coordinate::stringFromColumnIndex(count($headers));
    $s->mergeCells("A1:{$last}1")->setCellValue('A1', strtoupper($titles[$format]) . ' TAHUN ' . $year);
    $s->mergeCells("A2:{$last}2")->setCellValue('A2', 'Dicetak ' . date('d-m-Y H:i'));
    $s->fromArray($headers, null, 'A4',true);
    $row = 5;
    foreach ($dataRows as $values) $s->fromArray($values, null, 'A' . $row++,true);
    $totalRow = $row;
    $s->setCellValue('A' . $totalRow, 'TOTAL');
    $s->mergeCells('A' . $totalRow . ':C' . $totalRow);
    if (in_array($format, ['realisasi', 'spj'], true)) $s->setCellValue('H' . $totalRow, $dataRows?'=SUM(H5:H' . ($row - 1) . ')':0);
    elseif ($format === 'lra') {
      foreach (['D', 'E', 'F'] as $column) $s->setCellValue($column . $totalRow, $dataRows?'=SUM(' . $column . '5:' . $column . ($row - 1) . ')':0);
      $s->setCellValue('G' . $totalRow, "=IF(D{$totalRow}=0,0,E{$totalRow}/D{$totalRow}*100)");
    } else {
      $s->setCellValue('D' . $totalRow, '=SUM(D5:D' . ($row - 1) . ')');
    }
    if(in_array($format,['realisasi','spj','lra'],true)){
      $isRealization=in_array($format,['realisasi','spj'],true);
      $source=$isRealization?$this->financialRows():$this->lraRows();
      $summary=$this->accountLevelSummary($source,$isRealization?'jumlah':'realisasi');
      if($summary){$summaryRow=$totalRow+3;$s->setCellValue('A'.$summaryRow,'REKAP NOMOR REKENING BELANJA PER LEVEL');$s->mergeCells('A'.$summaryRow.':'.$last.$summaryRow);$s->getStyle('A'.$summaryRow.':'.$last.$summaryRow)->getFont()->setBold(true);$summaryRow++;$s->fromArray(['KODE REKENING','URAIAN','JUMLAH'],null,'A'.$summaryRow,true);$s->getStyle('A'.$summaryRow.':C'.$summaryRow)->getFont()->setBold(true);$summaryRow++;foreach($summary as $level){$s->fromArray([$level['kode'],$level['uraian'],$level['jumlah']],null,'A'.$summaryRow++,true);}$s->getStyle('C'.($totalRow+5).':C'.max($totalRow+5,$summaryRow-1))->getNumberFormat()->setFormatCode('#,##0.00');}
    }
    $s->getStyle("A1:{$last}1")->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FFFFFFFF');
    $s->getStyle("A1:{$last}1")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF174A68');
    $s->getStyle("A4:{$last}4")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
    $s->getStyle("A4:{$last}4")->getFill()->setFillType('solid')->getStartColor()->setARGB('FF2185D0');
    $s->getStyle("A4:{$last}{$totalRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $s->getStyle("A{$totalRow}:{$last}{$totalRow}")->getFont()->setBold(true);
    foreach ($moneyColumns as $column) $s->getStyle("{$column}5:{$column}{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');
    foreach ($percentColumns as $column) $s->getStyle("{$column}5:{$column}{$totalRow}")->getNumberFormat()->setFormatCode('0.00"%"');
    foreach (range('A', $last) as $column) $s->getColumnDimension($column)->setAutoSize(true);
    $s->freezePane('A5');
    $s->setAutoFilter("A4:{$last}" . max(4, $row - 1));
    if (!in_array($format, ['realisasi', 'spj'], true) && $dataRows) {
      $count = count($dataRows);
      $categoryColumn = $format === 'lra' ? 'C' : 'B';
      $valueColumns = $format === 'lra' ? ['D', 'E'] : ['E', 'F'];
      $labels = [];
      $values = [];
      foreach ($valueColumns as $column) {
        $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$s->getTitle()}'!\${$column}\$4", null, 1);
        $values[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'{$s->getTitle()}'!\${$column}\$5:\${$column}\$" . (4 + $count), null, $count);
      }
      $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'{$s->getTitle()}'!\${$categoryColumn}\$5:\${$categoryColumn}\$" . (4 + $count), null, $count)];
      $series = new DataSeries($format === 'lra' ? DataSeries::TYPE_BARCHART : DataSeries::TYPE_LINECHART, DataSeries::GROUPING_CLUSTERED, range(0, count($values) - 1), $labels, $categories, $values);
      $chart = new Chart('financial_chart', new Title($format === 'lra' ? 'Pagu vs Realisasi' : 'Progres Fisik dan Keuangan'), new Legend(Legend::POSITION_BOTTOM), new PlotArea(null, [$series]));
      $chart->setTopLeftPosition($format === 'lra' ? 'I4' : 'H4');
      $chart->setBottomRightPosition($format === 'lra' ? 'Q20' : 'P20');
      $s->addChart($chart);
    }
    PageSetupService::applyExcel($s,PageSetupService::current($this->user),'L');
    ExcelPresentationService::apply($book,$this->user);
    $tmp = tempnam(sys_get_temp_dir(), 'finance_') . '.xlsx';
    $writer = new Xlsx($book);
    $writer->setIncludeCharts(true);
    $writer->save($tmp);
    return $tmp;
  }

  private function physicalFinancialPdf(string $format, int $month): string
  {
    $data = $this->physicalFinancialReportData($month);
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user), 'L');
    $pdf->SetMargins(10, 10, 10);
    PageSetupService::applyPdf($pdf, PageSetupService::current($this->user), [10, 10, 10, 10]);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 13);
    $title = $format === 'fisik_keuangan_detail' ? 'RINCIAN REALISASI FISIK DAN KEUANGAN' : 'RINGKASAN FISIK DAN KEUANGAN';
    $pdf->Cell(0, 8, $title . ' ' . strtoupper($data['nama_bulan']) . ' ' . $data['tahun'], 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 7);
    $e = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    if ($format === 'fisik_keuangan_detail') {
      $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>No</th><th>Sub Kegiatan</th><th>Rekening</th><th>Uraian</th><th>Pagu</th><th>Realisasi Bulan Ini</th><th>Keuangan %</th><th>Fisik %</th></tr>';
      $pagu = $actual = 0.0;
      foreach ($data['rows'] as $index => $row) {
        $pagu += (float)$row['pagu'];
        $actual += (float)$row['realisasi'];
        $physical = $row['fisik'] === null ? '-' : number_format((float)$row['fisik'], 2, ',', '.') . '%';
        $html .= '<tr><td>' . ($index + 1) . '</td><td>' . $e($row['kd_sub_keg']) . '</td><td>' . $e($row['kd_akun']) . '</td><td>' . $e($row['uraian']) . '</td><td align="right">' . number_format((float)$row['pagu'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$row['realisasi'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$row['persen'], 2, ',', '.') . '%</td><td align="right">' . $physical . '</td></tr>';
      }
      $html .= '<tr style="font-weight:bold"><td colspan="4" align="right">TOTAL</td><td align="right">' . number_format($pagu, 0, ',', '.') . '</td><td align="right">' . number_format($actual, 0, ',', '.') . '</td><td align="right">' . number_format($pagu > 0 ? $actual / $pagu * 100 : 0, 2, ',', '.') . '%</td><td align="right">-</td></tr></table>';
      $pdf->writeHTML($html, true, false, true, false, '');
      return $pdf->Output('', 'S');
    }

    $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>Jenis Belanja</th><th>Pagu</th><th>Realisasi Bulan Ini</th><th>Realisasi Kumulatif</th><th>Capaian Keuangan</th></tr>';
    foreach ($data['kategori'] as $category) {
      $monthActual = 0.0;
      foreach ($data['rows'] as $row) if ($row['kategori'] === self::categoryKeyForLabel($category['kategori'])) $monthActual += (float)$row['realisasi'];
      $html .= '<tr><td>' . $e($category['kategori']) . '</td><td align="right">' . number_format((float)$category['pagu'], 0, ',', '.') . '</td><td align="right">' . number_format($monthActual, 0, ',', '.') . '</td><td align="right">' . number_format((float)$category['realisasi_kumulatif'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$category['persen'], 2, ',', '.') . '%</td></tr>';
    }
    $html .= '<tr style="font-weight:bold"><td>TOTAL</td><td align="right">' . number_format((float)$data['total_pagu'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$data['total_realisasi_bulan'], 0, ',', '.') . '</td><td align="right">' . number_format((float)$data['total_realisasi_kumulatif'], 0, ',', '.') . '</td><td align="right">' . number_format($data['total_pagu'] > 0 ? $data['total_realisasi_kumulatif'] / $data['total_pagu'] * 100 : 0, 2, ',', '.') . '%</td></tr></table>';
    $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $html .= '<br><table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>Bulan</th><th>Target Keuangan Kumulatif</th><th>Realisasi Keuangan Kumulatif</th><th>Target Fisik Kumulatif</th><th>Realisasi Fisik Kumulatif</th></tr>';
    foreach ($data['bulan_kumulatif'] as $monthly) {
      $formatValue = static fn($value, $percent = false) => $value === null ? '-' : number_format((float)$value, $percent ? 2 : 0, ',', '.') . ($percent ? '%' : '');
      $html .= '<tr><td>' . $monthNames[$monthly['bulan']] . '</td><td align="right">' . $formatValue($monthly['target_keuangan']) . '</td><td align="right">' . $formatValue($monthly['realisasi_keuangan']) . '</td><td align="right">' . $formatValue($monthly['target_fisik'], true) . '</td><td align="right">' . $formatValue($monthly['realisasi_fisik'], true) . '</td></tr>';
    }
    $html .= '</table><br><i>Target fisik hanya ditampilkan jika jadwal kontrak tersedia. Target keuangan hanya ditampilkan jika rencana bulanan anggaran tersedia.</i>';
    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->AddPage();
    $drawChart = static function ($pdf, float $x, float $y, float $width, float $height, string $title, array $target, array $actual, bool $percent): void {
      $pdf->SetFont('helvetica', 'B', 10);
      $pdf->Text($x, $y, $title);
      $chartTop = $y + 8;
      $baseline = $chartTop + $height;
      $pdf->Line($x, $baseline, $x + $width, $baseline);
      $max = 1.0;
      foreach (array_merge($target, $actual) as $value) if ($value !== null) $max = max($max, (float)$value);
      $slot = $width / 12;
      for ($i = 0; $i < 12; $i++) {
        $targetValue = $target[$i] ?? null;
        $actualValue = $actual[$i] ?? null;
        $barX = $x + $i * $slot + 2;
        if ($targetValue !== null) {
          $pdf->SetFillColor(33, 133, 208);
          $pdf->Rect($barX, $baseline - ((float)$targetValue / $max * $height), 3, (float)$targetValue / $max * $height, 'F');
        }
        if ($actualValue !== null) {
          $pdf->SetFillColor(242, 113, 28);
          $pdf->Rect($barX + 4, $baseline - ((float)$actualValue / $max * $height), 3, (float)$actualValue / $max * $height, 'F');
        }
        $pdf->SetFont('helvetica', '', 6);
        $pdf->Text($barX, $baseline + 1, (string)($i + 1));
      }
      $pdf->SetFont('helvetica', '', 7);
      $pdf->Text($x, $baseline + 6, 'Biru: target | Oranye: realisasi' . ($percent ? ' (%)' : ''));
    };
    $monthlyRows = $data['bulan_kumulatif'];
    $drawChart($pdf, 12, 24, 126, 45, 'Target dan Realisasi Keuangan Kumulatif (%)', array_column($monthlyRows, 'target_keuangan_persen'), array_column($monthlyRows, 'realisasi_keuangan_persen'), true);
    $drawChart($pdf, 158, 24, 126, 45, 'Target dan Realisasi Fisik Kumulatif (%)', array_column($monthlyRows, 'target_fisik'), array_column($monthlyRows, 'realisasi_fisik'), true);
    return $pdf->Output('', 'S');
  }

  public function financialPdf(string $format, int $month = 0): string
  {
    if (in_array($format, ['fisik_keuangan_detail', 'fisik_keuangan_ringkasan'], true)) {
      return $this->physicalFinancialPdf($format, $month ?: (int)date('n'));
    }
    $format = in_array($format, ['realisasi', 'spj', 'lra', 'bulanan_fisik_keuangan'], true) ? $format : 'lra';
    [,, $year] = $this->scope();
    $title = ['realisasi' => 'LAPORAN REALISASI', 'spj' => 'FORMAT SPJ BENDAHARA', 'lra' => 'LAPORAN REALISASI ANGGARAN', 'bulanan_fisik_keuangan' => 'LAPORAN BULANAN FISIK DAN KEUANGAN'][$format];
    $pdf = PageSetupService::createPdf(PageSetupService::current($this->user),'L');
    $pdf->SetMargins(8, 10, 8);
    PageSetupService::applyPdf($pdf,PageSetupService::current($this->user),[8,10,8,10]);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 13);
    $pdf->Cell(0, 8, $title . ' TAHUN ' . $year, 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 7);
    $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    if (in_array($format, ['realisasi', 'spj'], true)) {
      $rows = $this->financialRows();
      $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>No</th><th>Tanggal</th><th>Bukti</th><th>Kontrak</th><th>Penyedia</th><th>Uraian</th><th>Rekening</th><th>Jumlah</th></tr>';
      $total = 0;
      foreach ($rows as $i => $x) {
        $total += (float)$x['jumlah'];
        $html .= '<tr><td>' . ($i + 1) . '</td><td>' . $e($x['tanggal']) . '</td><td>' . $e($x['nomor_bukti']) . '</td><td>' . $e($x['nomor_kontrak']) . '</td><td>' . $e($x['penyedia']) . '</td><td>' . $e($x['uraian']) . '</td><td>' . $e($x['kd_akun']) . '</td><td align="right">' . number_format((float)$x['jumlah'], 0, ',', '.') . '</td></tr>';
      }
      $html .= '<tr style="font-weight:bold"><td colspan="7" align="right">TOTAL</td><td align="right">' . number_format($total, 0, ',', '.') . '</td></tr></table>';
    } elseif ($format === 'lra') {
      $rows = $this->lraRows();
      $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>No</th><th>Sub Kegiatan</th><th>Rekening</th><th>Pagu</th><th>Realisasi</th><th>Sisa</th><th>Capaian</th></tr>';
      $pagu = $actual = 0;
      foreach ($rows as $i => $x) {
        $pagu += $x['pagu'];
        $actual += $x['realisasi'];
        $html .= '<tr><td>' . ($i + 1) . '</td><td>' . $e($x['kd_sub_keg']) . '</td><td>' . $e($x['kd_akun']) . '</td><td align="right">' . number_format($x['pagu'], 0, ',', '.') . '</td><td align="right">' . number_format($x['realisasi'], 0, ',', '.') . '</td><td align="right">' . number_format($x['sisa'], 0, ',', '.') . '</td><td align="right">' . number_format($x['persen'], 2, ',', '.') . '%</td></tr>';
      }
      $html .= '<tr style="font-weight:bold"><td colspan="3" align="right">TOTAL</td><td align="right">' . number_format($pagu, 0, ',', '.') . '</td><td align="right">' . number_format($actual, 0, ',', '.') . '</td><td align="right">' . number_format($pagu - $actual, 0, ',', '.') . '</td><td align="right">' . number_format($pagu > 0 ? $actual / $pagu * 100 : 0, 2, ',', '.') . '%</td></tr></table>';
    } else {
      $rows = $this->monthlyFinancialRows();
      $names = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      $html = '<table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th>No</th><th>Bulan</th><th>Transaksi</th><th>Realisasi</th><th>Fisik</th><th>Keuangan</th></tr>';
      $max = 1;
      foreach ($rows as $x) $max = max($max, $x['fisik'], $x['keuangan']);
      foreach ($rows as $i => $x) $html .= '<tr><td>' . ($i + 1) . '</td><td>' . $names[$x['bulan']] . '</td><td>' . $x['transaksi'] . '</td><td align="right">' . number_format($x['realisasi'], 0, ',', '.') . '</td><td align="right">' . number_format($x['fisik'], 2, ',', '.') . '%</td><td align="right">' . number_format($x['keuangan'], 2, ',', '.') . '%</td></tr>';
      $html .= '</table>';
      $pdf->writeHTML($html, true, false, true, false, '');
      $baseY = $pdf->GetY() + 32;
      $startX = 22;
      $pdf->SetFont('helvetica', '', 6);
      foreach ($rows as $i => $x) {
        $xPos = $startX + $i * 20;
        $fh = $x['fisik'] / $max * 25;
        $kh = $x['keuangan'] / $max * 25;
        $pdf->SetFillColor(33, 133, 208);
        $pdf->Rect($xPos, $baseY - $fh, 6, $fh, 'F');
        $pdf->SetFillColor(242, 113, 28);
        $pdf->Rect($xPos + 7, $baseY - $kh, 6, $kh, 'F');
        $pdf->Text($xPos, $baseY + 1, (string)$x['bulan']);
      }
      $pdf->Text(22, $baseY + 7, 'Biru: fisik | Oranye: keuangan');
      return $pdf->Output('', 'S');
    }
    if(in_array($format,['realisasi','spj','lra'],true)){
      $isRealization=in_array($format,['realisasi','spj'],true);
      $summary=$this->accountLevelSummary($isRealization?$this->financialRows():$this->lraRows(),$isRealization?'jumlah':'realisasi');
      if($summary){$html.='<br><b>REKAP NOMOR REKENING BELANJA PER LEVEL</b><table border="1" cellpadding="3"><tr style="font-weight:bold;background-color:#dcecff"><th width="22%">Kode Rekening</th><th width="58%">Uraian</th><th width="20%">Jumlah</th></tr>';foreach($summary as $level)$html.='<tr><td>'.$e($level['kode']).'</td><td>'.$e($level['uraian']).'</td><td width="20%" align="right">'.number_format((float)$level['jumlah'],0,',','.').'</td></tr>';$html.='</table>';}
    }
    $pdf->writeHTML($html, true, false, true, false, '');
    return $pdf->Output('', 'S');
  }
}
