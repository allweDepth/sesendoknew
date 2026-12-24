<?php

require_once __DIR__ . '/../../vendor/tecnickcom/tcpdf/tcpdf.php';
require_once __DIR__ . '/PdfTemplateService.php';
require_once __DIR__ . '/PageSetupService.php';
require_once __DIR__ . '/TataNaskahPdfRenderer.php';
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/OfficialLetterheadPdfService.php';

class PdfService
{
  private DB $db;

  public function __construct()
  {
    $this->db = DB::getInstance(); // koneksi DB
  }

  public function generate(string $tbl, int $id): string
  {
    // =====================================================
    // ROUTING PER TABEL
    // =====================================================
    switch ($tbl) {

      case 'trx_naskah_dinas':
        return $this->generateTataNaskah($id); // khusus

      default:
        return $this->generateGeneric($tbl, $id); // default
    }
  }

  // =====================================================
  // GENERIC (SEMUA TABEL)
  // =====================================================
  private function generateGeneric(string $tbl, int $id): string
  {
    $data = $this->db->query(
      "SELECT * FROM {$tbl} WHERE id = ?",
      [$id]
    )->fetch(); // ambil data

    if (!$data) {
      throw new Exception("Data tidak ditemukan");
    }

    $setup=PageSetupService::current();
    $pdf = PageSetupService::createPdf($setup,'P');
    PageSetupService::applyPdf($pdf,$setup,[15,15,15,15]);
    $pdf->AddPage();
    $pdf->SetFont($setup['font'], '', $setup['font_size']);

    foreach ($data as $key => $val) {

      $pdf->SetFont($setup['font'], 'B', $setup['font_size']);
      $pdf->Cell(50, 6, strtoupper($key), 0, 0);

      $pdf->SetFont($setup['font'], '', $setup['font_size']);
      $pdf->MultiCell(0, 6, ': ' . $val, 0, 1);
    }

    return $pdf->Output('', 'S'); // return string
  }

