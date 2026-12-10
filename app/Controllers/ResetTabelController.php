<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/../Services/JsonResponse.php';

class ResetTabelController extends Controller
{

  private function checkAuth()
  {
    if (!Auth::check()) {
      header('Location: ' . app_url('/'));
      exit;
    }
    if (!in_array($_SESSION['user']['type_user'] ?? '', ['super_admin', 'admin_wilayah'], true)) {
      http_response_code(403);
      exit('Akses ditolak.');
    }
  }

  /*
    |--------------------------------------------------------------------------
    | TABEL YANG BOLEH DIRESET
    |--------------------------------------------------------------------------
    */

  private $allowedTables = [
    'satuan_neo',
    'rekening_kegiatan',
    'rekanan_neo',
    'organisasi_neo',
    'wilayah_neo',
    'sumber_dana_neo',
    'renstra_neo',
    'misi_renstra_neo',
    'tujuan_renstra_neo',
    'sasaran_renstra_neo', // ditambahkan
    'sub_kegiatan_renstra_neo',
    'program_renstra_neo',
    'indikator_program_renstra_neo',
    'kegiatan_renstra_neo',
    'cache_schema_naskah',
    'ref_jenis_naskah',
    'trx_naskah_dinas',
    'trx_naskah_meta',
    'trx_naskah_struktur',
    'trx_nomor_counter',
  ];


  /*
    |--------------------------------------------------------------------------
    | HALAMAN RESET TABEL
    |--------------------------------------------------------------------------
    */

  public function index()
  {
    $this->checkAuth();

    $user = Auth::user();
    if ($user['type_user'] === 'admin_wilayah') {
      $this->view('reset_tabel/index', ['backupRegion' => (string)($user['kd_wilayah'] ?? '')], 'app');
      return;
    }

    $placeholders = implode(',', array_fill(0, count($this->allowedTables), '?'));
    $tables = DB::getInstance()->query(
      "SELECT TABLE_NAME,TABLE_ROWS FROM information_schema.TABLES
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME IN ($placeholders)
       ORDER BY TABLE_NAME",
      $this->allowedTables
    )->fetchAll();
    $this->view('reset_tabel/index', ['tables' => $tables], 'app');
  }

  public function reset(): void
  {
    $this->checkAuth();
    header('Content-Type: application/json;charset=UTF-8');
    if ((Auth::user()['type_user'] ?? '') !== 'super_admin') {
      echo JsonResponse::error('Reset tabel hanya tersedia untuk Super Admin.', 403);
      return;
    }

    $table = $_POST['table'] ?? null;
    if (!is_string($table) || !in_array($table, $this->allowedTables, true)) {
      echo JsonResponse::error('Tabel tidak diizinkan.', 422);
      return;
    }

    try {
      // DELETE preserves foreign-key checks and runs the row audit triggers.
      $db = DB::getInstance();
      $db->query("DELETE FROM `$table`");
      echo JsonResponse::success('Reset tabel berhasil.', ['dihapus' => $db->count()]);
    } catch (DatabaseError $error) {
      echo JsonResponse::error($error->getMessage(), $error->httpStatus);
    }
  }

  public function backup()
  {
    $this->checkAuth();
    $user = Auth::user();
    $this->downloadBackup($user['type_user'] === 'admin_wilayah' ? (string)($user['kd_wilayah'] ?? '') : null);
  }

  private function downloadBackup(?string $region): void
  {
    require_once __DIR__.'/../Services/RegionalSqlBackupService.php';
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    $file = tmpfile();
    if (!$file) {
      http_response_code(500);
      echo 'File sementara untuk backup tidak dapat dibuat.';
      return;
    }
    try {
      RegionalSqlBackupService::export($region, $file);
      $size = ftell($file);
      rewind($file);
      $prefix = $region === null ? 'backup_tabel_' : 'backup_wilayah_'.$region.'_';
      $filename = $prefix.date('Ymd_His').'.sql';
      // The front controller rewrites relative links in HTML responses.
      if (ob_get_level() > 0) ob_end_clean();
      header('Content-Type: application/sql');
      header('Content-Disposition: attachment; filename="'.$filename.'"');
      header('Cache-Control: private, no-store');
      header('Content-Length: '.$size);
      fpassthru($file);
    } catch (InvalidArgumentException $error) {
      http_response_code(403);
      echo $error->getMessage();
    } catch (Throwable $error) {
      error_log('Backup SQL gagal: '.$error->getMessage());
      http_response_code(500);
      echo 'Backup SQL gagal dibuat.';
    } finally {
      fclose($file);
    }
    exit;
  }


  public function restore(): void
  {
    $this->checkAuth();
    header('Content-Type: application/json;charset=UTF-8');
    if ((Auth::user()['type_user'] ?? '') !== 'super_admin') {
      echo JsonResponse::error('Pemulihan database hanya tersedia untuk administrator.', 403);
      return;
    }
    echo JsonResponse::error('Pulihkan cadangan SQL ke database kosong melalui prosedur administrasi basis data.', 409);
  }
}