  // =====================================================
  // KHUSUS TATA NASKAH (TEMPLATE JSON)
  // =====================================================
  private function generateTataNaskah(int $id): string
  {
    // =====================================================
    // ambil data utama
    // =====================================================
    $naskah = $this->db->query(
      "SELECT t.*,j.nama jenis_naskah,k.kode kode_keamanan,k.nama klasifikasi_keamanan FROM trx_naskah_dinas t LEFT JOIN ref_jenis_naskah j ON j.id=t.jenis_id LEFT JOIN ref_klasifikasi_keamanan k ON k.id=t.klasifikasi_id WHERE t.id = ?",
      [$id]
    )->fetch();

    // =====================================================
    // struktur_json
    // =====================================================
    $struktur = $this->db->query(
      "SELECT struktur_json FROM trx_naskah_struktur WHERE naskah_id = ?",
      [$id]
    )->fetch();

    // =====================================================
    // schema_json
    // =====================================================
    $jenis = $this->db->query(
      "SELECT r.schema_json 
             FROM ref_jenis_naskah r
             JOIN trx_naskah_dinas t ON t.jenis_id = r.id
             WHERE t.id = ?",
      [$id]
    )->fetch();

    if (!$naskah || !$struktur || !$jenis) {
      throw new Exception("Data tidak lengkap");
    }

    $strukturData = json_decode($struktur['struktur_json'], true); // isi
    $schemaData   = json_decode($jenis['schema_json'], true); // template
    if (!is_array($strukturData)) throw new RuntimeException('Struktur naskah tidak valid');
    if (isset($schemaData['sections'])) $schemaData = $schemaData['sections'];
    $isDecision=TataNaskahFormatService::isDecision($naskah);
    if(!$isDecision){
      $schemaData=TataNaskahFormatService::withStoredFields(
        TataNaskahFormatService::schema((int)$naskah['jenis_id'],is_array($schemaData)?$schemaData:[]),$strukturData
      );
    }
    if (empty($strukturData['tempat_ditetapkan'])) {
      $wilayah=$this->db->query('SELECT uraian FROM wilayah_neo WHERE kode=? AND is_deleted=0 LIMIT 1',[$naskah['kd_wilayah']])->fetch();
      $strukturData['tempat_ditetapkan']=$wilayah['uraian']??'';
    }
    if(!empty($strukturData['penandatangan']) && ctype_digit((string)$strukturData['penandatangan'])){
      $pegawai=$this->db->query('SELECT nama,gelar_depan,gelar,nip,jabatan,golongan,ruang FROM db_asn_pemda_neo WHERE id=?',[(int)$strukturData['penandatangan']])->fetch();
      if($pegawai){
        $nama=trim(trim((string)($pegawai['gelar_depan']??'')).' '.trim((string)($pegawai['nama']??'')));
        if(trim((string)($pegawai['gelar']??''))!=='')$nama.=($nama!==''?', ':'').trim((string)$pegawai['gelar']);
        $strukturData['nama_penandatangan']=$nama;
        $strukturData['jabatan_penandatangan']=$strukturData['jbt_pemberi_tgs']??$pegawai['jabatan']??'';
        $strukturData['pangkat_penandatangan']=$strukturData['pangkat_pemberi_tgs']??trim(implode('/',array_filter([$pegawai['golongan']??null,$pegawai['ruang']??null])));
        if(!$isDecision){
          $masterRank=TataNaskahFormatService::rank('',(string)($pegawai['golongan']??''),(string)($pegawai['ruang']??''));
          $strukturData['pangkat_penandatangan']=$masterRank!==''?$masterRank:TataNaskahFormatService::rank((string)($strukturData['pangkat_pemberi_tgs']??''));
        }
        $strukturData['nip_penandatangan']=$pegawai['nip']??'';
      }
    }

    $strukturData = TataNaskahFormatService::personalNames($strukturData);

    // =====================================================
    // FALLBACK TEMPLATE
    // =====================================================
    if (!$schemaData) {
      $schemaData = $this->fallbackSchema($strukturData);
    }

    // =====================================================
    // INIT PDF
    // =====================================================
    $setup=PageSetupService::current();
    if(!$isDecision){
      // Permendagri 1/2023 Pasal 32(2), 34(2). SK retains its existing setup.
      $setup['font']='arial_tata_naskah';$setup['font_size']=12;
      $setup['margin_left']=max(30,$setup['margin_left']);$setup['margin_right']=max(20,$setup['margin_right']);
      $setup['margin_bottom']=max(25,$setup['margin_bottom']);$setup['margin_top']=max(20,$setup['margin_top']);
    }
    $layout=TataNaskahFormatService::profile((int)$naskah['jenis_id'])['layout']??'';
    if(!$isDecision&&$layout==='regulation')$setup['font']='bookmanoldstyle';
    $pdf = PageSetupService::createPdf($setup,!$isDecision&&$layout==='training'?'L':'P');
    if(!$isDecision&&$layout==='regulation')foreach([''=>'bookmanoldstyle','B'=>'bookmanoldstyleb','I'=>'bookmanoldstylei','BI'=>'bookmanoldstylebi'] as $style=>$file)$pdf->AddFont('bookmanoldstyle',$style,__DIR__.'/../../resources/fonts/tata_naskah/'.$file.'.php');
    $pdf->SetCreator('seSendok Tata Naskah');
    $pdf->SetTitle(($naskah['jenis_naskah'] ?? 'Naskah Dinas').' '.$naskah['nomor']);
    $pdf->SetMargins(25, 18, 20);
    $pdf->SetAutoPageBreak(true, 22);
    PageSetupService::applyPdf($pdf,$setup,[25,18,20,22]);
    $pdf->setPrintHeader(!empty($setup['header_enabled']));
    $pdf->setPrintFooter(!empty($setup['footer_enabled']));
    $pdf->AddPage();

    // =====================================================
    // RENDER TEMPLATE
    // =====================================================
    $letterheadUser=$_SESSION['user']??[];
    foreach(['kd_wilayah','kd_opd','tahun'] as $field)if(isset($naskah[$field]))$letterheadUser[$field]=$naskah[$field];
    $logo=OfficialLetterheadPdfService::regionalLogoPath($letterheadUser);
    $tpl = new PdfTemplateService($setup);
    if($isDecision)$tpl->renderOfficial($pdf, $naskah, $schemaData, $strukturData, $logo);
    else (new TataNaskahPdfRenderer())->render($pdf,$naskah,$schemaData,$strukturData,$setup,$logo);

    return $pdf->Output('', 'S');
  }

  /**
   * Susun schema minimum dari struktur tersimpan ketika jenis naskah lama belum
   * memiliki schema_json. Koleksi paragraf tidak boleh diratakan menjadi string:
   * type, alignment, style, dan format per baris dibutuhkan renderer PDF.
   */
  private function fallbackSchema(array $strukturData): array
  {
    $schema = [];
    foreach ($strukturData as $key => $value) {
      $isCollection = is_array($value)
        && ($value === [] || array_is_list($value))
        && ($value === [] || is_array($value[0] ?? null));

      $schema[] = [
        'field' => (string)$key,
        'label' => strtoupper((string)$key),
        'type' => $isCollection ? 'editable_table' : 'text',
        'columns' => $isCollection && !empty($value[0])
          ? array_values(array_filter(array_keys($value[0]), fn($column) => !in_array($column, ['type','align','style','format','_id'], true)))
          : []
      ];
    }
    return $schema;
  }
}
