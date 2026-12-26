<?php
require_once __DIR__.'/ContractAddendumEffectiveService.php';
require_once __DIR__.'/BudgetApprovalService.php';
require_once __DIR__.'/ContractValueService.php';

require_once __DIR__ . '/JsonResponse.php';
require_once __DIR__ . '/CrudHistoryService.php';
require_once __DIR__ . '/FieldValidationException.php';
require_once __DIR__ . '/BudgetScheduleService.php';
require_once __DIR__ . '/ProcurementDocumentService.php';
require_once __DIR__ . '/ProcurementContractTypeService.php';
require_once __DIR__ . '/AsnHistoryService.php';
require_once __DIR__ . '/OpdMenuAccess.php';
require_once __DIR__ . '/RegionalLeadershipService.php';
require_once __DIR__ . '/PerformanceAgreementBudget.php';

/**
 * ============================================================
 * DYNAMIC TABLE SERVICE v3.0 (FULL IDENTIK + ACTION VERSION)
 * ============================================================
 *
 * PERUBAHAN:
 * ------------------------------------------------------------
 * ❌ jenis  → diganti action
 * ❌ mode   → diganti action
 * ✅ module → hanya konteks (tidak mengganggu logic lama)
 *
 * Semua fitur lama DIPERTAHANKAN 100%
 * ============================================================
 */
/**
 * ============================================================
 * DYNAMIC TABLE SERVICE v3.2 — ENTERPRISE SAFE IMPORT READY
 * ============================================================
 *
 * ARSITEKTUR UTAMA:
 * ------------------------------------------------------------
 * Class ini adalah CORE BUSINESS ENGINE seluruh sistem.
 *
 * Semua operasi CRUD, LISTING, DROPDOWN, EXPORT, IMPORT
 * melewati service ini.
 *
 * DESIGN PRINCIPLE:
 * ------------------------------------------------------------
 * 1️⃣ Profile-driven (berbasis table_profiles.php)
 * 2️⃣ Schema-aware (ambil rules dari DB langsung)
 * 3️⃣ Role-aware (authorize + scope)
 * 4️⃣ Soft-lock aware
 * 5️⃣ Time-window aware
 * 6️⃣ Hierarchy-aware
 * 7️⃣ Duplicate-aware
 * 8️⃣ Audit trail ready
 * 9️⃣ Transaction safe
 *
 * ------------------------------------------------------------
 * 🔥 IMPORT ENGINE STATUS:
 * - Strict mode (rollback jika ada error)
 * - Relation mapping (text → foreign key)
 * - Multi relation support
 * - Relation cache (no query per row)
 * - Duplicate & hierarchy validation
 * - Auto session injection
 *
 * ------------------------------------------------------------
 * TIDAK ADA LOGIC LAMA YANG DIHAPUS
 * Hanya enhancement yang ditambahkan secara isolated.
 * ============================================================
 */
require_once __DIR__ . '/DynamicTable/autoload.php';
require_once __DIR__ . '/PaguLimitService.php';
require_once __DIR__ . '/../Core/Auth.php';

use App\Services\DynamicTable\DynamicImportHelper;

use App\Services\DynamicTable\DynamicMetadataService; // //

use App\Services\DynamicTable\DynamicConfigService; // //
use App\Services\DynamicTable\DynamicSanitizer; // //
//segala macam fungsi didalamnya
use App\Services\DynamicTable\DynamicDoc;
use App\Services\DynamicTable\DynamicResolver;

class DynamicTableService
{
  private array $cacheSatuan = [];
  private DB $db;
  private array $profiles;
  private array $user;
  // ======================================================
  // 🔥 CACHE RELATION IMPORT
  // Digunakan untuk menyimpan hasil lookup relasi
  // agar tidak query database per baris Excel
  // ======================================================
  private array $relationCache = [];
  /* =========================================================
INTERNAL CACHE (ANTI DOUBLE QUERY)
========================================================= */
  private static array $columnCache = [];
  private static array $schemaCache = [];
  private ?array $pengaturanAktifCache = null;
  private ?array $periodeAktifCache = null;
  private ?string $activeProfileKey = null;
  // tambahan pemisahan class
  private $importHelper; // lazy //
  private $meta; // lazy //
  private $config; // lazy //
  private $sanitizer; // lazy //
  private $resolver; // 🔥 FIX: declare property untuk PHP 8.2+
  public function __construct()
  {
    $this->db = DB::getInstance();
    $this->profiles = require __DIR__ . '/../Config/table_profiles.php';
    $this->user = Auth::scopedUser();
  }
  private function importHelper() // //
  {
    return $this->importHelper ??= new DynamicImportHelper(); // //
  }

  private function meta() // //
  {
    return $this->meta ??= new DynamicMetadataService(); // //
  }

  private function config() // //
  {
    return $this->config ??= new DynamicConfigService($this->user); // //
  }

  private function sanitizer() // //
  {
    return $this->sanitizer ??= new DynamicSanitizer($this); // //
  }
  private function resolver()
  {
    return $this->resolver ??= new DynamicResolver(
      $this->config(),
      $this->profiles,
      fn($table) => $this->getTableColumns($table) // 🔥 inject dari service
    );
  }
  /* =========================================================
MAIN HANDLER (ENTRY POINT) — HARDENED VERSION
---------------------------------------------------------
PERUBAHAN:
- Wajib action eksplisit
- Tidak ada fallback implicit
- Validasi action lebih awal
- Tetap kompatibel dengan arsitektur lama
========================================================= */
  public function handle(array $request): string
  {
    try {

      if (empty($request['action'])) {
        return JsonResponse::error("Action wajib dikirim");
      }
      // 🔥 CLEAN REQUEST (WAJIB)
      $request = array_filter($request, function ($v) {
        return $v !== null && $v !== '';
      });
      $action = $request['action'];

      $allowedActions = ['add', 'add_json', 'edit', 'edit_json', 'delete', 'dropdown', 'export', 'list', 'import'];

      if (!in_array($action, $allowedActions)) {
        return JsonResponse::error("Action tidak valid");
      }

      $tbl = $request['tbl'] ?? null;
      $req = $request['req'] ?? null;

      if (!$tbl || !isset($this->profiles[$tbl])) {
        return JsonResponse::error("Tabel tidak terdaftar");
      }

      $this->activeProfileKey = $tbl;

      $profile = $this->profiles[$tbl];

      $table = $profile['table'];

      if ($req && isset($this->profiles[$req]) && in_array($tbl, ['pejabat_tahunan', 'pejabat_tahunan_kelola', 'penugasan_subkegiatan'], true)) {
        throw new InvalidArgumentException('Profil Pejabat Tahunan dan penugasan tidak dapat menggunakan tabel pengganti.');
      }
      if ($req === 'group_sub_kegiatan' && in_array($table, BudgetDetailAccess::TABLES, true)) {
        $table = $this->profiles['group_sub_kegiatan']['table'];
      } elseif ($req && $tbl !== 'mapping' && isset($this->profiles[$req])
          && $this->profiles[$req]['table'] !== $table) {
        throw new InvalidArgumentException('Pilihan data tidak tersedia untuk profil ini.');
      }

      return $this->executeAction($action, $tbl, $table, $profile, $request);
    } catch (\Throwable $e) {
      return JsonResponse::error(
        $this->explainThrowable($e, (string)($request['action'] ?? ''), (string)($request['tbl'] ?? '')),
        $e instanceof InvalidArgumentException ? 422 : 400,
        $e instanceof FieldValidationException ? $e->errors : []
      );
    }
  }

  private function explainThrowable(\Throwable $e, string $action, string $profileKey): string
  {
    $operation = [
      'add' => 'menambah',
      'add_json' => 'menambah',
      'edit' => 'mengubah',
      'edit_json' => 'mengubah',
      'delete' => 'menghapus',
      'list' => 'memuat',
      'dropdown' => 'memuat pilihan',
      'import' => 'mengimpor',
      'export' => 'mengekspor',
    ][$action] ?? 'memproses';
    $target = $profileKey !== '' ? " pada modul {$profileKey}" : '';

    if ($e instanceof PDOException) {
      $sqlState = (string)$e->getCode();
      $driverCode = (int)($e->errorInfo[1] ?? 0);
      if ($sqlState === '23000' || in_array($driverCode, [1062, 1451, 1452], true)) {
        if ($driverCode === 1062) {
          return "Gagal {$operation}{$target}: data dengan kode/nomor yang sama sudah tersedia.";
        }
        if ($driverCode === 1451) {
          return "Gagal {$operation}{$target}: data masih dipakai oleh data lain dan tidak boleh dihapus.";
        }
        if ($driverCode === 1452) {
          return "Gagal {$operation}{$target}: referensi induk yang dipilih tidak ditemukan atau sudah tidak aktif.";
        }
        return "Gagal {$operation}{$target}: relasi atau nilai unik database tidak terpenuhi.";
      }
      if ($sqlState === '22001' || $driverCode === 1406) {
        return "Gagal {$operation}{$target}: salah satu isian melebihi panjang maksimum kolom database.";
      }
      if ($sqlState === '22007' || in_array($driverCode, [1292, 1366], true)) {
        return "Gagal {$operation}{$target}: format tanggal, angka, atau tipe nilai tidak sesuai.";
      }
      if ($sqlState === '42S22' || $driverCode === 1054) {
        return "Gagal {$operation}{$target}: konfigurasi aplikasi merujuk kolom database yang tidak tersedia.";
      }
      if ($sqlState === '42S02' || $driverCode === 1146) {
        return "Gagal {$operation}{$target}: tabel database yang dibutuhkan belum tersedia.";
      }
      return "Gagal {$operation}{$target}: data belum dapat diproses. Hubungi administrator.";
    }

    $message = trim($e->getMessage());
    return $message !== '' ? "Gagal {$operation}{$target}: {$message}" : "Gagal {$operation}{$target} tanpa keterangan dari sistem.";
  }

  //=========================================================
  // EXECUTE ACTION (NO IMPLICIT FALLBACK)
  //---------------------------------------------------------
  //PERUBAHAN:
  //- Listing hanya via action = 'list'
  //- Tidak ada default auto listing
  //- Lebih eksplisit & SPA konsisten
  //=========================================================
  private function executeAction(string $action, string $tbl, string $table, array $profile, array $request): string
  {
    switch ($action) {

      case 'add':
        $this->authorize('add', $table);
        return $this->insert($table, $request);
      case 'add_json':
        $this->authorize('add', $table);
        return $this->insertJson($table, $request);
      case 'edit':
        $mode = $request['mode'] ?? 'get'; // // 🔥 fallback aman

        if (!empty($request['id_row']) && $mode === 'get') {
          $this->authorize('view', $table);
          return $this->getById($table, $request['id_row']);
        }

        if (!empty($request['id_row']) && ($request['mode'] ?? '') === 'update') {
          $this->authorize('edit', $table);
            return $this->update($table, $request);
        }

        return JsonResponse::error("ID tidak ditemukan");
      case 'edit_json':
        $this->authorize('edit', $table);
        // // DEBUG GUARD
        if (empty($request['struktur_json'])) {
          return JsonResponse::error("struktur_json tidak terkirim"); // // pastikan request benar
        }
        return $this->updateJson($table, $request); // 🔥
      case 'delete':
        $this->authorize('delete', $table);
        $id = $request['id_row'] ?? null;

        if (!$id) {
          return JsonResponse::error("ID tidak valid");
        }

        return $this->delete($table, $profile, (int)$id);

      case 'dropdown':

        $tbl    = $_POST['tbl'] ?? null;
        $source = $_POST['source'] ?? null;

        $profileKey = $this->resolveProfileKey($tbl, $source);

        if (!$profileKey) {
          return JsonResponse::error("Source tidak ditemukan");
        }

        $parentValue = $_POST['parent_value'] ?? null;
        $kdAkun      = $_POST['kd_akun'] ?? null;

        return $this->loadDropdown($profileKey, $parentValue, $kdAkun);

      case 'export':
        $this->authorize('view', $table);
        $mode = $request['req'] ?? 'default';
        if (!isset($profile['modes'][$mode])) $mode = 'default';
        return $this->export($table, $profile, $request, $mode);

      case 'list':
        $this->authorize('view', $table);
        $mode = $request['req'] ?? 'default';
        if (!isset($profile['modes'][$mode])) $mode = 'default';
        return $this->listing($table, $profile, $request, $mode);

      case 'import':

        $this->authorize('add', $table);

        if (empty($_FILES['file']['tmp_name'])) {
          return JsonResponse::error("File tidak ditemukan");
        }

        $jmlHeader = $request['jml_header'] ?? 1;

        return $this->importStrict(
          $tbl,
          $_FILES['file']['tmp_name'],
          (int)$jmlHeader
        );

      default:
        return JsonResponse::error("Action tidak dikenali");
    }
  }

  private function enforceBudgetSchedule(string $table): void
  {
    BudgetScheduleService::assertOpen($this->db, $this->user, $table);
  }
  /* =========================================================
GET SINGLE ROW
========================================================= */
  private function getById(string $table, int|string $id): string
  {
    $primaryKey = $this->getPrimaryKey($table);

    if (!$this->checkAccess($table, $id)) {
      return JsonResponse::error("Data tidak ditemukan atau tidak memiliki akses");
    }

    $row = $this->db->query(
      "SELECT * FROM `$table` WHERE `$primaryKey` = ? LIMIT 1",
      [$id]
    )->fetch();

    if (!$row) {
      return JsonResponse::error("Data tidak ditemukan");
    }

    // ======================================================
    // LOAD PROFILE (1x saja)
    // ======================================================
    $profile = $this->getProfileByTable($table);

    // ======================================================
    // 🔥 WRITE RELATIONS (TIDAK DIUBAH)
    // ======================================================
    if (!empty($profile['write_relations'])) {

      foreach ($profile['write_relations'] as $relTable => $rel) {

        $fk = $rel['fk'] ?? null;
        if (!$fk) continue;

        $rows = $this->db->query(
          "SELECT * FROM `$relTable` WHERE `$fk` = ?",
          [$id]
        )->fetchAll();

        if (!$rows) continue;

        $mode = $this->detectRelationMode($relTable);

        // JSON
        if ($mode === 'json') {

          $columns = $this->getTableColumns($relTable);

          $jsonField = in_array('struktur_json', $columns)
            ? 'struktur_json'
            : (in_array('meta_json', $columns) ? 'meta_json' : null);

          if ($jsonField && !empty($rows[0][$jsonField])) {

            $json = json_decode($rows[0][$jsonField], true);

            if (is_array($json)) {

              // ==========================================
              // 🔥 HAPUS FIELD JSON ASLI (STRING)
              // ==========================================
              unset($row[$jsonField]); // //

              // ==========================================
              // 🔥 HAPUS KEY DUPLIKAT DI DALAM JSON
              // ==========================================
              unset($json[$jsonField]); // //

              // ==========================================
              // MERGE AMAN
              // ==========================================
              $row = array_merge($row, $json); // //
            }
          }

          continue;
        }

        // KV
        if ($mode === 'kv') {

          foreach ($rows as $r) {
            if (isset($r['meta_key'])) {
              $row[$r['meta_key']] = $r['meta_value'] ?? null;
            }
          }

          continue;
        }

        // TABLE
        $row[$relTable] = $rows;
      }
    }

    // ======================================================
    // 🔥 READ RELATIONS (SELECT + STATIC + CALL SUPPORT)
    // ======================================================
    if (!empty($profile['read_relations'])) {

      foreach ($profile['read_relations'] as $relTable => $rel) {

        // =====================================
        // 🔥 MODE: CALL CLASS METHOD
        // =====================================
        if (!empty($rel['call'])) {

          $className = $rel['call']['class'] ?? null;
          $method = $rel['call']['method'] ?? null;

          if (!$className || !$method) continue;
          if (!class_exists($className)) continue;

          $instance = new $className();

          $paramsCall = [];

          foreach (($rel['params'] ?? []) as $paramKey => $mainCol) {

            if (!isset($row[$mainCol])) continue;

            $paramsCall[$paramKey] = $row[$mainCol];
          }

          $result = call_user_func([$instance, $method], $paramsCall);

          $row['_read'][$relTable] = $result;

          continue;
        }

        // =====================================
        // 🔥 MODE: SQL WHERE
        // =====================================
        $whereConfig = $rel['where'] ?? null;
        if (!$whereConfig || !is_array($whereConfig)) continue;

        $whereSql = [];
        $params = [];

        foreach ($whereConfig as $relCol => $mainCol) {

          // STATIC VALUE
          if (is_array($mainCol) && isset($mainCol['value'])) {
            $whereSql[] = "`$relCol` = ?";
            $params[] = $mainCol['value'];
            continue;
          }

          // NORMAL MAPPING
          if (!isset($row[$mainCol])) continue;

          $whereSql[] = "`$relCol` = ?";
          $params[] = $row[$mainCol];
        }

        if (empty($whereSql)) continue;

        $where = "WHERE " . implode(" AND ", $whereSql);

        // =====================================
        // 🔥 FIX: SUPPORT SELECT
        // =====================================
        $select = $rel['select'] ?? '*';

        if (is_array($select)) {
          $select = implode(",", $select);
        }

        $sql = "SELECT {$select} FROM `$relTable` {$where}";

        $relData = $this->db->query(
          $sql,
          $params
        )->fetchAll();
        // ==========================================
        // 🔥 APPLY ALIAS DI READ_RELATIONS mengganti nama properties
        // ==========================================
        if (!empty($rel['alias'])) { // //

          $doc = new \App\Services\DynamicTable\DynamicDoc(); // //

          $relData = $doc->apply(
            $relData, // //
            $rel['alias'] // //
          );
        }
        // =====================================
        // ISOLASI
        // =====================================
        $row['_read'][$relTable] = $relData;
      }
    }

    // ======================================================
    // SCHEMA (OPTIONAL)
    // ======================================================
    $schema = null;

    // ==========================================
    // 🔥 FIX: ambil schema dari read_relations
    // ==========================================
    if (!empty($row['_read']['cache_schema_naskah'][0]['schema_json'])) { // //

      $schema = json_decode(
        $row['_read']['cache_schema_naskah'][0]['schema_json'],
        true
      ); // //

    } elseif (!empty($profile['schema'])) { // fallback lama //

      $schema = $profile['schema'];
    }
    if ($table === 'trx_naskah_dinas' && !empty($row['_read']['trx_naskah_struktur'][0]['struktur_json'])) {
      $row['struktur_json'] = $row['_read']['trx_naskah_struktur'][0]['struktur_json'];
      require_once __DIR__.'/TataNaskahFormatService.php';
      if(!TataNaskahFormatService::isDecision($row)){
        $payload=json_decode($row['struktur_json'],true);
        $schema=TataNaskahFormatService::withStoredFields(TataNaskahFormatService::schema((int)$row['jenis_id'],is_array($schema)?$schema:[]),is_array($payload)?$payload:[]);
      }
    }

    $row = $this->normalizeBudgetEditRow($table, $row);

    // ==========================================
    // 🔥 APPLY ALIAS SINGLE ROW
    // ==========================================
    $doc = new DynamicDoc(); // //

    $row = $doc->apply(
      [$row], // bungkus array //
      $profile['alias'] ?? []
    )[0] ?? $row;

    // ==========================================

    return JsonResponse::success(
      "Data ditemukan",
      [
        'schema' => $schema
      ],
      $row
    );
  }

  /** Memulihkan field klasifikasi yang kosong pada data anggaran legacy. */
  private function normalizeBudgetEditRow(string $table, array $row): array
  {
    $budgetTables = ['renja_neo', 'rka_neo', 'dpa_neo', 'renja_p_neo', 'rka_p_neo', 'dppa_neo'];
    if (!in_array($table, $budgetTables, true)) return $row;
    $sourceMap = ['renja_p_neo' => 'renja_neo', 'rka_p_neo' => 'rka_neo', 'dppa_neo' => 'dpa_neo'];
    if (isset($sourceMap[$table]) && !empty($row['source_id'])) {
      $source = $this->db->query("SELECT objek_belanja,jenis_kelompok,jenis_standar_harga,id_standar_harga,kelompok FROM `{$sourceMap[$table]}` WHERE id=? AND is_deleted=0 LIMIT 1", [(int)$row['source_id']])->fetch();
      if ($source) foreach (['objek_belanja', 'jenis_kelompok', 'jenis_standar_harga', 'id_standar_harga', 'kelompok'] as $field) if (($row[$field] ?? null) === null || $row[$field] === '') $row[$field] = $source[$field] ?? null;
    }
    $account = (string)($row['kd_akun'] ?? '');
    if (empty($row['objek_belanja'])) $row['objek_belanja'] = str_starts_with($account, '5.2.') ? 'belanja_modal' : (str_starts_with($account, '5.3.') ? 'belanja_tidak_terduga' : 'belanja_operasi');
    if (empty($row['jenis_kelompok'])) $row['jenis_kelompok'] = empty($row['kelompok']) ? 'non_paket' : 'pemaketan';
    if (empty($row['jenis_standar_harga']) && !empty($row['id_standar_harga'])) {
      $standard = $this->db->query('SELECT tipe FROM master_biaya WHERE id=? AND is_deleted=0 LIMIT 1', [(int)$row['id_standar_harga']])->fetch();
      $row['jenis_standar_harga'] = $standard['tipe'] ?? 'ssh';
    }
    return $row;
  }

  /* =========================================================
ROLE AUTHORIZATION (TIDAK DIUBAH)
========================================================= */
  private function authorize(string $action, string $table): void
  {
    if (in_array($action, ['add', 'edit', 'delete'], true) && $table !== 'pengaturan_neo') {
      $this->enforceBudgetSchedule($table);
    }
    OpdMenuAccess::authorizeTable($this->user, $action, $table, $this->activeProfileKey);
  }

  /* =========================================================
AUDIT TRAIL (TIDAK DIUBAH)
========================================================= */
  private function injectAudit(array $data, string $mode): array
  {
    $now  = date('Y-m-d H:i:s');
    $user = $this->user['username'] ?? 'system';

    if ($mode === 'insert') {
      $data['tgl_insert'] = $now;
      $data['username_insert'] = $user;
    }

    if ($mode === 'update') {
      $data['tgl_update'] = $now;
      $data['username_update'] = $user;
    }

    return $data;
  }

  private function normalizeAnnualOfficial(array $data): array
  {
    $employee = $this->db->query(
      "SELECT nama,nip,gelar_depan,gelar FROM db_asn_pemda_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND is_deleted=0 AND disable=0 AND COALESCE(aktif,1)=1 LIMIT 1",
      [(int)($data['pegawai_id'] ?? 0), $this->user['kd_wilayah'], $this->user['kd_opd']]
    )->fetch();
    if (!$employee) throw new InvalidArgumentException('Pegawai harus aktif dan terdaftar pada OPD serta wilayah yang sedang dikelola.');
    $start = substr((string)($data['berlaku_mulai'] ?? ''), 0, 10);
    $end = substr((string)($data['berlaku_sampai'] ?? ''), 0, 10);
    if (!$start || !$end || $end < $start) throw new InvalidArgumentException('Masa berlaku Pejabat Tahunan tidak valid.');
    if (in_array($data['jenis_pejabat'] ?? '', ['PPK','PPTK'], true) && empty($data['kd_sub_keg'])) {
      throw new InvalidArgumentException('Sub kegiatan wajib diisi untuk PPK/PPTK.');
    }
    $data['nama_pegawai'] = ContractOfficialService::employeeName($employee);
    $data['nip'] = $employee['nip'];
    return $data;
  }

  private function enforceSubActivityAssignment(string $table, array $data, string $action): void
  {
    $code = trim((string)($data['kd_sub_keg'] ?? ''));
    if (in_array($table, BudgetDetailAccess::TABLES, true)) {
      BudgetDetailAccess::assertAssignment($this->db, $this->user, $code, $action);
      return;
    }
    if (!UserSubActivityAssignments::isScoped($this->user) || $code === '') return;
    $flag = $action === 'delete' ? 'dapat_hapus' : 'dapat_input';
    if (!(new UserSubActivityAssignments($this->db))->permits($this->user, $code, $flag)) {
      throw new RuntimeException('Anda tidak memiliki izin ' . $action . ' untuk sub kegiatan ini.');
    }
  }

  private function enforceDocumentRowLock(string $table, array $data, bool $lock = false): void
  {
    $scope = UserSubActivityAssignments::userScope(array_replace($this->user, array_intersect_key(
      $data, array_flip(['kd_wilayah','kd_opd','tahun'])
    )));
    BudgetDetailAccess::assertUnlocked($this->db, $table, $scope, trim((string)($data['kd_sub_keg'] ?? '')), $lock);
  }

  private function applyChangeDocumentRules(string $table, array $oldData, array &$data): void
  {
    if (!in_array($table, ['renja_p_neo','rka_p_neo','dppa_neo'], true)) return;

    if ((int)($oldData['source_id'] ?? 0) <= 0) {
      if (($data['status_perubahan'] ?? '') === '') $data['status_perubahan'] = 'tambah';
      return;
    }

    $protected = [
      'kd_sub_keg',
      'kd_akun',
      'kel_rek',
      'objek_belanja',
      'uraian',
      'jenis_kelompok',
      'kelompok',
      'jenis_standar_harga',
      'id_standar_harga',
      'komponen',
      'spesifikasi',
      'tkdn',
      'pajak',
      'harga_satuan',
      'sat_1',
      'sat_2',
      'sat_3',
      'sat_4',
      'sat_5',
      'sumber_dana_id',
      'sumber_dana_teks'
    ];
    foreach ($protected as $field) {
      if (
        array_key_exists($field, $data) && array_key_exists($field, $oldData)
        && $data[$field] != $oldData[$field]
      ) {
        throw new RuntimeException('Baris dari dokumen sebelumnya hanya boleh diubah volumenya. Nolkan volume baris lama, lalu tambahkan komponen baru.');
      }
    }

    $volume = (float)($data['volume'] ?? $oldData['volume'] ?? 0);
    $oldVolume = (float)($oldData['volume'] ?? 0);
    if (abs($volume) < 0.000001) $data['status_perubahan'] = 'hapus';
    elseif (abs($volume - $oldVolume) >= 0.000001) $data['status_perubahan'] = 'ubah';
    else $data['status_perubahan'] = $oldData['status_perubahan'] ?? 'awal';
  }
  private function normalizeReferenceComponents(string $table,array $data):array
  {
    if(!in_array($table,['akun_neo','aset_neo','sumber_dana_neo'],true))return $data;
    $code=trim((string)($data['kode']??''));
    if(!preg_match('/^\d+(?:\.\d+){0,5}$/D',$code))throw new FieldValidationException('kode','Kode harus berupa angka bertingkat yang dipisahkan titik, maksimal enam tingkat.');
    $data['kode']=$code;$parts=explode('.',$code);$fields=[$table==='sumber_dana_neo'?'sumber_dana':'akun','kelompok','jenis_akun','objek','rincian_objek','sub_rincian_objek'];
    foreach($fields as $i=>$field)$data[$field]=(int)($parts[$i]??0);
    return $data;
  }

  private function normalizeSakipMetrics(string $table, array $data): array
  {
    $scope = [$this->user['kd_wilayah'] ?? '', $this->user['kd_opd'] ?? '', (int)($this->user['tahun'] ?? date('Y'))];
    if (in_array($table, ['iku_opd_neo', 'pohon_kinerja_neo', 'perjanjian_kinerja_neo'], true)) {
      $effectiveDate = substr((string)($data['tanggal_dokumen'] ?? $data['tanggal_penetapan'] ?? ''), 0, 10);
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $effectiveDate)) {
        if ($table === 'perjanjian_kinerja_neo') throw new FieldValidationException('tanggal_dokumen','Isi tanggal dokumen yang valid.');
        $effectiveDate = date('Y-m-d');
      }
      if ($table === 'perjanjian_kinerja_neo' && (int)substr($effectiveDate, 0, 4) !== (int)$scope[2]) {
        throw new FieldValidationException('tanggal_dokumen','Tanggal dokumen harus berada pada tahun anggaran aktif.');
      }
      $structure = function (?int $id, bool $parent = false) use ($scope, $effectiveDate): ?array {
        $params = [$scope[0], $scope[2], $effectiveDate, $effectiveDate];
        $sql = "SELECT s.id,s.pegawai_id,s.nama_jabatan,s.parent_id,s.parent_kd_opd
                FROM struktur_jabatan_opd_neo s
                JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id
                  AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
                  AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
                WHERE s.kd_wilayah=? AND s.tahun=? AND s.is_deleted=0 AND s.status_jabatan='AKTIF'
                  AND s.berlaku_mulai<=? AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)";
        if ($id) { $sql .= ' AND s.id=? AND s.kd_opd=?'; $params[] = $id; $params[] = $scope[1]; }
        else {
          $sql .= ' AND s.kd_opd=?'; $params[] = $scope[1];
          $sql .= $parent ? ' AND s.parent_id IS NOT NULL' : " ORDER BY (LOWER(s.nama_jabatan) REGEXP 'kepala|direktur') DESC,(s.parent_id IS NULL) DESC,s.urutan,s.id LIMIT 1";
        }
        $row = $this->db->query($sql . ($id ? ' LIMIT 1' : ($parent ? ' ORDER BY s.urutan,s.id LIMIT 1' : '')), $params)->fetch();
        if (!$row) return null;
        if ($parent && !$id && !empty($row['parent_id'])) {
          $parentOpd = $row['parent_kd_opd'] ?: $scope[1];
          return $this->db->query(
            "SELECT s.id,s.pegawai_id,s.nama_jabatan,s.parent_id,s.parent_kd_opd
             FROM struktur_jabatan_opd_neo s
             JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id
               AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
               AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
             WHERE s.id=? AND s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
               AND s.status_jabatan='AKTIF' AND s.berlaku_mulai<=?
               AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?) LIMIT 1",
            [(int)$row['parent_id'], $scope[0], $parentOpd, $scope[2], $effectiveDate, $effectiveDate]
          )->fetch() ?: null;
        }
        return $row;
      };
      if (in_array($table, ['iku_opd_neo', 'pohon_kinerja_neo'], true)) {
        $s = $structure(!empty($data['penanggung_jawab_struktur_id']) ? (int)$data['penanggung_jawab_struktur_id'] : null);
        if (!$s) throw new FieldValidationException('penanggung_jawab_struktur_id','Struktur organisasi aktif untuk penanggung jawab belum tersedia pada tanggal dokumen. Lengkapi Struktur Organisasi terlebih dahulu.');
        $data['penanggung_jawab_struktur_id'] = (int)$s['id'];
        $data['penanggung_jawab_pegawai_id'] = (int)$s['pegawai_id'];
      } else {
        $firstId=(int)($data['pihak_pertama_struktur_id']??0);
        if(!$firstId&&!empty($this->user['pegawai_id'])){
          $current=$this->db->query(
            "SELECT s.id FROM struktur_jabatan_opd_neo s
             JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id
               AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
               AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
             WHERE s.pegawai_id=? AND s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
               AND s.status_jabatan='AKTIF' AND s.berlaku_mulai<=?
               AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?)
             ORDER BY s.berlaku_mulai DESC,s.urutan,s.id LIMIT 1",
            [(int)$this->user['pegawai_id'],$scope[0],$scope[1],$scope[2],$effectiveDate,$effectiveDate]
          )->fetch();
          $firstId=(int)($current['id']??0);
        }
        $first = $structure($firstId?:null);
        if (!$first) throw new FieldValidationException('pihak_pertama_struktur_id','Pihak pertama belum memiliki struktur jabatan dan ASN aktif pada tanggal dokumen.');
        $region = $this->db->query('SELECT uraian FROM wilayah_neo WHERE kode=? AND is_deleted=0 LIMIT 1', [$scope[0]])->fetch();
        $regionalTitles = RegionalLeadershipService::titles((string)$scope[0],(string)($region['uraian']??$scope[0]));
        $second=null;
        $secondOfficial=null;
        $secondStructureId=(int)($data['pihak_kedua_struktur_id']??0);
        $secondOfficialId=(int)($data['pihak_kedua_pimpinan_id']??0);
        if($secondOfficialId){
          $selected=$this->db->query('SELECT * FROM pimpinan_wilayah_neo WHERE id=? AND kd_wilayah=? LIMIT 1',[$secondOfficialId,$scope[0]])->fetch();
          $active=$selected?RegionalLeadershipService::activeOfficial($this->db,$scope[0],$scope[2],(string)$selected['jenis_pimpinan'],$effectiveDate):null;
          if(!$active||(int)$active['id']!==$secondOfficialId)throw new FieldValidationException('pihak_kedua_pimpinan_id','Pimpinan wilayah yang dipilih tidak aktif pada tanggal dokumen.');
          $secondOfficial=$active;
        }elseif($secondStructureId){
          $second=$structure($secondStructureId);
          if(!$second)throw new FieldValidationException('pihak_kedua_struktur_id','Pihak kedua yang dipilih tidak aktif pada tanggal dokumen.');
        }elseif(in_array((string)($data['pihak_kedua_pimpinan_jenis']??''),['kepala','wakil','sekda'],true)){
          $secondRole=(string)$data['pihak_kedua_pimpinan_jenis'];
          $secondOfficial=RegionalLeadershipService::activeOfficial($this->db,$scope[0],$scope[2],$secondRole,$effectiveDate);
        }elseif(!empty($first['parent_id'])){
          $parentOpd=$first['parent_kd_opd']?:$scope[1];
          $second=$this->db->query(
            "SELECT s.id,s.pegawai_id,s.nama_jabatan
             FROM struktur_jabatan_opd_neo s
             JOIN db_asn_pemda_neo a ON a.id=s.pegawai_id
               AND a.kd_wilayah COLLATE utf8mb4_general_ci=s.kd_wilayah COLLATE utf8mb4_general_ci
               AND a.is_deleted=0 AND a.disable=0 AND COALESCE(a.aktif,1)=1
             WHERE s.id=? AND s.kd_wilayah=? AND s.kd_opd=? AND s.tahun=? AND s.is_deleted=0
               AND s.status_jabatan='AKTIF' AND s.berlaku_mulai<=?
               AND (s.berlaku_sampai IS NULL OR s.berlaku_sampai>=?) LIMIT 1",
            [(int)$first['parent_id'],$scope[0],$parentOpd,$scope[2],$effectiveDate,$effectiveDate]
          )->fetch()?:null;
        }
        if(!$second&&!$secondOfficial&&empty($data['pihak_kedua_struktur_id'])&&empty($data['pihak_kedua_pimpinan_jenis'])&&preg_match('/kepala|direktur/i',(string)$first['nama_jabatan'])){
          $secondOfficial=RegionalLeadershipService::activeOfficial($this->db,$scope[0],$scope[2],'kepala',$effectiveDate);
        }
        $secondRole=(string)($data['pihak_kedua_pimpinan_jenis']??'');
        $data['pihak_pertama_struktur_id'] = (int)$first['id']; $data['pihak_pertama_pegawai_id'] = (int)$first['pegawai_id']; $data['pihak_pertama_jabatan'] = $first['nama_jabatan'];
        $data['pihak_kedua_struktur_id'] = $second ? (int)$second['id'] : null;
        $data['pihak_kedua_pimpinan_id'] = $secondOfficial ? (int)$secondOfficial['id'] : null;
        $data['pihak_kedua_pimpinan_jenis'] = $secondOfficial ? (string)$secondOfficial['jenis_pimpinan'] : (in_array($secondRole,['kepala','wakil','sekda'],true)?$secondRole:null);
        $data['pihak_kedua_pegawai_id'] = $second ? (int)$second['pegawai_id'] : ($secondOfficial ? (int)($secondOfficial['pegawai_id']??0) ?: null : null);
        $data['pihak_kedua_jabatan'] = $second['nama_jabatan']??($secondOfficial ? ($regionalTitles[(string)$secondOfficial['jenis_pimpinan']]??$regionalTitles['kepala']) : ($regionalTitles[$secondRole]??''));
      }
    }
    if ($table === 'pohon_kinerja_neo' && !empty($data['sumber_kinerja_key']) && preg_match('/^(sasaran_renstra|program_renstra|kegiatan_renstra|sub_kegiatan_renstra):(\d+)$/', (string)$data['sumber_kinerja_key'], $m)) {
      $data['sumber_ref'] = $m[1];
      $data['sumber_id'] = (int)$m[2];
    }
    if ($table === 'pohon_kinerja_neo' && !empty($data['iku_id'])) {
      $r = $this->db->query('SELECT nama_indikator,satuan,target_akhir FROM iku_opd_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND is_deleted=0 LIMIT 1', [(int)$data['iku_id'], $scope[0], $scope[1]])->fetch();
      if ($r) {
        if (empty($data['indikator'])) $data['indikator'] = $r['nama_indikator'];
        if (empty($data['satuan'])) $data['satuan'] = $r['satuan'];
        if (($data['target'] ?? '') === '') $data['target'] = $r['target_akhir'] ?? 0;
      }
    }
    if ($table === 'renja_sub_kegiatan_kinerja_neo' && !empty($data['sub_kegiatan_renstra_id'])) {
      $r = $this->db->query('SELECT rk.kode,sk.lokasi,sk.kelompok_sasaran,sk.target_akhir FROM sub_kegiatan_renstra_neo sk JOIN rekening_kegiatan rk ON rk.id=sk.master_sub_kegiatan_id WHERE sk.id=? AND sk.is_deleted=0 LIMIT 1', [(int)$data['sub_kegiatan_renstra_id']])->fetch();
      if ($r) {
        $data['kd_sub_keg'] = $r['kode'];
        foreach (['lokasi', 'kelompok_sasaran'] as $f) if (empty($data[$f])) $data[$f] = $r[$f] ?? null;
        if (($data['target'] ?? '') === '') $data['target'] = $r['target_akhir'] ?? 0;
      }
    }
    if ($table === 'perjanjian_kinerja_detail_neo') {
      $r = null;
      if (!empty($data['pohon_kinerja_id'])) $r = $this->db->query('SELECT uraian_kinerja sasaran,indikator,satuan,target,iku_id FROM pohon_kinerja_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1', [(int)$data['pohon_kinerja_id'], ...$scope])->fetch();
      elseif (!empty($data['iku_id'])) {
        $r = $this->db->query(
          'SELECT i.nama_indikator sasaran,i.nama_indikator indikator,i.satuan,i.target_t1,i.target_t2,i.target_t3,i.target_t4,i.target_t5,i.target_akhir,i.id iku_id,COALESCE(renstra_period.periode_mulai,active_period.periode_mulai) periode_mulai
           FROM iku_opd_neo i
           LEFT JOIN renstra_neo rs ON rs.id=i.renstra_id AND rs.kd_wilayah=i.kd_wilayah AND rs.kd_opd=i.kd_opd AND rs.is_deleted=0
           LEFT JOIN periode_rpjmd renstra_period ON renstra_period.id=rs.periode_id AND renstra_period.kd_wilayah=i.kd_wilayah
           LEFT JOIN (
             SELECT periode_mulai FROM periode_rpjmd
             WHERE kd_wilayah=? AND periode_mulai<=? AND periode_selesai>=?
             ORDER BY status_aktif DESC,id DESC LIMIT 1
           ) active_period ON 1=1
           WHERE i.id=? AND i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0 LIMIT 1',
          [$scope[0], $scope[2], $scope[2], (int)$data['iku_id'], $scope[0], $scope[1]]
        )->fetch();
        if ($r) {
          $targetIndex = (int)$scope[2] - (int)($r['periode_mulai'] ?? 0) + 1;
          $annualTarget = $targetIndex >= 1 && $targetIndex <= 5 ? ($r['target_t'.$targetIndex] ?? null) : null;
          $r['target'] = $annualTarget !== null && $annualTarget !== '' ? $annualTarget : ($r['target_akhir'] ?? 0);
        }
      }
      if ($r) {
        $data['iku_id'] = $data['iku_id'] ?? $r['iku_id'];
        if (empty($data['sasaran_kinerja'])) $data['sasaran_kinerja'] = $r['sasaran'];
        if (empty($data['indikator_kinerja'])) $data['indikator_kinerja'] = $r['indikator'];
        if (empty($data['satuan'])) $data['satuan'] = $r['satuan'];
        if (($data['target'] ?? '') === '') $data['target'] = $r['target'] ?? 0;
      }
      $agreement = null;
      if (!empty($data['perjanjian_kinerja_id'])) {
        $agreement = $this->db->query(
          'SELECT jenis_anggaran,tanggal_dokumen,status FROM perjanjian_kinerja_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1',
          [(int)$data['perjanjian_kinerja_id'], ...$scope]
        )->fetch();
        if (!$agreement) throw new FieldValidationException('perjanjian_kinerja_id','Perjanjian Kinerja tidak ditemukan pada wilayah, OPD, dan tahun aktif.');
      }
      $budgetSource = (string)($data['sumber_anggaran'] ?? '');
      if (in_array($budgetSource, ['dpa', 'dppa'], true) && $agreement && $budgetSource !== ($agreement['jenis_anggaran'] ?? 'dpa')) {
        throw new FieldValidationException('sumber_anggaran','Sumber anggaran harus sama dengan basis DPA/DPPA pada dokumen Perjanjian Kinerja.');
      }
      if (in_array($budgetSource, ['dpa', 'dppa'], true)) {
        $program = !empty($data['iku_id']) ? $this->db->query(
          'SELECT p.kode_program kode_program_renstra,p.uraian nama_program_renstra
           FROM iku_opd_neo i JOIN program_renstra_neo p ON p.id=i.program_renstra_id AND p.is_deleted=0
           WHERE i.id=? AND i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0',
          [(int)$data['iku_id'],$scope[0],$scope[1]]
        )->fetch() : null;
        $resolver = new PerformanceAgreementBudget($this->db,$scope);
        $draft = ($agreement['status'] ?? '') === 'draft';
        $rootId = (int)($data['pohon_kinerja_id'] ?? 0);
        $paths = $rootId ? $resolver->treeSubactivityCodes([$rootId]) : [];
        $resolved = $resolver->resolve($data + ($program ?: []), $budgetSource, $resolver->subactivities($budgetSource,!$draft), $paths[$rootId] ?? []);
        if (!empty($data['kd_sub_keg']) && !$resolved['rincian_pagu']) {
          $requirement = $draft ? '' : ' yang disetujui dan dikunci';
          throw new FieldValidationException('kd_sub_keg','Sub kegiatan belum memiliki rincian '.$budgetSource.$requirement.' pada tahun aktif.');
        }
        $data['anggaran'] = $resolved['anggaran'] ?? null;
        $data['program_kegiatan'] = $resolved['program_kegiatan'] ?? null;
      } elseif (!empty($data['kd_sub_keg']) && in_array($budgetSource, ['renja', 'rka'], true)) {
        $t = $budgetSource . '_neo';
        $data['anggaran'] = $this->db->query(
          "SELECT SUM(jumlah) FROM `$t` WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND kd_sub_keg=? AND is_deleted=0",
          [...$scope, $data['kd_sub_keg']]
        )->fetchColumn();
      }
      if (($data['anggaran'] ?? null) === '') $data['anggaran'] = null;
    }
    if ($table === 'pengukuran_kinerja_neo' && !empty($data['perjanjian_kinerja_detail_id']) && ($data['target_periode'] ?? '') === '') {
      $r = $this->db->query('SELECT target FROM perjanjian_kinerja_detail_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1', [(int)$data['perjanjian_kinerja_detail_id'], ...$scope])->fetch();
      if ($r) $data['target_periode'] = $r['target'];
    }
    if ($table === 'evaluasi_renstra_neo' && !empty($data['iku_id'])) {
      $r = $this->db->query('SELECT nama_indikator,satuan,target_akhir FROM iku_opd_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND is_deleted=0 LIMIT 1', [(int)$data['iku_id'], $scope[0], $scope[1]])->fetch();
      if ($r) {
        if (empty($data['indikator'])) $data['indikator'] = $r['nama_indikator'];
        if (empty($data['satuan'])) $data['satuan'] = $r['satuan'];
        if (($data['target_kumulatif'] ?? '') === '') $data['target_kumulatif'] = $r['target_akhir'];
      }
    }
    if ($table === 'evaluasi_renja_neo' && !empty($data['renja_kinerja_id'])) {
      $r = $this->db->query('SELECT kd_sub_keg,indikator_keluaran,satuan,target,pagu_indikatif FROM renja_sub_kegiatan_kinerja_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1', [(int)$data['renja_kinerja_id'], ...$scope])->fetch();
      if ($r) {
        $data['kd_sub_keg'] = $r['kd_sub_keg'];
        $data['indikator'] = $r['indikator_keluaran'];
        $data['satuan'] = $r['satuan'];
        $data['target_tahunan'] = $r['target'];
        $data['pagu_anggaran'] = $r['pagu_indikatif'];
      }
    }
    if ($table === 'pengukuran_kinerja_neo') {
      $limits = ['bulanan' => 12, 'triwulanan' => 4, 'semesteran' => 2, 'tahunan' => 1];
      $period = (string)($data['periode'] ?? '');
      $number = (int)($data['nomor_periode'] ?? 0);
      if (isset($limits[$period]) && ($number < 1 || $number > $limits[$period])) throw new InvalidArgumentException('Nomor periode tidak sesuai dengan jenis periode pengukuran.');
      $target = (float)($data['target_periode'] ?? 0);
      $realization = (float)($data['realisasi_kumulatif'] ?? $data['realisasi_periode'] ?? 0);
      $polarity = 'maksimal';
      if (!empty($data['perjanjian_kinerja_detail_id'])) {
        $row = $this->db->query('SELECT COALESCE(i.polaritas,"maksimal") polaritas FROM perjanjian_kinerja_detail_neo d LEFT JOIN iku_opd_neo i ON i.id=d.iku_id AND i.is_deleted=0 WHERE d.id=? AND d.is_deleted=0 LIMIT 1', [(int)$data['perjanjian_kinerja_detail_id']])->fetch();
        $polarity = $row['polaritas'] ?? 'maksimal';
      }
      $data['capaian_persen'] = $this->performancePercentage($target, $realization, $polarity);
    }
    if ($table === 'evaluasi_renstra_neo') {
      $target = (float)($data['target_kumulatif'] ?? $data['target_tahunan'] ?? 0);
      $realization = (float)($data['realisasi_kumulatif'] ?? $data['realisasi_tahunan'] ?? 0);
      $polarity = 'maksimal';
      if (!empty($data['iku_id'])) {
        $row = $this->db->query('SELECT polaritas FROM iku_opd_neo WHERE id=? AND is_deleted=0 LIMIT 1', [(int)$data['iku_id']])->fetch();
        $polarity = $row['polaritas'] ?? 'maksimal';
      }
      $data['capaian_persen'] = $this->performancePercentage($target, $realization, $polarity);
    }
    return $data;
  }

  private function seedAgreementDetails(int $agreementId, array $agreement): void
  {
    $scope = [
      (string)($this->user['kd_wilayah'] ?? ''),
      (string)($this->user['kd_opd'] ?? ''),
      (int)($this->user['tahun'] ?? date('Y')),
    ];
    $existing = $this->db->query(
      'SELECT COUNT(*) jumlah FROM perjanjian_kinerja_detail_neo
       WHERE perjanjian_kinerja_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0',
      [$agreementId, ...$scope]
    )->fetch();
    if ((int)($existing['jumlah'] ?? 0) > 0) return;

    $ikus = $this->db->query(
      'SELECT i.id,i.kode_iku,i.jenis_indikator,i.nama_indikator,i.satuan,i.target_t1,i.target_t2,i.target_t3,i.target_t4,i.target_t5,i.target_akhir,
              COALESCE(rp.periode_mulai,active.periode_mulai) periode_mulai,
              COALESCE(NULLIF(parent.uraian_kinerja,""),NULLIF(s.nama_sasaran,""),NULLIF(node.uraian_kinerja,""),i.nama_indikator) sasaran_kinerja,
              COALESCE(NULLIF(node.indikator,""),i.nama_indikator) indikator_kinerja,
              COALESCE(NULLIF(node.satuan,""),i.satuan) satuan_kinerja,
              program.kode_program kode_program_renstra,program.uraian nama_program_renstra,node.id pohon_kinerja_id
       FROM iku_opd_neo i
       LEFT JOIN renstra_neo rs ON rs.id=i.renstra_id AND rs.kd_wilayah COLLATE utf8mb4_general_ci=i.kd_wilayah COLLATE utf8mb4_general_ci
         AND rs.kd_opd COLLATE utf8mb4_general_ci=i.kd_opd COLLATE utf8mb4_general_ci AND rs.is_deleted=0
       LEFT JOIN periode_rpjmd rp ON rp.id=rs.periode_id AND rp.kd_wilayah COLLATE utf8mb4_general_ci=i.kd_wilayah COLLATE utf8mb4_general_ci
       LEFT JOIN (
         SELECT periode_mulai FROM periode_rpjmd
         WHERE kd_wilayah=? AND periode_mulai<=? AND periode_selesai>=?
         ORDER BY status_aktif DESC,id DESC LIMIT 1
       ) active ON 1=1
       LEFT JOIN sasaran_renstra_neo s ON s.id=i.sasaran_renstra_id
       LEFT JOIN program_renstra_neo program ON program.id=i.program_renstra_id AND program.is_deleted=0
       LEFT JOIN pohon_kinerja_neo node ON node.id=(
         SELECT candidate.id FROM pohon_kinerja_neo candidate
         WHERE candidate.iku_id=i.id AND candidate.kd_wilayah=? AND candidate.kd_opd=? AND candidate.tahun=?
           AND candidate.is_deleted=0 ORDER BY candidate.kode_kinerja,candidate.id LIMIT 1
       )
       LEFT JOIN pohon_kinerja_neo parent ON parent.id=node.parent_id AND parent.is_deleted=0
       WHERE i.kd_wilayah=? AND i.kd_opd=? AND i.is_deleted=0
         AND (i.renstra_id IS NULL OR ? BETWEEN rp.periode_mulai AND rp.periode_selesai)
       ORDER BY i.kode_iku,i.id',
      [$scope[0],$scope[2],$scope[2],$scope[0],$scope[1],$scope[2],$scope[0],$scope[1],$scope[2]]
    )->fetchAll();

    $basis = in_array(($agreement['jenis_anggaran'] ?? 'dpa'), ['dpa','dppa'], true)
      ? (string)$agreement['jenis_anggaran']
      : 'dpa';
    $now = date('Y-m-d H:i:s');
    $resolver = new PerformanceAgreementBudget($this->db,$scope);
    $subactivities = $resolver->subactivities($basis);
    foreach ($ikus as $index => $iku) {
      $yearOffset = $scope[2] - (int)($iku['periode_mulai'] ?? 0) + 1;
      $target = $yearOffset >= 1 && $yearOffset <= 5 ? ($iku['target_t'.$yearOffset] ?? null) : null;
      if ($target === null || $target === '') $target = $iku['target_akhir'] ?? null;
      $missingTarget = $target === null || $target === '';
      $detail = [
        'perjanjian_kinerja_id' => $agreementId,
        'kd_wilayah' => $scope[0],
        'kd_opd' => $scope[1],
        'tahun' => $scope[2],
        'nomor_urut' => $index + 1,
        'bagian' => match ($iku['jenis_indikator']) {
          'utama' => 'utama',
          'kunci' => 'ikk',
          'tambahan' => 'indikator_tambahan',
          'geografi', 'demografi', 'geografi_demografi' => $iku['jenis_indikator'],
          default => 'lainnya',
        },
        'pohon_kinerja_id' => $iku['pohon_kinerja_id'] ?: null,
        'iku_id' => (int)$iku['id'],
        'sasaran_kinerja' => trim((string)$iku['sasaran_kinerja']),
        'indikator_kinerja' => trim((string)$iku['indikator_kinerja']),
        'satuan' => trim((string)$iku['satuan_kinerja']),
        'target' => $missingTarget ? 0 : $target,
        'program_kegiatan' => null,
        'anggaran' => null,
        'sumber_anggaran' => $basis,
        'keterangan' => $missingTarget ? 'Target tahunan IKU belum tersedia; lengkapi sebelum penetapan.' : null,
        'is_deleted' => 0,
        'tgl_insert' => $now,
        'username_insert' => $this->user['username'] ?? 'system',
      ];
      $resolved = $resolver->resolve($detail + $iku,$basis,$subactivities);
      $detail['program_kegiatan'] = $resolved['program_kegiatan'];
      $detail['anggaran'] = $resolved['anggaran'];
      $this->db->insert('perjanjian_kinerja_detail_neo', $detail);
    }
  }

  private function normalizeContractProcurement(string $table, array $data): array
  {
    if ($table !== 'kontrak_neo') return $data;
    $way = strtoupper((string)($data['cara_pengadaan'] ?? 'PENYEDIA'));
    $kind = strtoupper((string)($data['jenis_pengadaan'] ?? 'BARANG'));
    $method = trim((string)($data['metode_pemilihan'] ?? ''));
    $value = (float)($data['nilai_kontrak'] ?? $data['nilai_hps'] ?? 0);
    if (!in_array($way, ['PENYEDIA', 'SWAKELOLA'], true)) throw new FieldValidationException('cara_pengadaan', 'Cara pengadaan tidak valid');
    if ($way === 'SWAKELOLA') {
      if (!in_array((string)($data['tipe_swakelola'] ?? ''), ['I', 'II', 'III', 'IV'], true)) throw new FieldValidationException('tipe_swakelola', 'Tipe Swakelola I, II, III, atau IV wajib dipilih');
      // Keep the selected company/institution/organization linked to swakelola.
      if (empty($data['rekanan_id'])) throw new FieldValidationException('rekanan_id', 'Perusahaan/instansi/organisasi pelaksana swakelola wajib dipilih');
      else {
        $partner=$this->db->query("SELECT id FROM rekanan_neo WHERE id=? AND is_deleted=0 AND COALESCE(disable,0)=0 AND (kd_wilayah=? OR kd_wilayah IS NULL OR kd_wilayah='')",[(int)$data['rekanan_id'],$this->user['kd_wilayah']??''])->fetch();
        if (!$partner) throw new FieldValidationException('rekanan_id', 'Perusahaan/instansi/organisasi pelaksana tidak tersedia dalam wilayah pengguna');
      }
    } elseif (empty($data['rekanan_id'])) {
      throw new FieldValidationException('rekanan_id', 'Penyedia wajib dipilih untuk pengadaan melalui penyedia');
    } else {
      $data['tipe_swakelola'] = null;
    }
    $data['cara_pengadaan'] = $way;
    $data['jenis_pengadaan'] = $kind;
    $data['jenis_kontrak'] = ProcurementContractTypeService::normalize($data);
    $data['bentuk_kontrak'] = ProcurementDocumentService::recommendForm($way, $kind, $method, $value, $data['tipe_swakelola'] ?? null);
    if(array_key_exists('proses_pengadaan',$data))$data['proses_pengadaan']=ProcurementProcessService::normalize($data['proses_pengadaan'],$data);
    if(!empty($data['anggaran_id'])&&!empty($data['tahap'])){$snapshot=BudgetApprovalService::assertBudget($data,$data['tahap'],(int)$data['anggaran_id']);if($snapshot)$data['pengesahan_anggaran_id']=$snapshot['pengesahan_anggaran_id'];}
    return $data;
  }
  private function performancePercentage(float $target, float $realization, string $polarity): float
  {
    if ($target == 0.0) return $realization == 0.0 ? 100.0 : 0.0;
    if ($polarity === 'minimal') return $realization == 0.0 ? 100.0 : round(($target / $realization) * 100, 4);
    if ($polarity === 'stabil') {
      if ($realization == 0.0) return 0.0;
      return round((min($target, $realization) / max($target, $realization)) * 100, 4);
    }
    return round(($realization / $target) * 100, 4);
  }
  /* =========================================================
INSERT (FULL IDENTIK LOGIC ASLI)
========================================================= */
  /* =========================================================
INSERT (FIXED STABLE VERSION v3.1)
========================================================= */
  private function insert(string $table, array $request): string
  {
    if (in_array($table, BudgetDetailAccess::TABLES, true)) {
      $request['kunci'] = $request['setujui'] = $request['is_deleted'] = 0;
    }

    //=========================================
    // ANTI DOUBLE SUBMIT
    // =========================================

    $this->guardDoubleSubmit($request);
    $columns  = $this->getTableColumns($table);
    $filtered = [];

    // /* =====================================================
    // 1️⃣ FILTER FIELD SESUAI KOLOM TABEL
    // ===================================================== */
    foreach ($request as $key => $value) {

      // =========================================
      // IGNORE FIELD SISTEM
      // =========================================
      if (in_array($key, ['action', 'tbl', 'req'])) {
        continue;
      }

      // =========================================
      // HANYA FIELD YANG ADA DI KOLOM TABEL
      // =========================================
      if (in_array($key, $columns)) {
        $filtered[$key] = $value;
      }
    }

    if ($table === 'master_biaya' && in_array($this->activeProfileKey, ['ssh', 'hspk', 'asb', 'sbu'], true)) {
      $filtered['tipe'] = $this->activeProfileKey;
    }

    //=====================================================
    // DEBUG JIKA FILTERED KOSONG
    // Tujuan:
    // Mengetahui kenapa request tidak cocok dengan kolom tabel
    // ===================================================== */

    if (empty($filtered)) {

      return JsonResponse::error(
        "Tidak ada data yang bisa disimpan",
        400,
        [

          // tabel yang sedang dipakai
          'table_used' => $table,

          // kolom yang ada di tabel database
          'table_columns' => $columns,

          // field yang dikirim dari request
          'request_fields' => array_keys($request)

        ]
      );
    }

    //=====================================================
    //2️⃣ NORMALISASI BOOLEAN & DATE
    //=====================================================
    foreach ($filtered as $field => $value) {

      // checkbox
      if ($value === 'on') {
        $filtered[$field] = 1;
      }

      // date format
      if (
        is_string($value)
        && $value !== ''
        && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $value)
      ) {

        $parts = explode('/', $value);

        $filtered[$field] = sprintf(
          '%04d-%02d-%02d',
          $parts[2],
          $parts[1],
          $parts[0]
        );
      }
    }

    /* =====================================================
3️⃣ AUTO FIELD RESOLUTION (SCOPE)
===================================================== */
    $filtered = $this->resolveAutoFields($table, $filtered);
    if (in_array($table, ['renja_p_neo', 'rka_p_neo', 'dppa_neo'], true)) {
      $this->applyChangeDocumentRules($table, [], $filtered);
    }
    if ($table === 'master_biaya') {
      try {
        $filtered['kode_aset'] = $this->validateAssetCode($filtered['kode_aset'] ?? null);
      } catch (Throwable $exception) {
        return JsonResponse::error($exception->getMessage());
      }
    }
    if ($table === 'rekening_kegiatan') {
      $hierarchyError = $this->applyRekeningHierarchy($filtered, $request['req'] ?? $filtered['level'] ?? null);
      if ($hierarchyError !== null) return $hierarchyError;
    }
    //date time
    $filtered = $this->normalizeDateTimeFields($table, $filtered);
    /* =====================================================
🔥 AUTO TAHAP BERDASARKAN TBL UNTUK INPUT KEGIATAN RENJA-DPPA di group_sub_kegiatan
===================================================== */

    $tbl = $request['tbl'] ?? null;   // tbl berasal dari request frontend

    // jika tbl ada dan field tahap belum diisi
    if ($tbl && in_array('tahap', $columns, true) && isset($filtered['tahap']) === false) {

      // 🔥 panggil resolver tahap otomatis
      $tahap = $this->resolveTahap($tbl);

      // jika resolver menghasilkan tahap valid
      if ($tahap !== null) {

        // set nilai tahap ke data yang akan disimpan
        $filtered['tahap'] = $tahap;
      }
    }
    /* =====================================================
4️⃣ SPECIAL TABLE RULES
===================================================== */

    // 🔥 Periode RPJMD
    if ($table === 'periode_rpjmd') {

      $mulai   = (int)($filtered['periode_mulai'] ?? 0);
      $selesai = (int)($filtered['periode_selesai'] ?? 0);
      $kd_wilayah = $this->user['kd_wilayah'] ?? null;

      if (!$kd_wilayah) {
        return JsonResponse::error("Wilayah tidak ditemukan");
      }

      if ($mulai >= $selesai) {
        return JsonResponse::error("Periode tidak valid");
      }

      $cek = $this->db->query("
    SELECT id FROM periode_rpjmd
    WHERE kd_wilayah = ?
    AND (
        (? BETWEEN periode_mulai AND periode_selesai)
        OR
        (? BETWEEN periode_mulai AND periode_selesai)
    )
", [$kd_wilayah, $mulai, $selesai])->fetch();

      if ($cek) {
        return JsonResponse::error("Periode tumpang tindih");
      }

      if (!empty($filtered['status_aktif'])) {

        $this->db->query("
        UPDATE periode_rpjmd
        SET status_aktif = 0
        WHERE kd_wilayah = ?
    ", [$kd_wilayah]);

        $filtered['status_aktif'] = 1;
      } else {
        $filtered['status_aktif'] = 0;
      }
    }
    if ($table === 'rpjmd_kabupaten_neo') {
      $start = (string)($filtered['berlaku_mulai'] ?? '');
      if ($start !== '' && empty($filtered['berlaku_sampai'])) $filtered['berlaku_sampai'] = date('Y-m-d', strtotime($start . ' +5 years -1 day'));
      if ($start === '' || $filtered['berlaku_sampai'] < $start) return JsonResponse::error('Masa berlaku RPJMD tidak valid');
    }

    // 🔥 Auto periode untuk renstra
    $filtered = $this->resolver()->resolvePeriode($table, $filtered);
    $this->validateTimeWindow($table);

    // 🔥 Auto generate kode misi
    // if ($table === 'misi_renstra_neo') {

    //     $renstraId = $filtered['renstra_id'] ?? null;

    //     if (!$renstraId) {
    //         return JsonResponse::error("Renstra wajib dipilih");
    //     }

    //     $lastKode = $this->db->query("
    //         SELECT MAX(CAST(kode AS UNSIGNED)) as max_kode
    //         FROM misi_renstra_neo
    //         WHERE renstra_id = ?
    //     ", [$renstraId])->fetch()['max_kode'] ?? 0;

    //     $filtered['kode'] = $lastKode + 1;
    // }

    /* =====================================================
5️⃣ SYSTEM DEFAULT FIELD
===================================================== */
    if (in_array('disable', $columns) && !isset($filtered['disable'])) {
      $filtered['disable'] = 0;
    }

    if (in_array('is_deleted', $columns) && !isset($filtered['is_deleted'])) {
      $filtered['is_deleted'] = 0;
    }

    if ($table === 'master_biaya_akun') {
      $filtered = $this->inheritMasterBiayaScope($filtered);
    }

    /* =====================================================
6️⃣ PERATURAN RESOLUTION (GLOBAL CLEAN)
===================================================== */
    $filtered = $this->resolver()->resolvePeraturan($table, $filtered, $this->activeProfileKey);

    if ($table === 'kontrak_neo') {
      $stage = strtolower((string)($filtered['tahap'] ?? ''));
      $budgetId = (int)($filtered['anggaran_id'] ?? 0);
      if (!in_array($stage, ['dpa', 'dppa'], true) || !$budgetId) {
        return JsonResponse::error('Kontrak wajib memakai satu uraian final dari DPA/DPPA yang disetujui dan dikunci.');
      }
      $budgetTable = $stage === 'dppa' ? 'dppa_neo' : 'dpa_neo';
      $budget = $this->db->query("SELECT kd_sub_keg FROM `$budgetTable` WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND setujui=1 AND kunci=1 AND is_deleted=0 LIMIT 1", [$budgetId, $filtered['kd_wilayah'] ?? $this->user['kd_wilayah'] ?? '', $filtered['kd_opd'] ?? $this->user['kd_opd'] ?? '', (int)($filtered['tahun'] ?? $this->user['tahun'] ?? date('Y'))])->fetch();
      $approvalBudget=BudgetApprovalService::assertBudget($filtered,$stage,$budgetId,(int)($filtered['pengesahan_anggaran_id']??0));
      if($approvalBudget){$budget=$approvalBudget;$filtered['pengesahan_anggaran_id']=$approvalBudget['pengesahan_anggaran_id'];}
      if (!$budget) return JsonResponse::error('Uraian DPA/DPPA belum disetujui dan dikunci. Kontrak belum dapat dibuat.');
    }

    /* =====================================================
🔥 LOOKUP RESOLUTION
Digunakan untuk mengisi field turunan otomatis
contoh:
kd_sub_keg → nama_sub_keg
===================================================== */
    $profile = $this->getProfileByTable($table);
    $this->applyLookup($filtered, $profile);

    /* =====================================================
7️⃣ BUSINESS VALIDATION LAYER
===================================================== */
    $this->validateHierarchy($table, $filtered);
    $this->validateDuplicate($table, $filtered);
    // 🔥 VALIDASI MAPPING AKUN
    $this->validateAkunMapping($table, $filtered);

    /* =====================================================
        8️⃣ SANITATION & AUDIT
        ===================================================== */
    $filtered = $this->sanitizer()->applySanitization($table, $filtered);
    $filtered = $this->injectAudit($filtered, 'insert');
    $filtered = $this->normalizeReferenceComponents($table, $filtered);
    $filtered = $this->normalizeSakipMetrics($table, $filtered);
    $filtered = $this->normalizeContractProcurement($table, $filtered);
    if ($table === 'pejabat_tahunan_neo') $filtered = $this->normalizeAnnualOfficial($filtered);
    $filtered = AsnHistoryService::normalize($this->db, $table, $filtered, [], $this->user);
    $this->enforceSubActivityAssignment($table, $filtered, 'add');
    $this->enforceDocumentRowLock($table, $filtered);

    /* =====================================================
        9️⃣ HYBRID VALIDATION (SCHEMA + PROFILE)
        ===================================================== */
    $profile = $this->getProfileByTable($table);
    $errors  = $this->validate($filtered, $table, $profile);

    if (!empty($errors)) {
      return JsonResponse::error("Validation gagal", 422, $errors);
    }

    /* =====================================================
🔟 FINAL TRANSACTION (SAFE INSERT VERSION)
===================================================== */

    if ($table === 'pengaturan_neo') {
      $filtered=BudgetScheduleDefaults::fillMissing($filtered,(int)($filtered['tahun']??$this->user['tahun']),$this->user['kd_wilayah']);
      BudgetScheduleService::validate($filtered);
    }
    return $this->runTransaction(function () use ($table, $filtered, $request) {
      if (in_array($table, BudgetDetailAccess::TABLES, true)) {
        $this->enforceDocumentRowLock($table, $filtered, true);
        $this->enforceSubActivityAssignment($table, $filtered, 'add');
      }

      // Tata Naskah memakai counter atomik per klasifikasi dan tahun.
      if ($table === 'trx_naskah_dinas' && empty($filtered['nomor'])) {
        $klasifikasiId = (int)($filtered['klasifikasi_id'] ?? 0);
        $tahun = (int)($filtered['tahun'] ?? ($_SESSION['user']['tahun'] ?? date('Y')));
        if (!$klasifikasiId) throw new InvalidArgumentException('Klasifikasi keamanan wajib dipilih');
        $klasifikasi = $this->db->query('SELECT kode FROM ref_klasifikasi_keamanan WHERE id=?', [$klasifikasiId])->fetch();
        if (!$klasifikasi) throw new InvalidArgumentException('Klasifikasi keamanan tidak ditemukan');
        $this->db->query('INSERT INTO trx_nomor_counter (klasifikasi_id,tahun,last_number) VALUES (?,?,LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_number=LAST_INSERT_ID(last_number+1)', [$klasifikasiId, $tahun]);
        $number = (int)$this->db->query('SELECT LAST_INSERT_ID() number')->fetch()['number'];
        $filtered['nomor_urut'] = $number;
        $filtered['nomor'] = sprintf('%s/%03d/%s/%d', $klasifikasi['kode'], $number, $_SESSION['user']['kd_opd'], $tahun);
      }

      /* =========================================
    1️⃣ VALIDASI DUPLICATE DALAM TRANSACTION
    ========================================= */

      // penting untuk mencegah race condition
      $this->validateDuplicate($table, $filtered);

      /* =========================================
    2️⃣ INSERT DATA SECARA AMAN
    ========================================= */

      // menggunakan safe insert
      (new PaguLimitService($this->user))->validate($table, $filtered);
      if (AsnHistoryService::isHistory($table)) {
        $employee = $this->db->query('SELECT * FROM db_asn_pemda_neo WHERE id=? FOR UPDATE', [(int)$filtered['pegawai_id']])->fetch();
        AsnHistoryService::seed($this->db, $employee, (int)substr(AsnHistoryService::today(), 0, 4));
      }
      $id = $this->insertSafe($table, $filtered);
      if (AsnHistoryService::isHistory($table)) AsnHistoryService::afterHistory($this->db, $table, (int)$id);
      if ($table === 'db_asn_pemda_neo') AsnHistoryService::afterMaster($this->db, (int)$id);
      $profile = $this->getProfileByTable($table);

      // =====================================================
      // RELATIONS
      // =====================================================
      // =====================================================
      // RELATIONS (FIX: pakai engine terpusat)
      // =====================================================
      $this->handleWriteRelations(
        $table,
        $id,
        $request,
        $profile
      );

      if ($table === 'perjanjian_kinerja_neo') {
        $this->seedAgreementDetails((int)$id, $filtered);
      }

      if ($table === 'kontrak_neo') {
        $this->saveContractItemsFromRequest($id, $request, $filtered);
        ProcurementProcessService::syncDocuments($this->db,(int)$id,$filtered,(string)($this->user['username']??'system'));
      }

      // =====================================================
      // COUNTER
      // =====================================================
      if ($table !== 'trx_naskah_dinas' && !empty($profile['counter'])) {

        $counter = $profile['counter'];
        $tahun   = date('Y');

        $row = $this->db->query(
          "SELECT {$counter['value_field']} 
     FROM {$counter['table']} 
     WHERE {$counter['tahun_field']} = ?",
          [$tahun]
        )->fetch();

        if ($row) {

          $this->db->update(
            $counter['table'],
            [$counter['value_field'] => $row[$counter['value_field']] + 1],
            "WHERE {$counter['tahun_field']} = ?",
            [$tahun]
          );
        } else {

          $this->db->insert(
            $counter['table'],
            [
              $counter['tahun_field'] => $tahun,
              $counter['value_field'] => 1
            ]
          );
        }
      }
      /* =========================================
    3️⃣ RESPONSE SUCCESS
    ========================================= */

      $snapshot = CrudHistoryService::hasReplayPolicy($table) ? $this->auditRow($table, $id) : null;
      $this->logActivity($table, $id, 'insert', null, $snapshot);
      return JsonResponse::success(
        "Data berhasil disimpan",
        [
          'insert_id' => $id
        ]
      );
    });
  }

  private function saveContractItemsFromRequest(int $contractId, array $request, array $header): void
  {
    $raw = $request['contract_items'] ?? '';
    if (!$raw) return;
    $items = is_array($raw) ? $raw : json_decode((string)$raw, true);
    if (!is_array($items) || !$items) throw new InvalidArgumentException('Rincian uraian kontrak tidak valid');
    $username = (string)($this->user['username'] ?? 'system');
    foreach ($items as $item) {
      $stage = strtolower((string)($item['tahap'] ?? ''));
      $budgetId = (int)($item['anggaran_id'] ?? 0);
      $value = (float)($item['nilai_kontrak'] ?? 0);
      if (!in_array($stage, ['dpa', 'dppa'], true) || !$budgetId || $value <= 0) {
        throw new InvalidArgumentException('Setiap rincian kontrak wajib memiliki DPA/DPPA dan nilai yang valid');
      }
      $table = $stage === 'dppa' ? 'dppa_neo' : 'dpa_neo';
      $budget = $this->db->query("SELECT kd_sub_keg,kd_akun,uraian,jumlah FROM `$table` WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND setujui=1 AND kunci=1 AND is_deleted=0 LIMIT 1", [$budgetId, $header['kd_wilayah'], $header['kd_opd'], $header['tahun']])->fetch();
      $snapshot=BudgetApprovalService::assertBudget($header,$stage,$budgetId,(int)($item['pengesahan_anggaran_id']??$header['pengesahan_anggaran_id']??0));
      if($snapshot)$budget=$snapshot;
      if (!$budget) throw new InvalidArgumentException('Rincian DPA/DPPA tidak ditemukan, belum disetujui, atau belum dikunci');
      $this->db->insert('kontrak_item_neo', [
        'kontrak_id' => $contractId,
        'pengesahan_anggaran_id'=>$snapshot['pengesahan_anggaran_id']??null,
        'tahap' => $stage,
        'anggaran_id' => $budgetId,
        'kd_wilayah' => $header['kd_wilayah'],
        'kd_opd' => $header['kd_opd'],
        'tahun' => $header['tahun'],
        'kd_sub_keg' => $budget['kd_sub_keg'],
        'kd_akun' => $budget['kd_akun'] ?? '',
        'uraian' => $budget['uraian'] ?? '',
        'pagu' => (float)$budget['jumlah'],
        'nilai_kontrak' => $value,
        'username_insert' => $username,
        'is_deleted' => 0,
      ]);
    }
  }

  /* ======================================================
REQUEST GUARD (ANTI DOUBLE SUBMIT)
--------------------------------------------------------
Mencegah form submit dua kali
====================================================== */
  private function guardDoubleSubmit(array $request): void
  {
    ksort($request); // stabilkan urutan key

    $fingerprint = md5(json_encode($request));

    $last = $_SESSION['_last_request'] ?? null;

    if ($last === $fingerprint) {

      throw new Exception("Duplicate request terdeteksi.");
    }

    $_SESSION['_last_request'] = $fingerprint;
  }
  /* =========================================================
UPDATE (FIXED STABLE VERSION v3.1)
========================================================= */
  private function update(string $table, array $request): string
  {
    if (in_array($table, BudgetDetailAccess::TABLES, true)) {
      unset($request['kunci'], $request['setujui'], $request['is_deleted']);
    }

    $columns    = $this->getTableColumns($table);
    $primaryKey = $this->getPrimaryKey($table);

    $id = $request['id_row'] ?? null;

    // // 🔥 inject primary key ke filtered agar validateDuplicate bisa exclude self
    $primaryKey = $this->getPrimaryKey($table); // // ambil pk tabel
    $request[$primaryKey] = $id; // // inject ke request supaya masuk filtered

    if (!$id) {
      return JsonResponse::error("ID tidak ditemukan");
    }

    unset($request['id']);

    /* =====================================================
1️⃣ FILTER FIELD SESUAI KOLOM
===================================================== */
    $filtered = [];

    foreach ($request as $key => $value) {

      /* =========================================
IGNORE SYSTEM FIELD
========================================= */

      if (in_array($key, ['action', 'tbl', 'req'])) {
        continue;
      }

      if (in_array($key, $columns)) {
        $filtered[$key] = $value;
      }
      // // 🔥 inject primary key manual
      $primaryKey = $this->getPrimaryKey($table); // //
      $filtered[$primaryKey] = $id; // //
    }

    if (empty($filtered)) {
      return JsonResponse::error("Tidak ada data yang bisa diupdate");
    }

    /* =====================================================
2️⃣ NORMALISASI BOOLEAN & DATE
===================================================== */
    foreach ($filtered as $field => $value) {

      if ($value === 'on') {
        $filtered[$field] = 1;
      }

      if (
        is_string($value)
        && $value !== ''
        && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $value)
      ) {

        $parts = explode('/', $value);

        $filtered[$field] = sprintf(
          '%04d-%02d-%02d',
          $parts[2],
          $parts[1],
          $parts[0]
        );
      }
    }

    /* =====================================================
3️⃣ LOAD OLD DATA
===================================================== */
    $oldData = $this->db->query(
      "SELECT * FROM `$table` WHERE `$primaryKey` = ?",
      [$id]
    )->fetch();

    if (!$oldData) {
      return JsonResponse::error("Data tidak ditemukan");
    }
    if (!$this->checkAccess($table, $id)) {
      return JsonResponse::error('Data tidak berada dalam lingkup wilayah, OPD, tahun, atau penugasan pengguna.');
    }
    if (in_array($table, BudgetDetailAccess::TABLES, true)) {
      $this->enforceSubActivityAssignment($table, $oldData, 'edit');
      $this->enforceDocumentRowLock($table, $oldData);
    }
    if ($table === 'pengaturan_neo') {
      unset($filtered['kd_wilayah']);
      if (isset($filtered['tahun']) && (int)$filtered['tahun'] !== (int)$this->user['tahun']) throw new RuntimeException('Tahun pengaturan harus sesuai tahun aktif.');
      BudgetScheduleService::validate(array_replace($oldData, $filtered));
    }
    // ======================================================
    // 🔥 CEK PERUBAHAN NOMOR + TANGGAL
    // ======================================================

    $profile = $this->getProfileByTable($table);

    $versioningResult = $this->handleVersioning(
      $table,
      $profile,
      $request,
      $filtered,
      $oldData,
      $primaryKey
    );

    if ($versioningResult !== null) {
      return $versioningResult;
    }
    /* =====================================================
4️⃣ AUTO FIELD RESOLUTION
===================================================== */
    $filtered = $this->resolveAutoFields($table, $filtered);
    if ($table === 'master_biaya') {
      try {
        $filtered['kode_aset'] = $this->validateAssetCode($filtered['kode_aset'] ?? ($oldData['kode_aset'] ?? null));
      } catch (Throwable $exception) {
        return JsonResponse::error($exception->getMessage());
      }
    }
    if ($table === 'rekening_kegiatan') {
      $hierarchyError = $this->applyRekeningHierarchy($filtered, $request['req'] ?? ($oldData['level'] ?? null));
      if ($hierarchyError !== null) return $hierarchyError;
    }
    $filtered = $this->normalizeDateTimeFields($table, $filtered);
    if ($table === 'master_biaya_akun') {
      $filtered = $this->inheritMasterBiayaScope($filtered);
    }
    if (empty($filtered['peraturan_id']) && !empty($oldData['peraturan_id'])) $filtered['peraturan_id'] = $oldData['peraturan_id'];
    $filtered = $this->resolver()->resolvePeraturan($table, $filtered, $this->activeProfileKey);
    $filtered = $this->resolver()->resolvePeriode($table, $filtered);

    /* =====================================================
        🔥 LOOKUP RESOLUTION
        Update juga harus resolve lookup
        agar field turunan ikut berubah
        ===================================================== */
    $profile = $this->getProfileByTable($table);
    $this->applyLookup($filtered, $profile);

    /* =====================================================
5️⃣ BUSINESS VALIDATION
===================================================== */
    $this->validateHierarchy($table, $filtered);
    // 🔥 VALIDASI MAPPING AKUN
    $this->validateAkunMapping($table, $filtered);
    /* =====================================================
6️⃣ SANITATION & AUDIT
===================================================== */
    $filtered = $this->sanitizer()->applySanitization($table, $filtered);
    $filtered = $this->injectAudit($filtered, 'update');

    /* =====================================================
7️⃣ PRESERVE REQUIRED FIELDS
===================================================== */
    foreach ($oldData as $field => $value) {
      if (!isset($filtered[$field])) {
        $filtered[$field] = $value;
      }
    }
    $this->applyChangeDocumentRules($table, $oldData, $filtered);
    $filtered = $this->normalizeReferenceComponents($table, $filtered);
    $filtered = $this->normalizeSakipMetrics($table, $filtered);
    if ($table === 'kontrak_neo' && !array_key_exists('jenis_kontrak', $request)
        && ($filtered['cara_pengadaan'] !== $oldData['cara_pengadaan']
            || $filtered['jenis_pengadaan'] !== $oldData['jenis_pengadaan'])
        && !isset(ProcurementContractTypeService::options($filtered)[$filtered['jenis_kontrak'] ?? ''])) {
      unset($filtered['jenis_kontrak']);
    }
    $filtered = $this->normalizeContractProcurement($table, $filtered);
    if ($table === 'pejabat_tahunan_neo') $filtered = $this->normalizeAnnualOfficial($filtered);
    $filtered = AsnHistoryService::normalize($this->db, $table, $filtered, $oldData, $this->user);
    $this->enforceSubActivityAssignment($table, $filtered, 'edit');
    $this->enforceDocumentRowLock($table, $filtered);
    if ($table === 'rpjmd_kabupaten_neo' && ($filtered['berlaku_mulai'] ?? '') > ($filtered['berlaku_sampai'] ?? '')) {
      return JsonResponse::error('Tanggal akhir RPJMD harus sesudah tanggal mulai');
    }

    if (in_array($table, ['dpa_neo', 'dppa_neo'], true)) {
      $stage = $table === 'dpa_neo' ? 'dpa' : 'dppa';
      $contractSql = $this->tableExists('kontrak_item_neo')
        ? "SELECT COALESCE(SUM(nilai_kontrak),0) total FROM kontrak_item_neo WHERE tahap=? AND anggaran_id=? AND is_deleted=0"
        : "SELECT COALESCE(SUM(nilai_kontrak),0) total FROM kontrak_neo WHERE tahap=? AND anggaran_id=? AND is_deleted=0";
      $contractTotal = (float)($this->db->query($contractSql, [$stage, $id])->fetch()['total'] ?? 0);
      if ($contractTotal > 0 && (float)($filtered['jumlah'] ?? 0) < $contractTotal) {
        return JsonResponse::error('Nilai anggaran tidak boleh lebih kecil dari total kontrak Rp ' . number_format($contractTotal, 0, ',', '.'));
      }
    }

    /* =====================================================
8️⃣ VALIDATION HYBRID
===================================================== */
    $profile = $this->getProfileByTable($table);
    $errors  = $this->validate($filtered, $table, $profile, $id);

    if (!empty($errors)) {
      return JsonResponse::error("Validation gagal", 422, $errors);
    }

    /* =====================================================
9️⃣ DIFF CHECK
===================================================== */
    $diff = [];
    // var_dump($filtered);
    // var_dump($oldData);

    foreach ($filtered as $key => $value) {

      // cek apakah field ada di data lama
      if (array_key_exists($key, $oldData)) {

        // bandingkan nilai lama dan nilai baru
        if ($oldData[$key] != $value) {
          $diff[$key] = $value;
        }
      }
    }
    // var_dump($diff);
    // exit;
    if (empty($diff)) {
      return JsonResponse::success("Tidak ada perubahan");
    }

    /* =====================================================
🔟 FINAL TRANSACTION
===================================================== */

    return $this->runTransaction(function () use ($table, $primaryKey, $id, $diff, $oldData, $request) {
      if (in_array($table, BudgetDetailAccess::TABLES, true)) {
        $this->enforceDocumentRowLock($table, $oldData, true);
        $this->enforceSubActivityAssignment($table, $oldData, 'edit');
        if (isset($diff['kd_sub_keg'])) {
          $next = array_replace($oldData, $diff);
          $this->enforceDocumentRowLock($table, $next, true);
          $this->enforceSubActivityAssignment($table, $next, 'edit');
        }
      }
      $before = CrudHistoryService::hasReplayPolicy($table) ? $this->auditRow($table, $id) : null;
      if (CrudHistoryService::hasReplayPolicy($table) && $before !== $oldData) {
        throw new RuntimeException('Data berubah sejak dimuat. Muat ulang sebelum menyimpan.');
      }
      if ($before !== null && (int)($before['is_deleted'] ?? 0) !== 0) {
        return JsonResponse::error('Data sudah dihapus.');
      }

      /* =========================================
UPDATE DATA DENGAN DUPLICATE HANDLER
========================================= */

      try {

        if ($table === 'kontrak_neo' && array_intersect(array_keys($diff),[
          'nilai_kontrak','total_anggaran','anggaran_id','tahap','kd_sub_keg','kd_wilayah','kd_opd','tahun','tanggal_kontrak',
        ])) {
          (new ContractAddendumEffectiveService($this->db))->assertOriginalEditable((int)$id);
        }
        (new PaguLimitService($this->user))->validate($table, array_merge($oldData, $diff), (int)$id);

        $this->db->update(
          $table,
          $diff,
          "WHERE `$primaryKey` = ?",
          [$id]
        );
        // =====================================================
        // TAMBAHAN: WRITE RELATIONS (CONFIG BASED)
        // =====================================================
        $profile = $this->getProfileByTable($table);

        // =====================================================
        // WRITE RELATIONS (FIX CENTRAL ENGINE)
        // =====================================================
        $this->handleWriteRelations(
          $table,
          $id,
          $request,
          $profile
        );
        if($table==='kontrak_neo'&&array_key_exists('nilai_kontrak',$diff))ContractValueService::sync($this->db,(int)$id,(float)$diff['nilai_kontrak']);
        if($table==='kontrak_neo')ProcurementProcessService::syncDocuments($this->db,(int)$id,array_merge($oldData,$diff),(string)($this->user['username']??'system'));
      } catch (PDOException $e) {

        // SQLSTATE duplicate
        if ($e->getCode() === '23000') {

          return JsonResponse::error(
            "Update gagal karena data duplicate."
          );
        }

        throw $e;
      }

      if (AsnHistoryService::isHistory($table)) AsnHistoryService::afterHistory($this->db, $table, (int)$id, $oldData);
      if ($table === 'db_asn_pemda_neo') AsnHistoryService::afterMaster($this->db, (int)$id, $oldData);
      $this->logActivity($table, $id, 'update', $before, $before === null ? null : $this->auditRow($table, $id));

      return JsonResponse::success("Data berhasil diupdate");
    });
  }
  /* =========================================================
DELETE (FULL IDENTIK LOGIC ASLI)
========================================================= */
  private function delete(string $table, array $profile, int|string $id): string
  {
    $primaryKey = $this->getPrimaryKey($table);

    if (!$this->checkAccess($table, $id)) {
      return JsonResponse::error("Tidak memiliki akses");
    }

    $oldData = $this->db->query(
      "SELECT * FROM `$table` WHERE `$primaryKey` = ?",
      [$id]
    )->fetch();

    $this->enforceSubActivityAssignment($table, $oldData ?: [], 'delete');
    $this->enforceDocumentRowLock($table, $oldData ?: []);

    if (
      in_array($table, ['renja_p_neo', 'rka_p_neo', 'dppa_neo'], true)
      && (int)($oldData['source_id'] ?? 0) > 0
    ) {
      if ($table === 'dppa_neo') {
        $contractSql = $this->tableExists('kontrak_item_neo')
          ? "SELECT COALESCE(SUM(nilai_kontrak),0) total FROM kontrak_item_neo WHERE tahap='dppa' AND anggaran_id=? AND is_deleted=0"
          : "SELECT COALESCE(SUM(nilai_kontrak),0) total FROM kontrak_neo WHERE tahap='dppa' AND anggaran_id=? AND is_deleted=0";
        $contractTotal = (float)($this->db->query($contractSql, [$id])->fetch()['total'] ?? 0);
        if ($contractTotal > 0) {
          return JsonResponse::error('Volume DPPA tidak dapat dinolkan karena sudah dipakai kontrak.');
        }
      }
      $zero = ['volume'=>0, 'jumlah'=>0, 'status_perubahan'=>'hapus'];
      foreach (['vol_1', 'vol_2', 'vol_3', 'vol_4', 'vol_5'] as $field) {
        if (array_key_exists($field, $oldData)) $zero[$field] = 0;
      }
      if (array_key_exists('tgl_update', $oldData)) $zero['tgl_update'] = date('Y-m-d H:i:s');
      if (array_key_exists('username_update', $oldData)) $zero['username_update'] = $this->user['username'] ?? 'system';
      return $this->runTransaction(function () use ($table, $zero, $primaryKey, $id, $oldData) {
        $this->enforceDocumentRowLock($table, $oldData, true);
        $this->enforceSubActivityAssignment($table, $oldData, 'delete');
        $this->db->update($table, $zero, "WHERE `$primaryKey`=?", [$id]);
        $this->logActivity($table, $id, 'update');
        return JsonResponse::success('Baris asal dokumen sebelumnya dipertahankan dengan volume nol.');
      });
    }

    if (in_array($table, ['dpa_neo', 'dppa_neo'], true)) {
      $stage = $table === 'dpa_neo' ? 'dpa' : 'dppa';
      $contractSql = $this->tableExists('kontrak_item_neo')
        ? "SELECT k.nomor_kontrak FROM kontrak_item_neo i JOIN kontrak_neo k ON k.id=i.kontrak_id AND k.is_deleted=0 WHERE i.tahap=? AND i.anggaran_id=? AND i.is_deleted=0 LIMIT 1"
        : "SELECT nomor_kontrak FROM kontrak_neo WHERE tahap=? AND anggaran_id=? AND is_deleted=0 LIMIT 1";
      $contract = $this->db->query($contractSql, [$stage, $id])->fetch();
      if ($contract) {
        return JsonResponse::error('Uraian tidak dapat dihapus karena sudah terikat kontrak ' . $contract['nomor_kontrak']);
      }
    }

    if ($table === 'rekening_kegiatan' && !empty($oldData['kode'])) {
      $activeChild = $this->db->query(
        "SELECT id
         FROM rekening_kegiatan
         WHERE parent_kode = ?
           AND status = 1
         LIMIT 1",
        [$oldData['kode']]
      )->fetch();

      if ($activeChild) {
        return JsonResponse::error('Data masih mempunyai nomenklatur turunan aktif');
      }
    }

    return $this->runTransaction(function () use ($table, $primaryKey, $id, $oldData, $profile) {
      if (in_array($table, BudgetDetailAccess::TABLES, true)) {
        $this->enforceDocumentRowLock($table, $oldData, true);
        $this->enforceSubActivityAssignment($table, $oldData, 'delete');
      }
      $before = CrudHistoryService::hasReplayPolicy($table) ? $this->auditRow($table, $id) : null;
      if (CrudHistoryService::hasReplayPolicy($table) && $before !== $oldData) {
        throw new RuntimeException('Data berubah sejak dimuat. Muat ulang sebelum menghapus.');
      }
      if ($before !== null && (int)($before['is_deleted'] ?? 0) !== 0) {
        return JsonResponse::error('Data sudah dihapus.');
      }
      // FIX: tambahkan $profile ke closure

      $columns = $this->getTableColumns($table);
      $softDelete = $profile['soft_delete'] ?? null;
      $softDeleteField = is_array($softDelete)
        ? ($softDelete['field'] ?? null)
        : (is_string($softDelete) ? $softDelete : null);
      $softDeleteValue = is_array($softDelete)
        ? ($softDelete['value_deleted'] ?? 1)
        : 1;

      if ($softDeleteField && in_array($softDeleteField, $columns)) {
        $data = [$softDeleteField => $softDeleteValue];

        if (in_array('tgl_update', $columns)) {
          $data['tgl_update'] = date('Y-m-d H:i:s');
        }
        if (in_array('username_update', $columns)) {
          $data['username_update'] = $this->user['username'] ?? 'system';
        }

        $this->db->update(
          $table,
          $data,
          "WHERE `$primaryKey` = ?",
          [$id]
        );
      } elseif (in_array('deleted_at', $columns)) {

        $this->db->update(
          $table,
          [
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => $this->user['username'] ?? 'system'
          ],
          "WHERE `$primaryKey` = ?",
          [$id]
        );
      } else {
        // =====================================================
        // TAMBAHAN: DELETE RELATIONS
        // =====================================================

        $this->deleteRelations($table, $id, $profile);
        // =====================================================

        $this->db->delete(
          $table,
          "WHERE `$primaryKey` = ?",
          [$id]
        );
      }
      // var_dump($primaryKey);
      // die();
      if (AsnHistoryService::isHistory($table)) AsnHistoryService::afterHistory($this->db, $table, (int)$id, $oldData);
      $this->logActivity($table, $id, 'delete', $before);
      return JsonResponse::success("Data berhasil dihapus");
    });
  }

  /* =========================================================
    BUILD QUERY (LISTING + SEARCH + SCOPE FULL IDENTIK)
    ========================================================= */
  private function listing(
    string $table,      // nama tabel database yang akan dilisting
    array $profile,     // konfigurasi tabel dari file table_profiles.php
    array $request,     // data request dari frontend (pagination, search dll)
    string $mode        // mode listing (default / custom)
  ): string {
    $profile['join'] = $profile['list_join'] ?? $profile['join'] ?? [];


    /* ======================================================
        1️⃣ AMBIL KONFIGURASI MODE
        ====================================================== */

    // Ambil konfigurasi mode dari profile
    // Jika mode tidak ada gunakan 'default'
    $defaultModeConfig = $profile['modes']['default'] ?? [];
    $modeConfig = array_replace(
      $defaultModeConfig,
      $profile['modes'][$mode] ?? []
    );



    /* ======================================================
        2️⃣ PAGINATION
        ====================================================== */

    // jumlah data per halaman
    // Toolbar hanya menyediakan 5-100 baris. Batas server mencegah request
    // buatan tangan memaksa hasil sangat besar ke browser.
    $limit = min(100, max(1, (int)($request['rows'] ?? 10)));

    // halaman aktif
    $page = max(1, (int)($request['halaman'] ?? 1));

    // keyword pencarian
    $search = isset($request['cari']) && is_string($request['cari'])
      ? mb_substr(trim($request['cari']), 0, 100)
      : '';

    // offset SQL
    $offset = ($page - 1) * $limit;



    /* ======================================================
        3️⃣ RESOLVE USER SCOPE
        ====================================================== */

    // resolveScope() akan menambahkan filter otomatis
    // berdasarkan role user (admin_opd, admin_wilayah dll)
    list($scopeWhere, $scopeParams) =
      $this->resolveScope($table, $profile, $mode);

    if ($table === 'db_asn_pemda_neo' || AsnHistoryService::isHistory($table)) {
      $ownsHistoryTransaction = !$this->db->inTransaction();
      if ($ownsHistoryTransaction) $this->db->begin();
      try { AsnHistoryService::refreshScope($this->db, $this->user); if ($ownsHistoryTransaction) $this->db->commit(); }
      catch (Throwable $e) { if ($ownsHistoryTransaction) $this->db->rollback(); throw $e; }
    }

    // Kolom scope milik tabel utama wajib diberi alias ketika query memakai JOIN.
    // Tanpa kualifikasi ini, kolom umum seperti kd_wilayah menjadi ambigu.
    if (!empty($profile['join'])) {
      $scopeWhere = array_map(
        fn($condition) => $this->qualifyBaseTableColumns($condition, $table),
        $scopeWhere
      );
    }



    /* ======================================================
        4️⃣ RESOLVE SEARCH
        ====================================================== */

    // resolveSearch() membangun query LIKE
    // berdasarkan kolom searchable
    list($searchWhere, $searchParams) =
      $this->resolveSearch($table, $modeConfig, $search);



    /* ======================================================
        5️⃣ INISIALISASI ARRAY WHERE
        ====================================================== */

    // array kondisi WHERE
    $whereParts = [];

    // parameter query
    $params = [];
    $req = $request['req'] ?? null;
    if (AsnHistoryService::isHistory($table) && !empty($request['pegawai_id'])) {
      $employeeId = filter_var($request['pegawai_id'], FILTER_VALIDATE_INT);
      if (!$employeeId || $employeeId < 1) throw new FieldValidationException('pegawai_id', 'Pilih ASN yang valid.');
      $whereParts[] = "`$table`.`pegawai_id` = ?";
      $params[] = $employeeId;
    }


    if ($req && $table === 'rekening_kegiatan') {

      $map = [
        'urusan' => 1,
        'bidang' => 2,
        'program' => 3,
        'kegiatan' => 5,
        'sub_kegiatan' => 6
      ];

      if (isset($map[$req])) {
        $whereParts[] = "level = ?";
        $params[] = $req;
        // $params[] = $map[$req];
      }
    }

    if ($req && $table === 'master_biaya_akun' && in_array($req, ['ssh', 'sbu', 'asb', 'hspk'], true)) {
      $whereParts[] = "master_biaya.tipe = ?";
      $params[] = $req;
    }
    if ($table === 'master_biaya_akun') {
      $whereParts[] = "master_biaya_akun.is_deleted = 0";
    }


    /* ======================================================
        6️⃣ APPLY PROFILE WHERE
        ====================================================== */

    // contoh profile:
    // 'where' => [
    //     'kd_wilayah' => 'user',
    //     'peraturan_id' => 'user'
    // ]

    // =======================================
    // AFTER (UPGRADE WHERE ENGINE)
    // =======================================

    if (!empty($modeConfig['where'])) {

      $columns = $this->getTableColumns($table);

      list($whereSql, $whereBind) =
        $this->meta()->buildWhere(
          $modeConfig['where'],
          $columns,
          $table,
          fn($field, $value, $table) =>
          $this->resolver()->resolveField($field, $value, $table, $this->user, $this->activeProfileKey)
        );

      if ($whereSql) {
        if (!empty($profile['join'])) {
          $whereSql = $this->qualifyBaseTableColumns($whereSql, $table);
        }
        $whereParts[] = $whereSql;
        $params = array_merge($params, $whereBind);
      }
    }

    // Filter global profile (mis. status aktif / soft delete) harus selalu
    // berlaku pada listing, tidak hanya pada dropdown.
    if (!empty($profile['where'])) {
      $columns = $columns ?? $this->getTableColumns($table);

      list($whereSql, $whereBind) =
        $this->meta()->buildWhere(
          $profile['where'],
          $columns,
          $table,
          fn($field, $value, $table) =>
          $this->resolver()->resolveField($field, $value, $table, $this->user, $this->activeProfileKey)
        );

      if ($whereSql) {
        if (!empty($profile['join'])) {
          $whereSql = $this->qualifyBaseTableColumns($whereSql, $table);
        }
        $whereParts[] = $whereSql;
        $params = array_merge($params, $whereBind);
      }
    }



    /* ======================================================
        7️⃣ GABUNGKAN SEMUA WHERE
        ====================================================== */

    // gabungkan scope + search + profile where
    $whereParts = array_merge(
      $scopeWhere,
      $searchWhere,
      $whereParts
    );

    // gabungkan semua parameter query
    $params = array_merge(
      $scopeParams,
      $searchParams,
      $params
    );

    // bangun string WHERE SQL
    $where = !empty($whereParts)
      ? "WHERE " . implode(" AND ", $whereParts)
      : "";

    /* ======================================================
    8️⃣ SELECT FIELD
    ====================================================== */

    // ambil kolom select dari profile
    $select = implode(',', $modeConfig['select'] ?? ['*']);


    /* ======================================================
    8️⃣.1 BUILD JOIN QUERY
    ====================================================== */

    // default join kosong
    $joinSQL = "";

    // cek apakah profile memiliki konfigurasi join
    if (!empty($profile['join'])) {

      // loop semua join
      foreach ($profile['join'] as $join) {

        // nama tabel join
        $joinTable = $join['table'] ?? null;

        // kondisi ON join
        $joinOn = $join['on'] ?? null;

        // jika table dan kondisi ada
        if ($joinTable && $joinOn) {

          // tambahkan LEFT JOIN
          $joinSQL .= " LEFT JOIN `$joinTable` ON $joinOn ";
        }
      }
    }



    /* ======================================================
        9️⃣ PRIMARY KEY
        ====================================================== */

    // ambil primary key tabel
    $primaryKey = $this->getPrimaryKey($table);



    /* ======================================================
        🔟 ORDER BY
        ====================================================== */

    // Urutan dari browser hanya diterima bila nama kolom/alias benar-benar
    // tersedia pada profile atau tabel. Arah urutan juga dibatasi ASC/DESC.
    $orderBy = $modeConfig['order_by'] ?? "`$primaryKey` DESC";

    // ambil semua kolom tabel
    $columns = $this->getTableColumns($table);

    $requestedSort = isset($request['sort_by']) && is_string($request['sort_by'])
      ? trim($request['sort_by']) : '';
    $requestedDirection = strtoupper((string)($request['sort_dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
    $hasRequestedSort = false;
    $selectAliases = [];
    foreach (($modeConfig['select'] ?? []) as $selectField) {
      $selectField = trim((string)$selectField);
      if (preg_match('/\s+AS\s+`?([a-zA-Z0-9_]+)`?$/i', $selectField, $alias)) {
        $selectAliases[] = $alias[1];
      } elseif (preg_match('/^(?:`?[a-zA-Z0-9_]+`?\.)?`?([a-zA-Z0-9_]+)`?$/', $selectField, $plain)) {
        $selectAliases[] = $plain[1];
      }
    }
    if (
      $requestedSort !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $requestedSort)
      && (in_array($requestedSort, $columns, true) || in_array($requestedSort, $selectAliases, true))
    ) {
      $hasRequestedSort = true;
      $orderBy = in_array($requestedSort, $columns, true) && !empty($profile['join'])
        ? "`$table`.`$requestedSort` $requestedDirection"
        : "`$requestedSort` $requestedDirection";
    }

    // extract nama kolom dari order_by
    preg_match('/`?([a-zA-Z0-9_]+)`?/i', $orderBy, $match);

    $orderColumn = $match[1] ?? $primaryKey;

    // jika kolom tidak ada di tabel maka fallback
    $knownJoinTables = array_column($profile['join'] ?? [], 'table');
    $qualifiedJoinOrder = false;
    $qualifiedBaseOrder = false;
    if (preg_match('/^`?([a-zA-Z0-9_]+)`?\.`?([a-zA-Z0-9_]+)`?\s+(ASC|DESC)$/i', trim($orderBy), $orderMatch)) {
      $qualifiedJoinOrder = in_array($orderMatch[1], $knownJoinTables, true);
      $qualifiedBaseOrder = $orderMatch[1] === $table && in_array($orderMatch[2], $columns, true);
    }

    if (!in_array($orderColumn, $columns) && !$qualifiedJoinOrder && !$qualifiedBaseOrder) {

      $orderBy = "`$primaryKey` DESC";
    }
    // A joined lookup can contain several `id` columns. Qualify a plain
    // configured base-table sort just as we already do for browser sorting.
    if (!empty($profile['join']) && preg_match('/^`?([a-zA-Z0-9_]+)`?\s+(ASC|DESC)$/i', trim($orderBy), $plainOrder)
        && in_array($plainOrder[1], $columns, true)) {
      $orderBy = "`$table`.`{$plainOrder[1]}` {$plainOrder[2]}";
    }

    // The hierarchy is server-owned; browser sorting still overrides it.
    if (!$hasRequestedSort && $table === 'db_asn_pemda_neo'
        && ($modeConfig['default_sort'] ?? '') === 'opd_jabatan') {
      require_once __DIR__ . '/AsnTableOrderService.php';
      $orderBy = AsnTableOrderService::sql();
    }

    /* ======================================================
        1️⃣1️⃣ TOTAL DATA
        ====================================================== */

    // hitung total data untuk pagination
    $total = $this->db->query(

      "SELECT COUNT(*) as total
                FROM `$table`
                $joinSQL
                $where",

      $params

    )->fetch()['total'] ?? 0;



    /* ======================================================
        1️⃣2️⃣ AMBIL DATA
        ====================================================== */

    // query data utama
    $rows = $this->db->query(

      "SELECT $select
                FROM `$table`
                $joinSQL
                $where
                ORDER BY $orderBy
                LIMIT $offset, $limit",

      $params

    )->fetchAll();



    if (AsnHistoryService::isHistory($table) && $rows) {
      $ids = array_values(array_unique(array_map('intval', array_column($rows, 'pegawai_id'))));
      $marks = implode(',', array_fill(0, count($ids), '?'));
      $employees = array_column($this->db->query("SELECT id,nama,gelar_depan,gelar,nip,kd_wilayah,kd_opd FROM db_asn_pemda_neo WHERE id IN ($marks)", $ids)->fetchAll(), null, 'id');
      $current = []; $today = AsnHistoryService::today();
      foreach ($employees as $e) {
        $end = $table === AsnHistoryService::JOB ? ' AND (tanggal_selesai IS NULL OR tanggal_selesai>=?)' : '';
        $args = [$e['id'], $e['kd_wilayah'], $e['kd_opd'], $today, $today]; if ($end) $args[]=$today;
        $r=$this->db->query("SELECT id FROM $table WHERE pegawai_id=? AND kd_wilayah=? AND kd_opd=? AND is_deleted=0 AND disable=0 AND tmt<=? AND (tanggal_sk IS NULL OR tanggal_sk<=?)$end ORDER BY tmt DESC,COALESCE(tanggal_sk,tmt) DESC,id DESC LIMIT 1",$args)->fetch();
        $current[$e['id']] = (int)($r['id']??0);
      }
      foreach ($rows as &$row) {
        $e=$employees[$row['pegawai_id']]??[];
        $row['nama_pegawai']=trim(($e['gelar_depan']??'').' '.($e['nama']??''));
        if (!empty($e['gelar'])) $row['nama_pegawai'].=', '.$e['gelar'];
        $row['nip_pegawai']=$e['nip']??'';
        $row['status_riwayat']=(int)$row['id']===($current[$row['pegawai_id']]??0)?'Berlaku sekarang':((!empty($row['disable']))?'Nonaktif':(($row['tmt']>$today||($row['tanggal_sk']??'')>$today)?'Terjadwal':'Riwayat'));
      }
      unset($row);
    }

    // Aggregate RAB only for contracts on the current, already-scoped page.
    // Incomplete drafts may have RAB even though their contract value is unset.
    if ($table === 'kontrak_neo' && $rows) {
      $ids = array_map('intval', array_column($rows, 'id'));
      $marks = implode(',', array_fill(0, count($ids), '?'));
      $totals = $this->db->query("SELECT r.kontrak_id,
          SUM(CASE WHEN a.kontrak_id IS NULL OR r.urutan_addendum IS NOT NULL THEN 1 ELSE 0 END) jumlah_rab,
          SUM(r.jumlah_hps) estimasi_hps_rab,
          SUM(CASE WHEN a.kontrak_id IS NULL THEN r.jumlah_negoisasi ELSE r.jumlah_addendum END) estimasi_nego_rab
          FROM rab_paket_neo r LEFT JOIN kontrak_addendum_berlaku_neo a ON a.kontrak_id=r.kontrak_id
          WHERE r.is_deleted=0 AND r.kontrak_id IN ($marks) GROUP BY r.kontrak_id", $ids)->fetchAll();
      $byId = array_column($totals, null, 'kontrak_id');
      foreach ($rows as &$row) $row += $byId[$row['id']] ?? ['jumlah_rab'=>0,'estimasi_hps_rab'=>0,'estimasi_nego_rab'=>0];
      unset($row);
    }

    /* ======================================================
        1️⃣3️⃣ RESPONSE JSON
        ====================================================== */

    return JsonResponse::success(

      "Data berhasil ditampilkan",

      [
        'total' => (int)$total,
        'page' => $page,
        'limit' => $limit,
        'primary_key' => $primaryKey
      ],

      $rows
    );
  }
  // =======================================
  // FUNCTION: APPLY WHERE RECURSIVE
  // =======================================
  private function inheritMasterBiayaScope(array $data): array
  {
    $masterId = (int)($data['master_biaya_id'] ?? 0);
    if ($masterId <= 0) {
      throw new Exception('Standar biaya wajib dipilih');
    }

    $master = $this->db->query(
      "SELECT kd_wilayah, peraturan_id
       FROM master_biaya
       WHERE id = ? AND is_deleted = 0
       LIMIT 1",
      [$masterId]
    )->fetch();

    if (!$master) {
      throw new Exception('Standar biaya tidak ditemukan atau sudah dihapus');
    }

    $data['kd_wilayah'] = $master['kd_wilayah'];
    $data['peraturan_id'] = $master['peraturan_id'];

    return $data;
  }

  private function applyWhere($query, $conditions)
  {
    foreach ($conditions as $key => $value) {

      // ===============================
      // CASE 1: LOGIC GROUP (AND / OR)
      // ===============================
      if ($key === 'AND' && is_array($value)) {

        $query->where(function ($q) use ($value) {
          foreach ($value as $cond) {
            $this->applyWhere($q, $cond); // recursive
          }
        });
      } elseif ($key === 'OR' && is_array($value)) {

        $query->where(function ($q) use ($value) {
          foreach ($value as $cond) {
            $q->orWhere(function ($sub) use ($cond) {
              $this->applyWhere($sub, $cond); // recursive OR
            });
          }
        });
      }

      // ===============================
      // CASE 2: OPERATOR CUSTOM
      // ===============================
      elseif (strpos($key, ' ') !== false) {

        list($col, $op) = explode(' ', $key, 2);

        $query->where($col, $op, $value); // support > < LIKE
      }

      // ===============================
      // CASE 3: NORMAL WHERE
      // ===============================
      else {

        $query->where($key, $value); // default AND
      }
    }
  }
  /* =========================================================
GET ALL RAW DATA (UNTUK EXPORT / REPORT)
========================================================= */
  private function getAllRaw(
    string $table,
    array $profile,
    array $request,
    string $mode
  ): array {
    $profile['join'] = $profile['list_join'] ?? $profile['join'] ?? [];

    $modeConfig = $profile['modes'][$mode]
      ?? $profile['modes']['default']
      ?? [];

    $select = $modeConfig['select'] ?? ['*'];
    $selectClause = implode(',', $select);

    list($userWhere, $userParams) = $this->applyUserScope($table);

    $joinSql = '';
    if (!empty($profile['join'])) {
      foreach ($profile['join'] as $join) {
        if (!empty($join['table']) && !empty($join['on'])) {
          if($table==='master_biaya_akun'&&$join['table']==='akun_neo'){
            $joinSql .= ' LEFT JOIN akun_neo ON akun_neo.id=(SELECT account_ref.id FROM akun_neo account_ref WHERE account_ref.kode=master_biaya_akun.kd_akun AND account_ref.is_deleted=0 ORDER BY account_ref.id DESC LIMIT 1) ';
          }else $joinSql .= " LEFT JOIN `{$join['table']}` ON {$join['on']} ";
        }
      }
      $userWhere = array_map(
        fn($condition) => $this->qualifyBaseTableColumns($condition, $table),
        $userWhere
      );
    }

    if($table==='master_biaya_akun'){
      $userWhere[]='master_biaya_akun.is_deleted=0 AND master_biaya.is_deleted=0';
      if(!empty($this->user['tahun'])){$userWhere[]='master_biaya.tahun=?';$userParams[]=$this->user['tahun'];}
      if(in_array($request['req']??null,['ssh','sbu','asb','hspk'],true)){$userWhere[]='master_biaya.tipe=?';$userParams[]=$request['req'];}
    }
    $profileWhere = array_merge($profile['where'] ?? [], $modeConfig['where'] ?? []);
    if ($profileWhere) {
      list($extraWhere, $extraParams) = $this->meta()->buildWhere(
        $profileWhere,
        $this->getTableColumns($table),
        $table,
        fn($field, $value, $targetTable) =>
        $this->resolver()->resolveField($field, $value, $targetTable, $this->user, $this->activeProfileKey)
      );
      if ($extraWhere) {
        $userWhere[] = !empty($profile['join'])
          ? $this->qualifyBaseTableColumns($extraWhere, $table)
          : $extraWhere;
        $userParams = array_merge($userParams, $extraParams);
      }
    }

    $where = !empty($userWhere)
      ? 'WHERE ' . implode(' AND ', $userWhere)
      : '';

    $primaryKey = $this->getPrimaryKey($table);

    $query = "
        SELECT $selectClause
        FROM `$table`
        $joinSql
        $where
        ORDER BY `$table`.`$primaryKey` DESC
    ";

    return $this->db->query($query, $userParams)->fetchAll();
  }

  /* =========================================================
EXPORT ENGINE
========================================================= */
  private function export(
    string $table,
    array $profile,
    array $request,
    string $mode
  ): string {

    $this->authorize('view', $table);

    $rows = $this->getAllRaw($table, $profile, $request, $table==='kontrak_neo'?'export':$mode);

    // 🔥 Jika kosong tetap success tapi beri pesan
    if (empty($rows)) {
      return JsonResponse::success(
        "Data kosong",
        [
          'total' => 0
        ],
        []
      );
    }

    return JsonResponse::success(
      "Data export berhasil",
      [
        'total' => count($rows)
      ],
      $rows
    );
  }

  /* =========================================================
APPLY USER SCOPE (ROLE AWARE FULL IDENTIK)
========================================================= */
  /* =========================================================
APPLY USER SCOPE (LOGIC TIDAK DIUBAH)
HANYA PERIODE AKTIF DI-CACHE
========================================================= */
  private function applyUserScope(string $table): array
  {
    $role = $this->user['type_user'] ?? 'viewer';
    $isPersonnelTable = in_array($table, OpdMenuAccess::PERSONNEL_TABLES, true);

    if ($role === 'super_admin' && empty($this->user['scope_selected'])) {
      return [[], []];
    }

    $columns = $this->getTableColumns($table);

    $whereParts = [];
    $params     = [];

    if (in_array($role, ['admin_wilayah', 'tapd'], true)) {

      if (in_array('kd_wilayah', $columns)) {
        $whereParts[] = "`kd_wilayah` = ?";
        $params[] = $this->user['kd_wilayah'] ?? null;
      }
    }

    if ($role === 'tapd' && $isPersonnelTable && in_array('kd_opd', $columns, true)) {
      $opds = array_values(array_unique(array_filter([
        $this->user['registered_kd_opd'] ?? null,
        !empty($this->user['scope_selected']) ? ($this->user['kd_opd'] ?? null) : null,
        'BUPATI',
        'SETDA'
      ], static fn($value) => $value !== null && $value !== '' && $value !== '0')));
      if ($opds) {
        $whereParts[] = '`kd_opd` IN (' . implode(',', array_fill(0, count($opds), '?')) . ')';
        array_push($params, ...$opds);
      } else {
        $whereParts[] = '1=0';
      }
    } elseif (in_array($role, ['super_admin', 'admin_wilayah', 'tapd'], true) && !empty($this->user['scope_selected'])) {
      if (in_array('kd_opd', $columns)) {
        $whereParts[] = "`kd_opd` = ?";
        $params[] = $this->user['kd_opd'];
      }
      if ($role === 'super_admin' && in_array('kd_wilayah', $columns)) {
        $whereParts[] = "`kd_wilayah` = ?";
        $params[] = $this->user['kd_wilayah'];
      }
    }

    if (in_array($role, ['admin_opd', 'kepala_opd', 'pa_kpa', 'ppk', 'pptk', 'ppk_skpd', 'bendahara', 'pejabat_pengadaan', 'pokja_ulp', 'staf_opd', 'editor', 'viewer', 'user'], true)) {

      if (in_array('kd_opd', $columns)) {
        $whereParts[] = "`kd_opd` = ?";
        $params[] = $this->user['kd_opd'] ?? null;
      }

      if (in_array('kd_wilayah', $columns)) {
        $whereParts[] = "`kd_wilayah` = ?";
        $params[] = $this->user['kd_wilayah'] ?? null;
      }

      if (!AsnHistoryService::isHistory($table) && in_array('tahun', $columns) && isset($this->user['tahun'])) {
        $whereParts[] = "`tahun` = ?";
        $params[] = $this->user['tahun'];
      }

      // Renstra has its own selected multi-year period. A row from the OPD's
      // historical period must remain openable from the history list.
      if ($table !== 'renstra_neo' && in_array('periode_id', $columns)) {

        $periodeAktif = $this->getPeriodeAktif();

        if ($periodeAktif) {
          $whereParts[] = "`periode_id` = ?";
          $params[] = $periodeAktif['id'];
        }
      }

      if (UserSubActivityAssignments::isScoped($this->user) && in_array('kd_sub_keg', $columns, true)) {
        $assignments = (new UserSubActivityAssignments($this->db))->activeCodes($this->user);
        if (!$assignments) {
          $whereParts[] = '1=0';
        } else {
          $whereParts[] = '`kd_sub_keg` IN (' . implode(',', array_fill(0, count($assignments), '?')) . ')';
          array_push($params, ...$assignments);
        }
      }
    }

    return [$whereParts, $params];
  }

  /* =========================================================
CACHE OPTIMIZATION SECTION
========================================================= */

  private function getTableColumns(string $table): array
  {
    if (isset(self::$columnCache[$table])) {
      return self::$columnCache[$table];
    }

    /* =========================================================
        AMBIL KOLOM TABEL DARI DATABASE
        ========================================================= */

    $stmt = $this->db->query("
    SELECT COLUMN_NAME AS Field
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = ?
", [$table]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================================================
JIKA KOLOM TIDAK DITEMUKAN
========================================================= */

    if (empty($rows)) {

      throw new Exception(
        "Kolom tabel `$table` tidak ditemukan pada database aktif."
      );
    }

    /* =========================================================
AMBIL FIELD NAME
========================================================= */

    self::$columnCache[$table] = array_column($rows, 'Field');

    return self::$columnCache[$table];
  }

  /* =========================================================
HYBRID VALIDATION ENGINE (FULL IDENTIK)
========================================================= */
  private function validate(array $data, string $table, array $profile, $currentId = null): array
  {
    $errors = [];

    $customRules = $profile['validation'] ?? [];
    $schemaRules = $this->buildRulesFromSchema($table);

    $rules = array_merge($schemaRules, $customRules);

    foreach ($rules as $field => $fieldRules) {

      $value = $data[$field] ?? null;

      foreach ($fieldRules as $rule) {

        if ($rule === 'required' && ($value === null || $value === '')) {
          $errors[$field] = "$field wajib diisi";
        }

        if ($rule === 'numeric' && !empty($value) && !is_numeric($value)) {
          $errors[$field] = "$field harus berupa angka";
        }

        if ($rule === 'email' && !empty($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
          $errors[$field] = "$field tidak valid";
        }
        //rule validasi
        if ($rule === 'unique' && ($value !== null && $value !== '')) {

          $primaryKey = $this->getPrimaryKey($table);

          if ($currentId) {
            $exists = $this->db->query(
              "SELECT $primaryKey FROM `$table` 
                        WHERE `$field` = ? 
                        AND `$primaryKey` != ? 
                        LIMIT 1",
              [$value, $currentId]
            )->fetch();
          } else {
            $exists = $this->db->query(
              "SELECT $primaryKey FROM `$table` 
                        WHERE `$field` = ? 
                        LIMIT 1",
              [$value]
            )->fetch();
          }

          if ($exists) {
            $errors[$field] = "$field sudah digunakan";
          }
        }
        if (str_starts_with($rule, 'max:') && !empty($value)) {

          $max = (int)explode(':', $rule)[1];

          if (strlen($value) > $max) {
            $errors[$field] = "$field maksimal $max karakter";
          }
        }
      }
    }

    return $errors;
  }

  /* =========================================================
BUILD RULE DARI SCHEMA DATABASE
========================================================= */
  private function buildRulesFromSchema(string $table): array
  {
    if (isset(self::$schemaCache[$table])) {
      return self::$schemaCache[$table];
    }

    $rules = [];
    $columns = $this->db->query("SHOW COLUMNS FROM `$table`")->fetchAll();

    foreach ($columns as $col) {

      $field = $col['Field'];
      $type  = $col['Type'];
      $null  = $col['Null'];

      $fieldRules = [];

      if ($null === 'NO' && $field !== 'id' && $col['Default'] === null && !str_contains($col['Extra'] ?? '', 'auto_increment')) {
        $fieldRules[] = 'required';
      }

      if (str_contains($type, 'int') || str_contains($type, 'decimal')) {
        $fieldRules[] = 'numeric';
      }

      if (preg_match('/varchar\((\d+)\)/', $type, $match)) {
        $fieldRules[] = 'max:' . $match[1];
      }

      if (!empty($fieldRules)) {
        $rules[$field] = $fieldRules;
      }
    }

    self::$schemaCache[$table] = $rules;

    return $rules;
  }
  /**
   * ======================================================
   * LOAD DROPDOWN ENGINE (FINAL STABLE ARCHITECTURE)
   * ======================================================
   *
   * fitur:
   * - membaca profile dropdown
   * - membaca relations parent dari profile
   * - filter scope profile
   * - search dropdown
   * - pivot filter ssh/sbu/asb/hspk
   * - limit dropdown
   * - memastikan value edit tetap muncul
   * - filter disable otomatis
   */

  // ======================================================
  // ROUTER DROPDOWN
  // ======================================================

  // ======================================================
  // ROUTER DROPDOWN
  // ======================================================

  private function loadDropdown($profileKey, $parentValue = null, $kdAkun = null)
  {
    if ($parentValue === null) {

      if (isset($_POST['parent_value'])) {
        $parentValue = $_POST['parent_value'];
      }

      /* fallback untuk sistem SPA yang kirim value */ elseif (isset($_POST['parent'])) {
        $parentValue = $_POST['parent'];
      }
    }
    // =====================================================
    // HIERARCHY ENGINE UNTUK SIPD
    // =====================================================
    $req = $_POST['req'] ?? null;

    // 🔥 FIX AMAN
    if ($req === null && isset($_POST['filters'])) {
      $decoded = json_decode($_POST['filters'], true);

      if (isset($decoded['level'])) {
        $req = $decoded['level'];
      }
    }

    $filters = $_POST['filters'] ?? null; // ✅ WAJIB // // jangan overwrite
    $req     = $_POST['req'] ?? $req;         // //
    // ======================================================
    // 🔥 TAMBAHAN MODE + ID + SEARCH
    // ======================================================
    $mode = $_POST['mode'] ?? null;
    $id   = $_POST['id'] ?? $_POST['id_row'] ?? null; // // 🔥 FIX: ambil dari id_row juga

    // Jalur generik mampu menampilkan nilai aktif di luar 20 hasil pertama dan
    // membentuk label gabungan dari tabel join. Gunakan jalur yang sama saat
    // edit agar opsi tidak berubah menjadi ID mentah.
    if ($mode === 'edit' && !empty($id)) {
      $_POST['value'] = $_POST['value'] ?? $id;
      $mode = null;
    }

    // 🔥 NORMALISASI
    if (!$id && empty($_POST['value'])) {
      $mode = null; // // tetap sama
    }
    $search = $_POST['search'] ?? null; // // keyword search
    $limit  = $_POST['limit'] ?? 20; // // default limit
    // ======================================================
    // 🔥 MODE EDIT → AMBIL WINDOW DATA BERDASARKAN ID
    // ======================================================
    if ($mode === 'edit' && !empty($id)) {

      // ==========================================
      // 🔥 AMBIL PROFILE & TABLE NYATA
      // ==========================================
      $profile = $this->profiles[$profileKey]; // //
      $table   = $profile['table']; // //

      $primaryKey = $this->getPrimaryKey($table); // //

      // ==========================================
      // 🔥 AMBIL DATA CURRENT (ID → KODE)
      // ==========================================
      $current = $this->db->query(
        "SELECT * FROM `$table`
     WHERE `$primaryKey` = ?
     LIMIT 1",
        [$id]
      )->fetch(); // //

      if (!$current) {
        return JsonResponse::success("Dropdown kosong", [], []);
      }

      // ==========================================
      // 🔥 FIELD DROPDOWN
      // ==========================================
      $valueField = $profile['dropdown']['value'] ?? $primaryKey; // //

      $currentValue = $current[$valueField] ?? null; // //

      // ==========================================
      // 🔥 HITUNG WINDOW
      // ==========================================
      $limit = (int)($_POST['limit'] ?? 5); // //
      $a = $limit - 1; // //
      $b = (int)floor($a / 2); // //

      // ==========================================
      // 🔥 APPLY SCOPE (WAJIB)
      // ==========================================
      list($scopeWhere, $scopeParams) =
        $this->resolveScope($table, $profile, 'dropdown'); // //

      $whereBase = $scopeWhere; // //
      $paramsBase = $scopeParams; // //

      // ==========================================
      // 🔥 LEVEL FILTER (JIKA ADA)
      // ==========================================
      if (isset($current['level'])) {
        $whereBase[] = "`level` = ?"; // //
        $paramsBase[] = $current['level']; // //
      }

      // ==========================================
      // 🔥 BEFORE
      // ==========================================
      $before = $this->db->query(
        "SELECT `$valueField` AS value, `$valueField` AS text
     FROM `$table`
     WHERE `$valueField` < ?
     " . (!empty($whereBase) ? " AND " . implode(" AND ", $whereBase) : "") . "
     ORDER BY `$valueField` DESC
     LIMIT $b",
        array_merge([$currentValue], $paramsBase)
      )->fetchAll(); // //

      // ==========================================
      // 🔥 AFTER
      // ==========================================
      $after = $this->db->query(
        "SELECT `$valueField` AS value, `$valueField` AS text
          FROM `$table`
          WHERE `$valueField` > ?
          " . (!empty($whereBase) ? " AND " . implode(" AND ", $whereBase) : "") . "
          ORDER BY `$valueField` ASC
          LIMIT $b",
        array_merge([$currentValue], $paramsBase)
      )->fetchAll(); //

      // ==========================================
      // 🔥 FINAL MERGE
      // ==========================================
      $rows = array_merge(
        array_reverse($before),
        [[
          'value' => $currentValue,
          'text'  => $current[$profile['dropdown']['label'] ?? 'nama'] ?? $currentValue
        ]],
        $after
      );

      return JsonResponse::success(
        "Dropdown loaded (edit window)",
        [],
        $rows
      );
    }
    if ($filters && $mode !== 'edit') {

      $decoded = json_decode($filters, true);



      return $this->loadDropdownGeneric($profileKey, $parentValue, $filters);
    }

    // Dropdown sub-kegiatan Renstra menerima ID kegiatan Renstra dari form,
    // sedangkan hierarchy rekening_kegiatan berelasi melalui kode kegiatan.
    if (
      $parentValue !== null && $parentValue !== ''
      && !empty($this->profiles[$profileKey]['dropdown_parent_lookup'])
    ) {
      $lookup = $this->profiles[$profileKey]['dropdown_parent_lookup'];
      $lookupTable = $lookup['table'] ?? null;
      $lookupKey = $lookup['key'] ?? null;
      $lookupValue = $lookup['value'] ?? null;

      if ($lookupTable && $lookupKey && $lookupValue) {
        $parentRow = $this->db->query(
          "SELECT `$lookupValue` FROM `$lookupTable` WHERE `$lookupKey` = ? LIMIT 1",
          [$parentValue]
        )->fetch();
        $parentValue = $parentRow[$lookupValue] ?? null;
      }

      if ($parentValue === null || $parentValue === '') {
        return JsonResponse::success("Dropdown kosong", [], []);
      }

      return $this->loadDropdownGeneric($profileKey, $parentValue);
    }

    if ($parentValue !== null && $parentValue !== '') {
      return $this->loadDropdownHierarchy($parentValue, $req);
    }

    // =====================================================
    // GENERIC DROPDOWN ENGINE
    // =====================================================

    return $this->loadDropdownGeneric($profileKey, $parentValue);
  }

  /* =========================================================
  UTIL: GET PROFILE BY TABLE
  ========================================================= */
  public function getProfileByTable(string $table): array
  {
    if (
      $this->activeProfileKey !== null
      && isset($this->profiles[$this->activeProfileKey])
      && ($this->profiles[$this->activeProfileKey]['table'] ?? null) === $table
    ) {
      return $this->profiles[$this->activeProfileKey];
    }
    foreach ($this->profiles as $profile) {
      if (($profile['table'] ?? '') === $table) {
        return $profile;
      }
    }
    return [];
  }

  /* =========================================================
UTIL: GET PRIMARY KEY
========================================================= */
  private function getPrimaryKey(string $table): string
  {
    $profile = $this->getProfileByTable($table);
    return $profile['primary_key'] ?? 'id';
  }

  /* =========================================================
UTIL: CHECK ACCESS WITH SCOPE
========================================================= */
  private function checkAccess(string $table, $id): bool
  {
    $primaryKey = $this->getPrimaryKey($table);

    list($scopeWhere, $scopeParams) = $this->applyUserScope($table);

    $whereParts = array_merge(["`$primaryKey` = ?"], $scopeWhere);
    $params     = array_merge([$id], $scopeParams);

    $where = "WHERE " . implode(" AND ", $whereParts);

    $row = $this->db->query(
      "SELECT `$primaryKey` FROM `$table` $where LIMIT 1",
      $params
    )->fetch();

    return (bool)$row;
  }
  private function auditRow(string $table, int|string $id): ?array
  {
    return $this->db->query("SELECT * FROM `$table` WHERE id=? FOR UPDATE", [$id])->fetch() ?: null;
  }

  private function logActivity(
    string $table,
    int|string $recordId,
    string $action,
    ?array $before = null,
    ?array $after = null
  ): void {
    // log_activity uses numeric IDs. Do not coerce code-based keys or record messages.
    if (CrudHistoryService::isMessageTable($table) || !ctype_digit((string)$recordId)) return;
    $json = static function (?array $row): ?string {
      if ($row === null) return null;
      $value = json_encode($row, JSON_UNESCAPED_UNICODE);
      return $value !== false && strlen($value) <= 1048576 ? $value : null;
    };
    $this->db->insert('log_activity', [
      'table_name' => $table,
      'record_id' => $recordId,
      'action' => $action,
      'old_data' => $json($before),
      'new_data' => $json($after),
      'username' => mb_substr((string)($this->user['username'] ?? 'system'), 0, 100),
      'created_at' => date('Y-m-d H:i:s'),
    ]);
  }
  /* =========================================================
UTIL: CEK APAKAH TABEL ADA
========================================================= */
  private function tableExists(string $table): bool
  {
    $result = $this->db->query(
      "SELECT 1
       FROM information_schema.tables
       WHERE table_schema = DATABASE()
         AND table_name = ?
       LIMIT 1",
      [$table]
    )->fetch();

    return (bool)$result;
  }
  /* =========================================================
TRANSACTION WRAPPER (FIXED VERSION)
---------------------------------------------------------
Perbaikan:
1. Menggunakan PDO native transaction API
2. Mencegah nested transaction error
3. Lebih aman untuk concurrency
========================================================= */
  private function runTransaction(callable $callback)
  {
    $ownsTransaction = !$this->db->inTransaction();
    try {

      /* =========================================
        1️⃣ MULAI TRANSACTION PDO
        ========================================= */

      // gunakan PDO beginTransaction
      // lebih aman dibanding START TRANSACTION SQL
      if ($ownsTransaction) $this->db->begin();

      /* =========================================
        2️⃣ JALANKAN LOGIC CALLBACK
        ========================================= */

      // callback biasanya berisi insert/update/delete
      $result = $callback();

      /* =========================================
        3️⃣ COMMIT TRANSACTION
        ========================================= */

      // jika tidak ada exception
      if ($ownsTransaction) $this->db->commit();

      // kembalikan hasil callback
      return $result;
    } catch (\Throwable $e) {

      /* =========================================
        4️⃣ ROLLBACK JIKA ERROR
        ========================================= */

      // batalkan semua query dalam transaction
      if ($ownsTransaction) $this->db->rollback();

      // lempar kembali error agar layer atas tahu
      throw $e;
    }
  }
  /* =========================================================
SAFE INSERT ENGINE
---------------------------------------------------------
Menangkap duplicate key error dari MySQL
SQLSTATE 23000
========================================================= */
  private function insertSafe(string $table, array $data)
  {
    try {

      /* =========================================
        1️⃣ LAKUKAN INSERT NORMAL
        ========================================= */

      $this->db->insert($table, $data);

      /* =========================================
        2️⃣ RETURN LAST INSERT ID
        ========================================= */

      return $this->db->lastInsertId();
    } catch (PDOException $e) {

      /* =========================================
        3️⃣ DETEKSI DUPLICATE KEY
        ========================================= */

      // SQLSTATE 23000 = duplicate constraint
      if ($e->getCode() === '23000') {

        throw new Exception(
          "Data sudah ada (duplicate key constraint)."
        );
      }

      // lempar error lain
      throw $e;
    }
  }

  private function getPeriodeAktif(): ?array
  {
    if ($this->periodeAktifCache !== null) {
      return $this->periodeAktifCache;
    }

    $kd_wilayah = $this->user['kd_wilayah'] ?? null;

    if (!$kd_wilayah) {
      return null;
    }

    $this->periodeAktifCache = $this->db->query("
        SELECT id
        FROM periode_rpjmd
        WHERE kd_wilayah = ?
        AND status_aktif = 1
        LIMIT 1
    ", [$kd_wilayah])->fetch();

    return $this->periodeAktifCache;
  }
  /* =========================================================
NORMALIZE HEADER XLSX → snake_case
========================================================= */
  private function normalizeHeader(?string $header): string
  {
    if ($header === null) {
      return '';
    }

    $header = trim($header);

    if ($header === '') {
      return '';
    }

    return strtolower(
      preg_replace('/[^a-z0-9_]/', '', $header)
    );
  }
  /* =========================================================
VALIDASI IMPORT PERMISSION
========================================================= */
  private function validateImportPermission(string $table): void
  {
    $role = $this->user['type_user'] ?? 'viewer';

    $restricted = [
      'urusan',
      'bidang',
      'program',
      'kegiatan',
      'sub_kegiatan'
    ];

    if ($role === 'admin_opd' && in_array($table, $restricted)) {
      throw new Exception("Admin OPD tidak diperbolehkan import tabel master.");
    }
  }
  // ======================================================
  // VALIDASI DUPLICATE BERDASARKAN RULE PROFILE
  // - 'not_duplicate' => ['kode','kd_wilayah','peraturan_id']
  // ======================================================
  private function validateDuplicate(string $table, array $data): void
  {
    // ambil konfigurasi profile tabel
    $profile = $this->getProfileByTable($table);

    // jika tabel tidak memiliki rule duplicate
    if (empty($profile['not_duplicate'])) {

      // maka tidak dilakukan validasi
      return;
    }

    // ambil daftar field yang tidak boleh duplicate
    $fields = $profile['not_duplicate'];

    // array untuk menyimpan kondisi WHERE
    $whereParts = [];

    // parameter query
    $params = [];

    // loop semua field rule duplicate
    foreach ($fields as $field) {

      // jika field tidak ada pada data
      if (!isset($data[$field])) {

        // lempar error
        throw new Exception(
          "Field {$field} wajib ada untuk validasi duplicate."
        );
      }

      // tambahkan kondisi where
      $whereParts[] = "`$field` = ?";

      // tambahkan parameter
      $params[] = $data[$field];
    }

    // ambil primary key tabel
    $primaryKey = $this->getPrimaryKey($table);

    // jalankan query cek duplicate
    // ==========================================================
    // VALIDASI DUPLICATE DENGAN ROW LOCK
    // ----------------------------------------------------------
    // menggunakan SELECT ... FOR UPDATE agar request paralel
    // tidak dapat melewati validasi duplicate secara bersamaan
    // ==========================================================

    // // jika ada id_row (edit mode), exclude row itu sendiri
    if (!empty($data[$primaryKey])) {

      $whereParts[] = "`$primaryKey` != ?"; // // exclude current row
      $params[] = $data[$primaryKey]; // // ambil id dari request
    }

    // // jalankan query duplicate
    $exists = $this->db->query(
      "SELECT `$primaryKey`
   FROM `$table`
   WHERE " . implode(" AND ", $whereParts) . "
   LIMIT 1
   FOR UPDATE",
      $params
    )->fetch();

    // // hanya error jika benar-benar row lain
    if ($exists) {
      throw new Exception(
        "Duplicate data terdeteksi pada kombinasi: "
          . implode(', ', $fields)
      );
    }
  }
  /* =========================================================
VALIDASI HIERARKI & DEPENDENSI LINTAS TABEL
-----------------------------------------------------
Tujuan:
- Memastikan parent record benar-benar ada
- Mencegah orphan record
- Memastikan scope wilayah + peraturan konsisten
========================================================= */
  private function applyRekeningHierarchy(array &$data, ?string $level): ?string
  {
    $parents = [
      'urusan' => null,
      'bidang' => 'urusan',
      'program' => 'bidang',
      'kegiatan' => 'program',
      'sub_kegiatan' => 'kegiatan'
    ];

    if (!array_key_exists($level, $parents)) {
      return JsonResponse::error('Jenis nomenklatur referensi tidak valid');
    }

    $data['level'] = $level;
    $kode = trim((string)($data['kode'] ?? ''));
    if ($kode === '') return JsonResponse::error('Kode nomenklatur wajib diisi');

    if ($level === 'urusan') {
      $data['parent_kode'] = null;
      return null;
    }

    $parentKode = trim((string)($data['parent_kode'] ?? ''));
    if ($parentKode === '') return JsonResponse::error('Nomenklatur induk wajib dipilih');

    $parent = $this->db->query(
      "SELECT kode, level, peraturan_id FROM rekening_kegiatan WHERE kode = ? AND level = ? AND status = 1 LIMIT 1",
      [$parentKode, $parents[$level]]
    )->fetch();

    if (!$parent) {
      return JsonResponse::error('Nomenklatur induk tidak sesuai dengan tingkat ' . $parents[$level]);
    }

    if (!str_starts_with($kode, $parentKode . '.')) {
      return JsonResponse::error('Kode harus merupakan turunan dari kode induk ' . $parentKode);
    }

    if (
      !empty($data['peraturan_id']) && !empty($parent['peraturan_id']) &&
      (int)$data['peraturan_id'] !== (int)$parent['peraturan_id']
    ) {
      return JsonResponse::error('Induk dan turunan harus berasal dari peraturan yang sama');
    }

    return null;
  }

  private function validateHierarchy(string $table, array $data): void
  {
    /* ======================================================
1️⃣ DEFINISI RULE HIERARKI
------------------------------------------------------
menentukan parent table dan cara validasi relasinya
====================================================== */
    $rules = [

      // Struktur SIPD nasional
      'bidang' => [
        'parent_table' => 'urusan',
        'match' => ['urusan_id' => 'id']
      ],

      'program' => [
        'parent_table' => 'bidang',
        'match' => ['bidang_id' => 'id']
      ],

      'kegiatan' => [
        'parent_table' => 'program',
        'match' => ['program_id' => 'id']
      ],

      'sub_kegiatan' => [
        'parent_table' => 'kegiatan',
        'match' => ['kode_kegiatan' => 'kode']
      ],

      // Renstra
      'renstra_neo' => [
        'parent_table' => 'periode_rpjmd',
        'match' => ['periode_id' => 'id']
      ],

      // Renja
      'renja_neo' => [
        'parent_table' => 'renstra_neo',
        'match_scope' => ['kd_opd', 'kd_wilayah'],
        'period_scope' => [
          'child_year' => 'tahun',
          'parent_period' => 'periode_id',
          'period_table' => 'periode_rpjmd',
          'period_key' => 'id',
          'period_start' => 'periode_mulai',
          'period_end' => 'periode_selesai'
        ]
      ],

      'renja_p_neo' => [
        'parent_table' => 'renja_neo',
        'match_scope' => ['tahun', 'kd_opd', 'kd_wilayah']
      ],

      'rka_neo' => [
        'parent_table' => 'renja_neo',
        'match_scope' => ['tahun', 'kd_opd', 'kd_wilayah']
      ],

      'rka_p_neo' => [
        'parent_table' => 'renja_p_neo',
        'match_scope' => ['tahun', 'kd_opd', 'kd_wilayah']
      ],

      // DPA
      'dpa_neo' => [
        'parent_table' => 'renja_neo',
        'match_scope' => ['tahun', 'kd_opd', 'kd_wilayah']
      ],

      'dppa_neo' => [
        'parent_table' => 'rka_p_neo',
        'match_scope' => ['tahun', 'kd_opd', 'kd_wilayah']
      ],
    ];

    /* ======================================================
2️⃣ JIKA TABEL TIDAK PUNYA RULE → SKIP
====================================================== */
    if (!isset($rules[$table])) {
      return;
    }

    $rule   = $rules[$table];
    $parent = $rule['parent_table'];

    /* ======================================================
3️⃣ VALIDASI FOREIGN KEY MATCH
------------------------------------------------------
contoh:
program.bidang_id harus ada di tabel bidang
====================================================== */
    if (isset($rule['match'])) {

      foreach ($rule['match'] as $childField => $parentField) {

        // field child wajib ada
        if (empty($data[$childField])) {
          throw new Exception("Field $childField wajib diisi.");
        }

        // ambil kolom parent table
        $parentColumns = $this->getTableColumns($parent);

        // base query
        $where  = ["`$parentField` = ?"];
        $params = [$data[$childField]];

        /* ==================================================
🔥 Scope wilayah
================================================== */
        if (in_array('kd_wilayah', $parentColumns)) {

          $where[]  = "`kd_wilayah` = ?";
          $params[] = $data['kd_wilayah']
            ?? $this->user['kd_wilayah']
            ?? null;
        }

        /* ==================================================
🔥 Scope peraturan (VERSI BARU)
================================================== */
        if (in_array('peraturan_id', $parentColumns)) {

          $where[]  = "`peraturan_id` = ?";
          $params[] = $data['peraturan_id'] ?? null;
        }

        /* ==================================================
4️⃣ CEK PARENT ADA ATAU TIDAK
================================================== */
        $exists = $this->db->query(
          "SELECT id FROM `$parent`
WHERE " . implode(" AND ", $where) . "
LIMIT 1",
          $params
        )->fetch();

        if (!$exists) {
          throw new Exception(
            "Parent di tabel $parent belum tersedia."
          );
        }
      }
    }

    /* ======================================================
5️⃣ VALIDASI SCOPE MATCH
------------------------------------------------------
digunakan pada relasi non-FK
contoh:
renja harus sesuai tahun + opd + wilayah
====================================================== */
    if (isset($rule['match_scope'])) {

      $where  = [];
      $params = [];

      foreach ($rule['match_scope'] as $field) {

        if (!isset($data[$field])) {
          throw new Exception("Field $field wajib ada.");
        }

        $where[]  = "`$field` = ?";
        $params[] = $data[$field];
      }

      // ambil kolom parent
      $parentColumns = $this->getTableColumns($parent);

      /* ==================================================
🔥 Scope periode tahunan
--------------------------------------------------
Renstra menyimpan periode melalui periode_id, bukan kolom tahun.
Untuk Renja, tahun harus berada di rentang periode RPJMD parent.
================================================== */
      if (isset($rule['period_scope'])) {
        $periodScope = $rule['period_scope'];
        $childYear = $periodScope['child_year'];
        $parentPeriod = $periodScope['parent_period'];
        $periodTable = $periodScope['period_table'];
        $periodKey = $periodScope['period_key'];
        $periodStart = $periodScope['period_start'];
        $periodEnd = $periodScope['period_end'];

        if (!isset($data[$childYear])) {
          throw new Exception("Field $childYear wajib ada.");
        }

        if (!in_array($parentPeriod, $parentColumns, true)) {
          throw new Exception("Kolom periode $parentPeriod tidak tersedia pada parent $parent.");
        }

        $year = filter_var($data[$childYear], FILTER_VALIDATE_INT, [
          'options' => ['min_range' => 1901, 'max_range' => 2155]
        ]);
        if ($year === false) {
          throw new Exception("Field $childYear harus berupa tahun 4 digit yang valid.");
        }

        $where[] = "`$parentPeriod` IN (
SELECT `$periodKey` FROM `$periodTable`
WHERE CAST(`$periodStart` AS UNSIGNED) <= ?
AND CAST(`$periodEnd` AS UNSIGNED) >= ?
)";
        $params[] = $year;
        $params[] = $year;
      }

      /* ==================================================
🔥 Scope peraturan versi baru
================================================== */
      if (
        in_array('peraturan_id', $parentColumns)
        && isset($data['peraturan_id'])
      ) {

        $where[]  = "`peraturan_id` = ?";
        $params[] = $data['peraturan_id'];
      }

      /* ==================================================
CEK EXIST
================================================== */
      $exists = $this->db->query(
        "SELECT id FROM `$parent`
WHERE " . implode(" AND ", $where) . "
LIMIT 1",
        $params
      )->fetch();

      if (!$exists) {
        throw new Exception(
          "Parent scope di $parent belum tersedia."
        );
      }
    }
  }
  /**
   * ============================================================
   * IMPORT STRICT ENGINE
   * ------------------------------------------------------------
   * Fungsi:
   * Mengimport data Excel ke tabel sistem secara aman.
   *
   * Fitur utama:
   * - Header validation
   * - Relation resolver
   * - Scope injection (wilayah, tahun, peraturan)
   * - Sanitasi data
   * - Duplicate validation
   * - Transaction safe
   * - Error report per baris
   *
   * Tabel yang menggunakan metode ini:
   * SSH
   * SBU
   * ASB
   * HSPK
   * ============================================================
   */
  public function importStrict($tbl, $file, $jmlHeader = 1)
  {
    if (!isset($this->profiles[$tbl])) throw new InvalidArgumentException('Profile tabel tidak ditemukan.');
    if (!is_file($file)) throw new InvalidArgumentException('File Excel tidak ditemukan.');
    $jmlHeader=(int)$jmlHeader;
    if($jmlHeader<1||$jmlHeader>50)throw new InvalidArgumentException('Baris header harus antara 1–50.');
    $profile=$this->profiles[$tbl];$table=$profile['table'];$this->activeProfileKey=$tbl;
    $this->authorize('add',$table);
    $columnMap=$this->buildColumnMap($table,$profile);
    if($tbl==='realisasi')foreach(['contract_id'=>'kontrak_id','nomor_kontrak'=>'nomor_kontrak','uraian_transaksi'=>'uraian_transaksi','uraian_progress'=>'uraian_transaksi','tahap'=>'dok','dok'=>'dok','anggaran_id'=>'id_dok_anggaran','id_dok_anggaran'=>'id_dok_anggaran']as$label=>$field)$columnMap[$this->normalizeForCompare($label)]=$field;

    $schema=[];
    foreach($this->db->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $column)$schema[$column['Field']]=$column['Type'];
    $reader=\PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file);
    // Date style is needed to distinguish Excel dates from ordinary numbers.
    $reader->setReadDataOnly(false);
    $book=$reader->load($file);
    require_once __DIR__.'/RenstraWorkbookService.php';
    if (RenstraWorkbookService::supports($tbl)
        && ($book->getSheetByName(RenstraWorkbookService::GUIDE) || $book->getSheetByName(RenstraWorkbookService::IKU_GUIDE))) {
      if ($tbl === 'iku_opd' && $book->getSheetByName(RenstraWorkbookService::GUIDE)) {
        throw new InvalidArgumentException('Impor buku kerja lengkap melalui menu Renstra.');
      }
      return $this->runTransaction(function () use ($book) {
        $workbook = new RenstraWorkbookService($this->db,$this->user);
        return $workbook->import($book,function (string $key,array $payload,?int $id,int $row): int {
          $table = $this->profiles[$key]['table'];
          $this->activeProfileKey = $key;
          $this->authorize($id === null ? 'add' : 'edit',$table);
          $request = $payload+['tbl'=>$key,'_import_row'=>$row];
          $response = $id === null
            ? $this->insert($table,$request)
            : $this->update($table,$request+['id_row'=>$id]);
          $result = json_decode($response,true);
          if (empty($result['success'])) {
            $details = empty($result['errors']) ? '' : ' '.json_encode($result['errors'],JSON_UNESCAPED_UNICODE);
            throw new InvalidArgumentException(($result['message'] ?? 'Data tidak dapat disimpan.').$details);
          }
          return $id ?? (int)$result['meta']['insert_id'];
        });
      });
    }
    $sheet=$book->getActiveSheet();
    $indicatorWorkbook = $tbl === 'iku_opd' ? new RenstraWorkbookService($this->db,$this->user) : null;
    $lastColumn=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
    $headers=[];$seen=[];
    for($c=1;$c<=$lastColumn;$c++){
      $label=trim((string)$sheet->getCell([$c,$jmlHeader])->getValue());
      if($label==='')continue;
      $key=$this->normalizeForCompare($label);
      if(!isset($columnMap[$key]))throw new InvalidArgumentException("Header Excel '$label' tidak cocok dengan kolom tabel.");
      $field=$columnMap[$key];
      if(isset($seen[$field]))throw new InvalidArgumentException("Kolom Excel '$label' muncul lebih dari satu kali.");
      $headers[$c]=$field;$seen[$field]=true;
    }
    if(!$headers)throw new InvalidArgumentException('Header Excel kosong. Pilih nomor baris header yang benar.');
    $system=['id','id_row','kd_wilayah','kd_opd','tahun','is_deleted','disable','kunci','setujui','tgl_insert','tgl_update','username_insert','username_update'];
    return $this->runTransaction(function()use($sheet,$headers,$schema,$system,$profile,$table,$tbl,$jmlHeader,$indicatorWorkbook){
      $indicatorWorkbook?->indicatorImportRequirements();
      $total=0;$success=0;$errors=[];
      for($r=$jmlHeader+1,$last=$sheet->getHighestDataRow();$r<=$last;$r++){
        $data=[];$nonEmpty=false;$counted=false;
        try{
          foreach($headers as$c=>$field){
            $cell=$sheet->getCell([$c,$r]);$raw=$cell->getValue();
            if($raw!==null&&$raw!=='')$nonEmpty=true;
            if(in_array($field,$system,true)||$raw===null||$raw==='')continue;
            if($field==='npwp'&&$cell->getDataType()===\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC)throw new InvalidArgumentException('NPWP wajib bertipe teks. Gunakan format Text lalu isi ulang NPWP lengkap.');
            $value=$cell->isFormula()?$cell->getCalculatedValue():$raw;
            if(is_string($value)&&preg_match('/^#(?:REF!|VALUE!|DIV\/0!|NAME\?|N\/A|NUM!)/',$value))throw new InvalidArgumentException("Nilai/formula kolom $field tidak valid.");
            if(preg_match('/^(?:date|datetime|timestamp)/i',$schema[$field]??'')&&is_numeric($value)){
              $value=\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$value)->format(str_starts_with(strtolower($schema[$field]),'date(')||strtolower($schema[$field])==='date'?'Y-m-d':'Y-m-d H:i:s');
            }
            $data[$field]=is_string($value)?trim($value):$value;
          }
          if(!$nonEmpty)continue;
          $total++;$counted=true;
          $this->db->query('SAVEPOINT excel_import_row');
          try{
            if(!empty($profile['import_relations']))$data=$this->resolveImportRelations($data,$profile['import_relations'],$r);
            if ($indicatorWorkbook) $data=$indicatorWorkbook->prepareStandaloneIndicator($data);
            if($table==='rekening_kegiatan'&&empty($data['level'])&&!empty($data['kode'])){ $levels=[1=>'urusan',2=>'bidang',3=>'program',5=>'kegiatan',6=>'sub_kegiatan'];$data['level']=$levels[count(explode('.',(string)$data['kode']))]??''; }
            $request=$data+['tbl'=>$tbl,'action'=>'add','_import_row'=>$r];
            // Reuse the same scope, hierarchy, date, assignment, lock and field
            // validation as the add form, including all dependent writes.
            if($tbl==='realisasi'){
              require_once __DIR__.'/KontrakRealisasiService.php';
              $delivery=new KontrakRealisasiService($this->user);$contract=(int)($data['kontrak_id']??0);
              if(!$contract&&!empty($data['nomor_kontrak']))$contract=(int)($this->db->query('SELECT id FROM kontrak_neo WHERE nomor_kontrak=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1',[$data['nomor_kontrak'],$this->user['kd_wilayah'],$this->user['kd_opd'],$this->user['tahun']])->fetch()['id']??0);
              $stage=strtolower((string)($data['dok']??''));$budget=(int)($data['id_dok_anggaran']??0);
              if(!$stage||!$budget){$matches=array_values(array_filter($delivery->contractItems($contract),fn($x)=>(empty($data['kd_sub_keg'])||$x['kd_sub_keg']===$data['kd_sub_keg'])&&(empty($data['kd_akun'])||$x['kd_akun']===$data['kd_akun'])));if(count($matches)!==1)throw new InvalidArgumentException('Isi tahap/dok dan id_dok_anggaran untuk menentukan uraian kontrak.');$stage=$matches[0]['tahap'];$budget=(int)$matches[0]['anggaran_id'];}
              $delivery->saveRealization(['contract_id'=>$contract,'tanggal'=>$data['tanggal']??'','uraian_transaksi'=>$data['uraian_transaksi']??$data['keterangan']??'','keterangan'=>$data['keterangan']??''],[['tahap'=>$stage,'anggaran_id'=>$budget,'jumlah'=>$data['jumlah']??0,'progress_fisik'=>$data['progress_fisik']??0]]);
              $response=['success'=>true];
            }else $response=json_decode($this->insert($table,$request),true);
            if(empty($response['success'])){
              $detail=$response['errors']??[];
              throw new InvalidArgumentException(($response['message']??'Data tidak dapat disimpan').($detail?' — '.json_encode($detail,JSON_UNESCAPED_UNICODE):''));
            }
            $this->db->query('RELEASE SAVEPOINT excel_import_row');$success++;
          }catch(\Throwable $e){$this->db->query('ROLLBACK TO SAVEPOINT excel_import_row');$this->db->query('RELEASE SAVEPOINT excel_import_row');throw $e;}
        }catch(\Throwable $e){
          if(!$nonEmpty)continue;
          if(!$counted)$total++;
          $errors[]=['row'=>$r,'message'=>$e->getMessage()];
        }
        unset($request);
      }
      if(!$total)throw new InvalidArgumentException('Tidak ada baris data yang dapat diimpor.');
      http_response_code(200);
      $grouped=$this->importHelper()->groupImportErrors($errors);
      $message="Impor selesai: $success dari $total baris berhasil; ".count($errors).' baris gagal.';
      return json_encode(['success'=>$success>0,'message'=>$message,'meta'=>['total'=>$total,'berhasil'=>$success,'gagal'=>count($errors)],'data'=>$grouped,'errors'=>$success===0?['file'=>array_map(fn($e)=>'Baris '.implode(', ',$e['rows']).': '.$e['message'],$grouped)]:[]],JSON_UNESCAPED_UNICODE);
    });
  }

  private function groupImportErrors(array $errors): array
  {
    $grouped = [];

    foreach ($errors as $err) {

      $msg = $err['message'];

      if (!isset($grouped[$msg])) {
        $grouped[$msg] = [
          'message' => $msg,
          'rows' => []
        ];
      }

      $grouped[$msg]['rows'][] = $err['row'];
    }

    foreach ($grouped as &$g) {
      $g['rows'] = $this->importHelper()->compressRowRanges($g['rows']); // //
    }

    return array_values($grouped);
  }
  /* =========================================================
        IMPORT STRUKTUR NASIONAL (GLOBAL HIRARKI)
        ========================================================= */
  public function importStruktur(string $filePath, int $jmlHeader = 1): string
  {
    return $this->runTransaction(function () use ($filePath, $jmlHeader) {

      $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);

      $rows = $spreadsheet
        ->getActiveSheet()
        ->toArray(null, true, true, false);

      if (count($rows) <= $jmlHeader) {
        throw new Exception("File kosong atau header tidak sesuai.");
      }

      $inserted = 0;

      /* =====================================================
        CACHE SEMUA KODE YANG SUDAH ADA DI DATABASE
        ===================================================== */

      $kodeCache = [];

      $existing = $this->db->query("
            SELECT kode
            FROM rekening_kegiatan
        ")->fetchAll();

      foreach ($existing as $r) {
        $kodeCache[$r['kode']] = true;
      }

      /* =====================================================
        MEMORY DUPLICATE EXCEL
        ===================================================== */

      $excelDuplicate = [];

      /* =====================================================
        LOOP DATA EXCEL
        ===================================================== */

      foreach (array_slice($rows, $jmlHeader) as $rowIndex => $row) {

        $excelRow = $rowIndex + $jmlHeader + 1;

        $kode   = trim((string)($row[0] ?? ''));
        $uraian = trim((string)($row[1] ?? ''));

        if ($kode === '' || $uraian === '') {
          continue;
        }

        try {

          /* =====================================================
                CEK DUPLICATE DALAM FILE
                ===================================================== */

          if (isset($excelDuplicate[$kode])) {

            throw new Exception(
              "Duplicate kode {$kode} dalam Excel."
            );
          }

          $excelDuplicate[$kode] = true;

          /* =====================================================
                DETEKSI LEVEL BERDASARKAN SEGMENT
                ===================================================== */

          $segments = explode('.', $kode);
          $count    = count($segments);

          $level = match ($count) {

            1 => 'urusan',
            2 => 'bidang',
            3 => 'program',
            5 => 'kegiatan',
            6 => 'sub_kegiatan',
            default => null
          };

          if (!$level) {
            continue;
          }

          /* =====================================================
                DETEKSI PARENT
                ===================================================== */

          $parent = null;

          if (str_contains($kode, '.')) {

            $parent = substr($kode, 0, strrpos($kode, '.'));

            /* ===============================================
                    VALIDASI PARENT ADA
                    =============================================== */

            if (!isset($kodeCache[$parent])) {

              throw new Exception(
                "Parent {$parent} belum ada untuk kode {$kode}"
              );
            }
          }

          /* =====================================================
                INSERT DATA
                ===================================================== */

          $this->insertIfNotExists(
            'rekening_kegiatan',
            [
              'kode' => $kode,
              'parent_kode' => $parent,
              'level' => $level,
              'uraian' => $uraian
            ]
          );

          /* =====================================================
                UPDATE CACHE
                ===================================================== */

          $kodeCache[$kode] = true;

          $inserted++;
        } catch (\Throwable $e) {

          throw new Exception(
            "Baris Excel {$excelRow} gagal → " . $e->getMessage()
          );
        }
      }

      return JsonResponse::success(
        "Import struktur berhasil",
        [
          'inserted' => $inserted
        ]
      );
    });
  }
  private function ensureParentExists(string $table, array $data): void
  {
    $columns = $this->getTableColumns($table);

    $whereParts = ["`kode` = ?"];
    $params = [$data['kode']];

    if (in_array('kd_wilayah', $columns)) {
      $whereParts[] = "`kd_wilayah` = ?";
      $params[] = $this->user['kd_wilayah'];
    }

    if (in_array('peraturan_id', $columns)) {

      $whereParts[] = "`peraturan_id` = ?";
      $params[] = $this->resolver()->resolvePeraturanId($table); // //
    }

    $primaryKey = $this->getPrimaryKey($table);

    $exists = $this->db->query(
      "SELECT `$primaryKey` FROM `$table`
                WHERE " . implode(" AND ", $whereParts) . "
                LIMIT 1",
      $params
    )->fetch();

    if (!$exists) {
      throw new Exception("Parent $table belum tersedia.");
    }
  }
  private function safeInsert(string $table, array $data, int $excelRow): void
  {
    try {

      $this->insertIfNotExists($table, $data);
    } catch (\Throwable $e) {

      throw new Exception(
        "Tabel {$table} gagal pada baris Excel {$excelRow} → "
          . $e->getMessage()
      );
    }
  }
  private function insertIfNotExists(string $table, array $data): ?int
  {
    $columns = $this->getTableColumns($table);

    // 🔥 Filter hanya kolom yang benar-benar ada
    $filtered = [];

    foreach ($data as $key => $value) {
      if (in_array($key, $columns)) {
        $filtered[$key] = $value;
      }
    }

    if (!isset($filtered['kode'])) {
      return null;
    }

    $whereParts = ["`kode` = ?"];
    $params     = [$filtered['kode']];

    // 🔥 Scope kd_wilayah
    if (in_array('kd_wilayah', $columns)) {
      $filtered['kd_wilayah'] = $this->user['kd_wilayah'] ?? null;
      $whereParts[] = "`kd_wilayah` = ?";
      $params[] = $filtered['kd_wilayah'];
    }

    // 🔥 Scope peraturan
    if (in_array('peraturan_id', $columns)) {

      $filtered['peraturan_id'] = $this->resolver()->resolvePeraturanId($table); // //

      $whereParts[] = "`peraturan_id` = ?";
      $params[] = $filtered['peraturan_id'];
    }

    // 🔥 Cek duplicate
    $exists = $this->db->query(
      "SELECT id FROM `$table`
WHERE " . implode(" AND ", $whereParts) . "
LIMIT 1",
      $params
    )->fetch();

    if ($exists) {
      return $exists['id'];
    }
    /* =====================================================
        ENTERPRISE SANITATION
        ===================================================== */
    $filtered = $this->sanitizer()->applySanitization($table, $filtered);
    $filtered = $this->injectAudit($filtered, 'insert');

    $this->db->insert($table, $filtered);

    return $this->db->lastInsertId();
  }
  /* =========================================================
            VALIDASI IMPORT CONFIG DARI PROFILE
            ========================================================= */
  private function validateImportConfig(string $tableKey): array
  {
    if (!isset($this->profiles[$tableKey]['import'])) {
      throw new Exception("Import belum dikonfigurasi.");
    }

    $config = $this->profiles[$tableKey]['import'];

    if (!($config['enabled'] ?? false)) {
      throw new Exception("Import tidak diizinkan untuk tabel ini.");
    }

    $role = $this->user['type_user'] ?? 'viewer';

    $effectiveRole = in_array($role, ['kepala_opd', 'pa_kpa'], true) ? 'admin_opd' : $role;
    if (!in_array($effectiveRole, $config['allowed_roles'] ?? [])) {
      throw new Exception("Role tidak diizinkan untuk import.");
    }

    return $config;
  }
  /* =========================================================
        APPLY NORMALISASI BERDASARKAN PROFILE app/Config/table_profiles.php'
        program' => [
            'table' => 'program',
            'primary_key' => 'id',
            'normalize_space' => ['nama']
        ],
        ========================================================= */
  private function applyNormalization(string $table, array $data): array
  {
    $profile = $this->getProfileByTable($table);

    if (empty($profile['normalize_space'])) {
      return $data;
    }

    foreach ($profile['normalize_space'] as $field) {
      if (isset($data[$field]) && is_string($data[$field])) {
        $data[$field] = $this->sanitizer->normalizeSpaces($data[$field]);
      }
    }

    return $data;
  }

  private function resolveScope(
    string $table,
    array $profile,
    string $mode
  ): array {

    $modeConfig = $profile['modes'][$mode] ?? [];
    $columns = $this->getTableColumns($table);

    $where = [];
    $params = [];

    $role = $this->user['type_user'] ?? 'viewer';
    $isPersonnelTable = in_array($table, OpdMenuAccess::PERSONNEL_TABLES, true);

    if ($role !== 'super_admin' || !empty($this->user['scope_selected'])) {

      if (in_array($role, ['super_admin', 'admin_wilayah', 'tapd'], true) && in_array('kd_wilayah', $columns)) {
        $where[] = "`kd_wilayah` = ?";
        $params[] = $this->user['kd_wilayah'];
      }

      if ($role === 'tapd' && $isPersonnelTable && in_array('kd_opd', $columns, true)) {
        $opds = array_values(array_unique(array_filter([
          $this->user['registered_kd_opd'] ?? null,
          !empty($this->user['scope_selected']) ? ($this->user['kd_opd'] ?? null) : null,
          'BUPATI',
          'SETDA'
        ], static fn($value) => $value !== null && $value !== '' && $value !== '0')));
        if ($opds) {
          $where[] = '`kd_opd` IN (' . implode(',', array_fill(0, count($opds), '?')) . ')';
          array_push($params, ...$opds);
        } else {
          $where[] = '1=0';
        }
      } elseif (
        in_array($role, ['super_admin', 'admin_wilayah', 'tapd'], true)
        && !empty($this->user['scope_selected']) && in_array('kd_opd', $columns)
      ) {
        $where[] = "`kd_opd` = ?";
        $params[] = $this->user['kd_opd'];
      }
      if (!AsnHistoryService::isHistory($table) && in_array($role, ['admin_wilayah', 'tapd'], true) && in_array('tahun', $columns) && isset($this->user['tahun'])) {
        $where[] = "`tahun` = ?";
        $params[] = $this->user['tahun'];
      }

      if (in_array($role, ['admin_opd', 'kepala_opd', 'pa_kpa', 'ppk', 'pptk', 'ppk_skpd', 'bendahara', 'pejabat_pengadaan', 'pokja_ulp', 'staf_opd', 'editor', 'viewer', 'user'], true)) {

        foreach (['kd_opd', 'kd_wilayah', 'tahun'] as $field) {

          if (
            !($field === 'tahun' && AsnHistoryService::isHistory($table))
            && in_array($field, $columns)
            && isset($this->user[$field])
            && $this->user[$field] !== null
          ) {

            $where[] = "`$field` = ?";
            $params[] = $this->user[$field];
          }
        }

        if (UserSubActivityAssignments::isScoped($this->user) && in_array('kd_sub_keg', $columns, true)) {
          $assignments = (new UserSubActivityAssignments($this->db))->activeCodes($this->user);
          if (!$assignments) {
            $where[] = '1=0';
          } else {
            $where[] = '`kd_sub_keg` IN (' . implode(',', array_fill(0, count($assignments), '?')) . ')';
            array_push($params, ...$assignments);
          }
        }
      }
    }

    if (!empty($modeConfig['scope'])) {

      foreach ($modeConfig['scope'] as $field => $value) {

        if (!in_array($field, $columns)) continue;

        $where[] = "`$field` = ?";
        // //
        if ($value === 'user') {

          if ($field === 'peraturan_id') {
            $params[] = $this->resolver()->resolvePeraturanId($table); // //
          } else {
            $params[] = $this->user[$field] ?? null;
          }
        } else {
          $params[] = $value;
        }
        // //
      }
    }

    return [$where, $params];
  }

  /**
   * Kualifikasi kolom bertanda backtick agar selalu menunjuk tabel utama.
   * Kolom yang sudah qualified (mis. `tabel`.`kolom`) tidak diubah.
   */
  private function qualifyBaseTableColumns(string $sql, string $table): string
  {
    return preg_replace(
      '/(?<!\.)`([a-zA-Z0-9_]+)`(?!\s*\.)/',
      "`{$table}`.`$1`",
      $sql
    );
  }
  private function resolveSearch(
    string $table,
    array $modeConfig,
    string $search
  ): array {

    if (empty($search) || empty($modeConfig['searchable'])) {
      return [[], []];
    }

    $columns = $modeConfig['searchable'] === ['*']
      ? $this->getTableColumns($table)
      : $modeConfig['searchable'];

    $where = [];
    $params = [];
    $escapedSearch = strtr($search, [
      '\\' => '\\\\',
      '%' => '\\%',
      '_' => '\\_'
    ]);

    foreach ($columns as $col) {
      if (preg_match('/^([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)$/', $col, $qualified)) {
        $where[] = "`{$qualified[1]}`.`{$qualified[2]}` LIKE ?";
      } else {
        $where[] = "`$col` LIKE ?";
      }
      $params[] = "%$escapedSearch%";
    }

    return [
      ["(" . implode(" OR ", $where) . ")"],
      $params
    ];
  }
  private function resolveAutoFields(string $table, array $data): array
  {
    $columns = $this->getTableColumns($table);

    $autoMap = [
      'kd_wilayah',
      'kd_opd',
      'tahun'
    ];

    foreach ($autoMap as $field) {

      if (in_array($field, $columns) && isset($this->user[$field])) {
        $data[$field] = $this->user[$field];
      }
    }

    return $data;
  }


  private function normalizeDateTimeFields(string $table, array $data): array
  {
    $columns = $this->getTableColumns($table);

    foreach ($data as $field => $value) {

      if (!is_string($value) || $value === '') continue;

      // =====================================
      // FIX: paksa normalize untuk field tanggal
      // =====================================
      if (
        $this->isDateColumn($table, $field)
        || in_array($field, ['tanggal', 'tanggal_surat', 'tgl', 'date'])
      ) {
        $data[$field] = $this->normalizeToMySQLDateTime($value);
      }
    }

    return $data;
  }
  private function isDateColumn(string $table, string $field): bool
  {
    $columns = $this->db->query(
      "SELECT data_type AS Type
       FROM information_schema.columns
       WHERE table_schema = DATABASE()
         AND table_name = ?
         AND column_name = ?
       LIMIT 1",
      [$table, $field]
    )->fetch();

    if (!$columns) return false;

    // FIX: support datetime + timestamp
    $type = strtolower($columns['Type']);

    // YEAR adalah scope anggaran 4 digit, bukan nilai tanggal/datetime.
    // Menormalisasi YEAR melalui strtotime() mengubah "2026" menjadi datetime
    // sehingga validasi hierarchy menerima nilai yang salah.
    return str_contains($type, 'date')
      || str_contains($type, 'time');
  }
  private function normalizeToMySQLDateTime(?string $value): string
  {
    if (!is_string($value) || $value === '') {
      return $value;
    }

    // =====================================
    // 1. dd/mm/yyyy
    // =====================================
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $m)) {
      return sprintf('%04d-%02d-%02d 00:00:00', $m[3], $m[2], $m[1]);
    }

    // =====================================
    // 2. ISO date
    // =====================================
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
      return $value . ' 00:00:00';
    }

    // =====================================
    // 3. datetime tanpa detik
    // =====================================
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
      return $value . ':00';
    }

    // =====================================
    // 4. ISO T format
    // =====================================
    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
      return str_replace('T', ' ', $value) . ':00';
    }

    // =====================================
    // 5. "March 18, 2026"
    // =====================================
    if (preg_match('/^[A-Za-z]+ \d{1,2}, \d{4}$/', $value)) {
      $time = strtotime($value);
      if ($time !== false) {
        return date('Y-m-d 00:00:00', $time);
      }
    }

    // =====================================
    // 6. "18 Maret 2026 10:30"
    // =====================================
    if (preg_match('/^\d{1,2} [\p{L}]+ \d{4}/u', $value)) {
      $bulan = [
        'januari' => '01',
        'februari' => '02',
        'maret' => '03',
        'april' => '04',
        'mei' => '05',
        'juni' => '06',
        'juli' => '07',
        'agustus' => '08',
        'september' => '09',
        'oktober' => '10',
        'november' => '11',
        'desember' => '12'
      ];

      $parts = explode(' ', strtolower($value));

      if (count($parts) >= 3) {
        $d = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
        $m = $bulan[$parts[1]] ?? null;
        $y = $parts[2];

        if ($m) {
          $time = $parts[3] ?? '00:00:00';
          if (strlen($time) === 5) $time .= ':00';

          return "$y-$m-$d $time";
        }
      }
    }

    // =====================================
    // 7. fallback universal
    // =====================================
    $time = strtotime($value);
    if ($time !== false) {
      return date('Y-m-d H:i:s', $time);
    }

    return $value;
  }
  // ⚠ Currently unused. Reserved for future date-range validation.
  private function validateDateRange(array $data, string $start, string $end): void
  {
    if (empty($data[$start]) || empty($data[$end])) {
      return;
    }

    $startTime = strtotime($data[$start]);
    $endTime   = strtotime($data[$end]);

    if ($startTime === false || $endTime === false) {
      throw new Exception("Format tanggal tidak valid.");
    }

    if ($startTime >= $endTime) {
      throw new Exception("$start harus lebih kecil dari $end");
    }
  }
  private function validateTimeWindow(string $table): void
  {
    if (BudgetScheduleService::stage($table)) return; // Already checked by authorize() for every mutation.
    $role = $this->user['type_user'] ?? 'viewer';

    // Super admin bebas
    if ($role === 'super_admin') {
      return;
    }

    $pengaturan = $this->config()->getPengaturanAktif();

    if (!$pengaturan) {
      throw new Exception("Pengaturan aktif belum tersedia.");
    }

    $now = date('Y-m-d H:i:s');

    $map = [

      // RENSTRA
      'renstra_neo' => [
        'start' => 'awal_renstra',
        'end'   => 'akhir_renstra',
        'lock'  => 'kunci_renstra'
      ],

      // RENJA
      'renja_neo' => [
        'start' => 'awal_renja',
        'end'   => 'akhir_renja',
        'lock'  => 'kunci_renja'
      ],

      'renja_p_neo' => [
        'start' => 'awal_renja_p',
        'end'   => 'akhir_renja_p',
        'lock'  => 'kunci_renja_p'
      ],

      // DPA
      'dpa_neo' => [
        'start' => 'awal_dpa',
        'end'   => 'akhir_dpa',
        'lock'  => 'kunci_dpa'
      ],

      'dppa_neo' => [
        'start' => 'awal_dppa',
        'end'   => 'akhir_dppa',
        'lock'  => 'kunci_dppa'
      ],

      // Paket / Realisasi
      'paket_neo' => [
        'lock' => 'kunci_paket'
      ],

      'realisasi_neo' => [
        'lock' => 'kunci_realisasi'
      ]
    ];

    if (!isset($map[$table])) {
      return; // tabel lain bebas
    }

    $config = $map[$table];

    // 🔒 CEK LOCK
    if (!empty($config['lock']) && !empty($pengaturan[$config['lock']])) {
      throw new Exception("Modul sedang dikunci.");
    }

    // ⏳ CEK PERIODE
    if (!empty($config['start']) && !empty($config['end'])) {

      $start = $pengaturan[$config['start']] ?? null;
      $end   = $pengaturan[$config['end']] ?? null;

      if (!$start || !$end) {
        throw new Exception("Periode belum dikonfigurasi.");
      }

      if ($now < $start || $now > $end) {
        throw new Exception("Di luar periode input yang diizinkan.");
      }
    }
  }
  /**
   * ============================================================
   * NORMALIZE STRING UNTUK PERBANDINGAN
   * ------------------------------------------------------------
   * Tujuan:
   * Menyamakan format teks Excel dengan nama kolom database.
   *
   * Semua karakter selain huruf dan angka dihapus.
   *
   * Contoh:
   *
   * "Sumber Dana"     → sumberdana
   * "SUMBER_DANA"     → sumberdana
   * "sumber-dana"     → sumberdana
   * "SumberDana"      → sumberdana
   *
   * ============================================================
   */
  private function normalizeForCompare(?string $value): string
  {
    // jika bukan string atau kosong
    if (!is_string($value) || $value === '') {
      return '';
    }

    // ubah semua huruf menjadi huruf kecil
    $value = strtolower($value);

    // hapus semua karakter selain huruf dan angka
    // spasi, underscore, titik, dll akan dihapus
    return preg_replace('/[^a-z0-9]/', '', $value);
  }
  /**
   * ============================================================
   * VALIDASI HEADER EXCEL
   * ------------------------------------------------------------
   * Memastikan setiap header Excel cocok dengan kolom tabel.
   *
   * Jika tidak cocok → import dihentikan.
   * ============================================================
   */
  private function validateImportHeader(array $headers, array $columnMap): void
  {
    // loop semua header Excel
    foreach ($headers as $header) {

      // normalisasi header
      $normalized = $this->normalizeForCompare($header);

      // jika tidak ada mapping di database
      if (!isset($columnMap[$normalized])) {

        // hentikan import
        throw new Exception(
          "Header Excel '{$header}' tidak cocok dengan kolom tabel."
        );
      }
    }
  }
  // ======================================================
  // BUILD COLUMN MAP BERDASARKAN KOLOM TABEL
  // ======================================================
  private function buildColumnMap(string $table, array $profile = []): array
  {
    // ambil semua kolom tabel dari database
    $columns = $this->getTableColumns($table);

    // array mapping hasil
    $map = [];

    foreach ($columns as $col) {

      // normalisasi kolom tabel
      // contoh:
      // sumber_dana → sumberdana
      $normalized = $this->normalizeForCompare($col);

      // mapping normalisasi → nama kolom asli
      $map[$normalized] = $col;
    }

    foreach (($profile['import_header_map'] ?? []) as $header => $field) {
      $map[$this->normalizeForCompare($header)] = $field;
    }

    // return mapping
    return $map;
  }
  /**
   * ============================================================
   * RESOLVE IMPORT RELATIONS
   * ------------------------------------------------------------
   * Fungsi:
   * Mengubah nilai teks dari Excel menjadi foreign key id
   * berdasarkan konfigurasi relasi di table_profiles.
   *
   * Contoh:
   *
   * Excel:
   * satuan = Kg
   *
   * Database:
   * satuan_id = 5
   *
   * Metode ini juga menggunakan cache agar tidak query
   * database setiap baris Excel.
   * ============================================================
   */
  private function resolveImportRelations(
    array $data,
    array $relations,
    int $rowNumber
  ): array {

    // ======================================================
    // LOOP SEMUA RELASI YANG DIKONFIGURASI DI PROFILE
    // ======================================================

    foreach ($relations as $excelField => $cfg) {

      // ==================================================
      // 1️⃣ CEK APAKAH FIELD ADA DI DATA EXCEL
      // ==================================================

      if (!isset($data[$excelField])) {
        continue;
      }

      // ambil nilai dari Excel
      $excelValue = trim($data[$excelField]);

      // jika kosong skip
      if ($excelValue === '') {
        continue;
      }

      // ==================================================
      // 2️⃣ AMBIL KONFIGURASI RELASI
      // ==================================================

      $lookupTable = $cfg['table'];   // tabel referensi
      $lookupField = $cfg['lookup'];  // kolom lookup
      $idField     = $cfg['id'];      // kolom id
      $storeField  = $cfg['store'];   // kolom tujuan
      $scope       = $cfg['scope'] ?? [];

      // ==================================================
      // 3️⃣ NORMALISASI KEY CACHE
      // ==================================================

      // contoh:
      // Kg → kg
      $cacheKey = strtolower($excelValue);


      /* ==================================================
4️⃣ LOAD CACHE RELASI (HANYA SEKALI)
================================================== */

      if (!isset($this->relationCache[$lookupTable])) {

        // query semua data lookup
        $sql = "
SELECT $idField, $lookupField
FROM $lookupTable
WHERE is_deleted = 0
";

        $params = [];

        // ==================================================
        // APPLY SCOPE (contoh: peraturan_id)
        // ==================================================

        foreach ($scope as $field => $source) {
          $sql .= " AND `$field` = ?";
          $params[] = $source === 'user'
            ? ($data[$field] ?? $this->user[$field] ?? null)
            : $source;
        }

        // jalankan query
        $stmt = $this->db->query($sql, $params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // siapkan cache
        $this->relationCache[$lookupTable] = [];

        // simpan semua hasil ke cache
        foreach ($rows as $r) {

          $key = strtolower(trim($r[$lookupField]));

          $this->relationCache[$lookupTable][$key] = $r[$idField];
        }
      }


      /* ==================================================
5️⃣ CARI NILAI DI CACHE
================================================== */

      if (!isset($this->relationCache[$lookupTable][$cacheKey])) {

        // jika tidak ditemukan
        throw new Exception(
          "Baris {$rowNumber}: {$excelField} '{$excelValue}' tidak ditemukan."
        );
      }


      /* ==================================================
6️⃣ SET FOREIGN KEY
================================================== */

      // contoh:
      // satuan_id = 5
      $data[$storeField] =
        $this->relationCache[$lookupTable][$cacheKey];


      /* ==================================================
7️⃣ HAPUS FIELD TEXT EXCEL
================================================== */

      // hapus field asli
      unset($data[$excelField]);
    }

    return $data;
  }
  // ======================================================
  // 🔥 INSERT AKUN PIVOT (GENERIC UNTUK SBU/SSH/ASB/HSPK)
  // ======================================================
  private function insertAkunPivot(
    string $tableKey,
    int $masterId,
    string $kdAkunString,
    array $data
  ): void {

    // Mapping master → pivot
    $pivotMap = [
      'sbu'  => ['table' => 'sbu_akun_map',  'fk' => 'sbu_id'],
      'ssh'  => ['table' => 'ssh_akun_map',  'fk' => 'ssh_id'],
      'asb'  => ['table' => 'asb_akun_map',  'fk' => 'asb_id'],
      'hspk' => ['table' => 'hspk_akun_map', 'fk' => 'hspk_id'],
    ];

    if (!isset($pivotMap[$tableKey])) {
      return;
    }

    $pivotTable = $pivotMap[$tableKey]['table'];
    $fkField    = $pivotMap[$tableKey]['fk'];

    // 🔥 Split berdasarkan koma
    $akunList = array_filter(array_map('trim', explode(',', $kdAkunString)));

    foreach ($akunList as $akun) {

      // Insert pivot
      $this->db->insert($pivotTable, [
        $fkField        => $masterId,
        'kd_akun'       => $akun,
        'kd_wilayah'    => $data['kd_wilayah'],
        'peraturan_id'  => $data['peraturan_id']
      ]);
    }
  }
  // ======================================================
  // 🔥 VALIDATE AKUN MAPPING (GENERIC UNTUK SBU/SSH/ASB/HSPK)
  // ------------------------------------------------------
  // Digunakan saat Renja/DPA menggunakan master biaya
  // Agar akun belanja sesuai mapping pivot
  // ======================================================
  private function validateAkunMapping(
    string $table,
    array $data
  ): void {

    $budgetTables = ['renja_neo', 'rka_neo', 'dpa_neo', 'renja_p_neo', 'rka_p_neo', 'dppa_neo'];
    if (in_array($table, $budgetTables, true) && !empty($data['id_standar_harga'])) {
      $standardType = strtolower((string)($data['jenis_standar_harga'] ?? ''));
      $account = trim((string)($data['kd_akun'] ?? ''));
      if (!in_array($standardType, ['ssh', 'sbu', 'asb', 'hspk'], true) || $account === '') {
        throw new InvalidArgumentException('Jenis standar harga dan rekening belanja wajib dipilih.');
      }
      $mapping = $this->db->query(
        "SELECT mb.id
           FROM master_biaya mb
           JOIN master_biaya_akun mba ON mba.master_biaya_id = mb.id
           JOIN aset_neo aset ON aset.kode = mb.kode_aset
          WHERE mb.id = ? AND mb.tipe = ? AND mb.kd_wilayah = ? AND mb.tahun = ?
            AND mb.is_deleted = 0 AND mb.disable = 0
            AND mba.kd_akun = ? AND mba.is_deleted = 0 AND mba.disable = 0
            AND aset.is_deleted = 0 AND aset.disable = 0
          LIMIT 1",
        [
          (int)$data['id_standar_harga'],
          $standardType,
          $data['kd_wilayah'] ?? $this->user['kd_wilayah'] ?? '',
          (int)($data['tahun'] ?? $this->user['tahun'] ?? date('Y')),
          $account,
        ]
      )->fetch();
      if (!$mapping) {
        throw new InvalidArgumentException('Komponen standar harga tidak dipetakan ke rekening belanja dan kode aset aktif yang dipilih.');
      }
    }

    // Mapping foreign key → pivot table
    $map = [
      'sbu_id'  => ['pivot' => 'sbu_akun_map',  'fk' => 'sbu_id'],
      'ssh_id'  => ['pivot' => 'ssh_akun_map',  'fk' => 'ssh_id'],
      'asb_id'  => ['pivot' => 'asb_akun_map',  'fk' => 'asb_id'],
      'hspk_id' => ['pivot' => 'hspk_akun_map', 'fk' => 'hspk_id'],
    ];

    foreach ($map as $foreignKey => $config) {

      // Jika tabel ini tidak menggunakan foreign key tersebut → skip
      if (empty($data[$foreignKey])) {
        continue;
      }

      // kd_akun wajib ada untuk validasi
      if (empty($data['kd_akun'])) {
        throw new Exception("kd_akun wajib diisi untuk validasi mapping.");
      }

      $pivotTable = $config['pivot'];
      $fkField    = $config['fk'];

      // ======================================================
      // 🔥 CEK EXIST DI PIVOT
      // ======================================================
      $exists = $this->db->query(
        "SELECT id
    FROM `$pivotTable`
    WHERE `$fkField` = ?
    AND `kd_akun` = ?
    AND `kd_wilayah` = ?
    AND `peraturan_id` = ?
    LIMIT 1",
        [
          $data[$foreignKey],
          $data['kd_akun'],
          $data['kd_wilayah'] ?? $this->user['kd_wilayah'] ?? null,
          $data['peraturan_id'] ?? null
        ]
      )->fetch();

      if (!$exists) {
        throw new Exception(
          "Mapping akun tidak ditemukan untuk {$foreignKey} dengan kd_akun {$data['kd_akun']}."
        );
      }
    }
  }

  private function validateAssetCode(mixed $code, ?int $rowNumber = null): string
  {
    $kodeAset = trim((string)$code);
    $prefix = $rowNumber ? "Baris {$rowNumber}: " : '';
    if ($kodeAset === '') {
      throw new InvalidArgumentException($prefix . 'Kode aset/barang wajib dipilih dari referensi aset.');
    }
    $aset = $this->db->query(
      'SELECT kode FROM aset_neo WHERE kode = ? AND disable = 0 AND is_deleted = 0 LIMIT 1',
      [$kodeAset]
    )->fetch();
    if (!$aset) {
      throw new InvalidArgumentException($prefix . 'Kode aset/barang tidak valid atau sudah tidak aktif.');
    }
    return (string)$aset['kode'];
  }
  /**
   * ============================================================
   * RESOLVE SATUAN TEXT → SATUAN_ID
   * ------------------------------------------------------------
   * Fungsi:
   * Mengubah nilai satuan dari Excel menjadi id dari tabel satuan.
   *
   * Contoh:
   *
   * Excel:
   * satuan = Kg
   *
   * Database:
   * satuan_neo
   * id | item
   * 5  | Kg
   *
   * Hasil:
   * satuan_id = 5
   *
   * Sistem juga menggunakan cache agar query database
   * tidak dilakukan setiap baris Excel.
   * ============================================================
   */
  private function resolveSatuanId(array $data, int $rowNumber): array
  {
    // ======================================================
    // 1️⃣ CEK APAKAH FIELD "satuan" ADA DI DATA EXCEL
    // ======================================================

    // jika Excel tidak memiliki kolom satuan
    // maka tidak perlu diproses
    if (!isset($data['satuan'])) {
      return $data;
    }

    // ======================================================
    // 2️⃣ AMBIL NILAI SATUAN DARI EXCEL
    // ======================================================

    // ambil nilai satuan
    $excelSatuan = trim($data['satuan']);

    // jika kosong maka tidak perlu diproses
    if ($excelSatuan === '') {
      return $data;
    }

    // ======================================================
    // 3️⃣ BUAT KEY UNTUK CACHE
    // ======================================================

    // contoh:
    // Kg → kg
    // M2 → m2
    $cacheKey = strtolower($excelSatuan);


    /* ======================================================
4️⃣ LOAD CACHE SATUAN (HANYA SEKALI)
====================================================== */

    // jika cache satuan masih kosong
    // berarti ini baris pertama import
    if (empty($this->cacheSatuan)) {

      // query semua satuan sesuai peraturan
      $sql = "
SELECT id, item
FROM satuan_neo
WHERE peraturan_id = :peraturan_id
AND is_deleted = 0
";

      // jalankan query
      $stmt = $this->db->query($sql, [

        // gunakan peraturan dari data import
        'peraturan_id' => $data['peraturan_id']
      ]);

      // ambil semua hasil
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

      // loop semua satuan
      foreach ($rows as $r) {

        // normalisasi nama satuan
        // contoh:
        // "Kg" → "kg"
        $key = strtolower(trim($r['item']));

        // simpan ke cache
        // contoh:
        // cacheSatuan["kg"] = 5
        $this->cacheSatuan[$key] = $r['id'];
      }
    }


    /* ======================================================
5️⃣ CARI SATUAN DI CACHE
====================================================== */

    // jika satuan Excel tidak ditemukan
    if (!isset($this->cacheSatuan[$cacheKey])) {

      // lempar error dengan nomor baris Excel
      throw new Exception(
        "Baris {$rowNumber}: satuan '{$excelSatuan}' tidak ditemukan."
      );
    }


    /* ======================================================
6️⃣ SET FIELD satuan_id
====================================================== */

    // ambil id satuan dari cache
    $data['satuan_id'] = $this->cacheSatuan[$cacheKey];


    /* ======================================================
7️⃣ HAPUS FIELD TEXT SATUAN
====================================================== */

    // hapus field satuan karena database memakai satuan_id
    unset($data['satuan']);


    // kembalikan data yang sudah diperbaiki
    return $data;
  }

  /*
|--------------------------------------------------------------------------
| APPLY WHERE RELASI DI DROPDOWN
|--------------------------------------------------------------------------
*/

  public function getReference($module)
  {

    // ----------------------------------------------------
    // load profile configuration
    // ----------------------------------------------------

    $profiles = require __DIR__ . '/../Config/table_profiles.php'; // load profiles


    // ----------------------------------------------------
    // cek module
    // ----------------------------------------------------

    if (!isset($profiles[$module])) {

      return JsonResponse::error("Module {$module} tidak ditemukan"); // module tidak ada

    }


    // ----------------------------------------------------
    // ambil profile module
    // ----------------------------------------------------

    $profile = $profiles[$module]; // ambil profile


    // ----------------------------------------------------
    // resolve nama tabel
    // ----------------------------------------------------

    $table = $profile['table'] ?? $module; // fallback ke nama module


    // ----------------------------------------------------
    // ambil parameter request
    // ----------------------------------------------------

    $parent      = $_POST['parent'] ?? null; // parent value

    $parentField = $_POST['parent_field'] ?? null; // parent field

    $value       = $_POST['value'] ?? null; // value edit


    // ----------------------------------------------------
    // inisialisasi query dasar
    // ----------------------------------------------------

    $sql = "SELECT * FROM {$table}"; // query dasar

    $params = []; // parameter bind

    $where = []; // kondisi where


    /*
    ----------------------------------------------------
    PRIORITAS 1 : RELATION PROFILE
    ----------------------------------------------------
    */

    if ($parent !== null && !empty($profile['relations'])) {

      foreach ($profile['relations'] as $relation) {

        $localKey = $relation['local_key'] ?? null; // field relasi

        if ($localKey) {

          $where[] = "{$localKey} = :parent"; // filter parent

          $params['parent'] = $parent; // bind parameter

          break;
        }
      }
    }


    /*
    ----------------------------------------------------
    PRIORITAS 2 : parent_field fallback
    ----------------------------------------------------
    */ elseif ($value && $parentField) {

      $where[] = "{$parentField} = :parent"; // fallback parent

      $params['parent'] = $value; // bind parameter

    }


    /*
    ----------------------------------------------------
    APPLY WHERE
    ----------------------------------------------------
    */

    if (!empty($where)) {

      $sql .= " WHERE " . implode(" AND ", $where); // gabungkan where

    }


    /*
    ----------------------------------------------------
    ORDER DATA
    ----------------------------------------------------
    */

    $sql .= " ORDER BY kode"; // urut berdasarkan kode


    // ----------------------------------------------------
    // eksekusi query
    // ----------------------------------------------------

    $rows = $this->db
      ->query($sql, $params) // gunakan engine query
      ->fetchAll(); // ambil hasil


    // ----------------------------------------------------
    // response
    // ----------------------------------------------------

    return JsonResponse::success(
      "Reference loaded",
      [],
      $rows
    );
  }
  private function resolveTahap(string $tbl): ?string
  {
    // normalisasi huruf kecil
    $tbl = strtolower($tbl);

    // hapus suffix modul
    $tbl = preg_replace('/(_neo|_perubahan)$/', '', $tbl);

    // daftar tahap yang valid
    $validTahap = [
      'renja',
      'renja_p',
      'rka',
      'rka_p',
      'dpa',
      'dppa'
    ];

    return in_array($tbl, $validTahap) ? $tbl : null;
  }
  private function applyLookup(array &$data, array $profile)
  {
    if (empty($profile['lookup'])) return;

    foreach ($profile['lookup'] as $target => $cfg) {

      $table = $cfg['table'];

      $valueField = $cfg['value_field'];

      $match = $cfg['match'];

      $where = [];
      $params = [];
      foreach ($match as $master => $local) {
        // A partial composite key must never resolve an unrelated reference.
        if (!isset($data[$local]) || $data[$local] === '') continue 2;
        $where[] = "`$master` = ?";
        $params[] = $data[$local];
      }
      if (!$where) continue;
      $columns = $this->getTableColumns($table);
      if (in_array('is_deleted', $columns, true)) $where[] = '`is_deleted` = 0';
      // DB::select() takes a table name; it is not a query-builder select.
      $row = $this->db->query(
        "SELECT `$valueField` FROM `$table` WHERE " . implode(' AND ', $where) . ' LIMIT 1',
        $params
      )->fetch();

      if ($row) {

        $data[$target] = $row[$valueField];
      }
    }
  }
  /**
   * ============================================================
   * RESOLVE PROFILE KEY
   * ============================================================
   *
   * Menentukan profile mana yang dipakai oleh engine
   * berdasarkan:
   * 1. source (jika dropdown spesifik)
   * 2. tbl
   * 3. table name fallback
   */

  // ======================================================
  // RESOLVE PROFILE KEY
  // ======================================================

  private function resolveProfileKey(?string $tbl, ?string $source = null): ?string
  {

    // --------------------------------------------------
    // PRIORITAS 1 : SOURCE PROFILE
    // --------------------------------------------------

    if ($source !== null && isset($this->profiles[$source])) {

      return $source; // gunakan source sebagai profile

    }


    // --------------------------------------------------
    // PRIORITAS 2 : TBL PROFILE
    // --------------------------------------------------

    if ($tbl !== null && isset($this->profiles[$tbl])) {

      return $tbl; // tbl langsung adalah profile key

    }


    // --------------------------------------------------
    // PRIORITAS 3 : CARI BERDASARKAN NAMA TABEL
    // --------------------------------------------------

    if ($tbl !== null) {

      foreach ($this->profiles as $key => $profile) {

        if (($profile['table'] ?? null) === $tbl) {

          return $key; // temukan profile dari table name

        }
      }
    }


    // --------------------------------------------------
    // PROFILE TIDAK DITEMUKAN
    // --------------------------------------------------

    return null;
  }
  // ======================================================
  // DROPDOWN HIERARCHY SIPD
  // ======================================================

  // ======================================================
  // DROPDOWN HIERARCHY SIPD
  // ======================================================

  // ======================================================
  // DROPDOWN HIERARCHY SIPD
  // ======================================================

  private function loadDropdownHierarchy($parentValue = null, $req = null)
  {
    $table = 'rekening_kegiatan'; // // tabel tetap

    $columns = $this->getTableColumns($table); // // ambil kolom

    $mandatoryWhere = []; // // kondisi query
    $params = []; // // bind param

    // =====================================================
    // 🔥 FIX 1: DEFAULT REQ (ROOT WAJIB ADA LEVEL)
    // =====================================================
    if ($req === null && ($parentValue === null || $parentValue === '')) {
      $req = 'urusan'; // // default root
    }

    // =====================================================
    // 🔥 APPLY SCOPE (TIDAK DIUBAH)
    // =====================================================
    if (method_exists($this, 'resolveScope')) {

      list($scopeWhere, $scopeParams) =
        $this->resolveScope($table, $this->profiles['rekening_kegiatan'], 'default'); // //

      $mandatoryWhere = array_merge($mandatoryWhere, $scopeWhere); // //
      $params = array_merge($params, $scopeParams); // //
    }

    // =====================================================
    // 🔥 ROOT MODE
    // =====================================================
    if ($parentValue === null || $parentValue === '') {

      // =============================================
      // 🔥 EDIT MODE (HARUS ISOLATED)
      // =============================================
      if (!empty($_POST['value'])) {

        $mandatoryWhere = []; // // RESET SEMUA FILTER
        $params = []; // // RESET PARAM

        $mandatoryWhere[] = "`$table`.`kode` = ?"; // // ambil value saja
        $params[] = $_POST['value']; // //

      } else {

        $mandatoryWhere[] =
          "(`$table`.`parent_kode` IS NULL
                OR `$table`.`parent_kode`=''
                OR `$table`.`parent_kode`='0')"; // // root

        if ($req !== null) { // //
          $mandatoryWhere[] = "`$table`.`level` = ?"; // // enforce level
          $params[] = $req; // //
        }
      }
    }

    // =====================================================
    // 🔥 CASCADE MODE
    // =====================================================
    else {

      $mandatoryWhere[] = "`$table`.`parent_kode` = ?"; // // parent filter
      $params[] = $parentValue; // //

      if ($req !== null) { // //
        $mandatoryWhere[] = "`$table`.`level` = ?"; // // enforce level
        $params[] = $req; // //
      }
    }

    // =====================================================
    // BUILD WHERE
    // =====================================================
    $where = '';

    if (!empty($mandatoryWhere)) {
      $where = "WHERE " . implode(" AND ", $mandatoryWhere); // //
    }

    // =====================================================
    // QUERY
    // =====================================================
    $sql = "
        SELECT
            `$table`.`kode` AS value,
            `$table`.`uraian` AS text
        FROM `$table`
        $where
        ORDER BY `$table`.`kode` ASC
    ";

    $rows = $this->db->query($sql, $params)->fetchAll(); // //

    return JsonResponse::success(
      "Dropdown loaded",
      [],
      $rows
    );
  }

  // ======================================================
  // DROPDOWN GENERIC ENGINE
  // ======================================================

  private function loadDropdownGeneric(
    string $profileKey,
    $parentValue = null,
    $kdAkun = null
  ): string {

    // =====================================================
    // 🔥 INIT WAJIB (HARUS PALING ATAS)
    // =====================================================
    $mandatoryWhere = []; // kondisi WHERE utama
    $optionalWhere  = []; // kondisi OR (search, current)
    $params = [];         // parameter binding
    $where  = '';         // final WHERE

    // =====================================================
    // PROFILE RESOLUTION
    // =====================================================

    if (!isset($this->profiles[$profileKey])) {

      $table = $profileKey;
      $columns = $this->getTableColumns($table);

      $valueField = 'id';
      $labelField = 'nama';

      if (in_array('kode', $columns)) {
        $valueField = 'kode';
      }

      if (in_array('uraian', $columns)) {
        $labelField = 'uraian';
      }

      $profile = []; // 🔥 FIX: agar tidak undefined

    } else {

      $profile = $this->profiles[$profileKey];
      $table   = $profile['table'];

      $primaryKey = $profile['primary_key'] ?? 'id';

      $valueField = $profile['dropdown']['value'] ?? $primaryKey;
      $labelField = $profile['dropdown']['label'] ?? 'nama';

      $columns = $this->getTableColumns($table);
    }
    $joinSQL = '';
    $knownDropdownTables = [$table];
    foreach (($profile['join'] ?? []) as $join) {
      $joinTable = $join['table'] ?? '';
      $on = $join['on'] ?? '';
      if (!preg_match('/^[A-Za-z0-9_]+$/', $joinTable) || $on === '') continue;
      $joinSQL .= " LEFT JOIN `$joinTable` ON $on";
      $knownDropdownTables[] = $joinTable;
    }

    // =====================================================
    // 🔥 APPLY FILTERS (LEVEL DLL)
    // =====================================================
    $requestedHierarchyLevel = null;
    if (!empty($_POST['filters'])) {

      $filters = json_decode($_POST['filters'], true);

      if (is_array($filters)) {

        foreach ($filters as $col => $val) {

          if (in_array($col, $columns)) {

            $mandatoryWhere[] = "`$table`.`$col` = ?";
            $params[] = $val;
            if ($profileKey === 'rekening_kegiatan' && $col === 'level') {
              $requestedHierarchyLevel = (string)$val;
            }
          }
        }
      }
    }

    // =====================================================
    // PARAMETER REQUEST
    // =====================================================
    $cari  = $_POST['search'] ?? null;
    $limit = min((int)($_POST['limit'] ?? 20), 100);
    $currentValue = $_POST['value'] ?? null;

    // =====================================================
    // USER SCOPE
    // =====================================================
    if (method_exists($this, 'resolveScope')) {

      list($scopeWhere, $scopeParams) =
        $this->resolveScope($table, $profile, 'dropdown');

      if ($joinSQL !== '') {
        $scopeWhere = array_map(
          fn($condition) => $this->qualifyBaseTableColumns($condition, $table),
          $scopeWhere
        );
      }

      $mandatoryWhere = array_merge($mandatoryWhere, $scopeWhere);
      $params = array_merge($params, $scopeParams);
    }

    // =====================================================
    // PROFILE WHERE
    // =====================================================
    if (!empty($profile['where'])) {

      foreach ($profile['where'] as $col => $val) {
        $columnName = $col;
        $columnTable = $table;
        if (str_contains($col, '.')) [$columnTable, $columnName] = explode('.', $col, 2);
        if (!preg_match('/^[A-Za-z0-9_]+$/', $columnName) || !in_array($columnTable, $knownDropdownTables, true)) continue;
        if ($columnTable === $table && !in_array($columnName, $columns, true)) continue;
        $mandatoryWhere[] = "`$columnTable`.`$columnName` = ?";

        if ($val === 'user') {
          $params[] = $this->user[$columnName] ?? null;
        } else {
          $params[] = $val;
        }
      }
    }

    // =====================================================
    // FILTER DISABLE
    // =====================================================
    if (in_array('disable', $columns)) {
      $mandatoryWhere[] = "`$table`.`disable` = 0";
    }

    // =====================================================
    // FILTER STATUS
    // =====================================================
    // Tidak semua kolom bernama `status` merupakan flag aktif. Contohnya
    // db_asn_pemda_neo memakai kolom tersebut untuk status perkawinan.
    // Profile dapat mematikan konvensi legacy ini agar dropdown tidak kosong.
    if (($profile['dropdown_status_filter'] ?? true) && in_array('status', $columns)) {
      $mandatoryWhere[] = "`$table`.`status` = 1";
    }

    // =====================================================
    // RELATION PARENT
    // =====================================================
    if ($parentValue !== null && $parentValue !== '' && !empty($profile['relations'])) {

      $relation = reset($profile['relations']);
      $localKey = $relation['local_key'] ?? null;

      if ($localKey && in_array($localKey, $columns)) {

        $req = $_POST['req'] ?? null;

        if ($req === null && $parentValue === null) {
          $req = 'urusan';
        }

        $expectedLevel = null;

        if ($req && isset($profile['req_filters'][$req])) {
          $expectedLevel = $profile['req_filters'][$req]['where']['level'] ?? null;
        }

        $mandatoryWhere[] = "`$table`.`$localKey` = ?";
        $params[] = $parentValue;

        if ($expectedLevel !== null) {
          $mandatoryWhere[] = "`$table`.`level` = ?";
          $params[] = $expectedLevel;
        }
      }
    }

    // =====================================================
    // FILTER AKUN
    // =====================================================
    if ($kdAkun !== null && in_array('kd_akun', $columns)) {

      $mandatoryWhere[] = "`$table`.`kd_akun` = ?";
      $params[] = $kdAkun;
    }

    // =====================================================
    // SEARCH
    // =====================================================
    if ($cari) {
      $searchFields = $profile['dropdown']['searchable'] ?? [$labelField];
      foreach ($searchFields as $searchField) {
        $searchTable = $table;
        $searchColumn = $searchField;
        if (str_contains($searchField, '.')) [$searchTable, $searchColumn] = explode('.', $searchField, 2);
        if (!in_array($searchTable, $knownDropdownTables, true) || !preg_match('/^[A-Za-z0-9_]+$/', $searchColumn)) continue;
        if ($searchTable === $table && !in_array($searchColumn, $columns, true)) continue;
        $optionalWhere[] = "`$searchTable`.`$searchColumn` LIKE ?";
        $params[] = "%$cari%";
      }
    }

    // =====================================================
    // CURRENT VALUE (EDIT)
    // =====================================================
    if ($currentValue !== null && $currentValue !== '') {

      $optionalWhere[] = "`$table`.`$valueField` = ?";
      $params[] = $currentValue;
    }

    // =====================================================
    // BUILD WHERE
    // =====================================================
    if ($mandatoryWhere) {

      $where = "WHERE " . implode(" AND ", $mandatoryWhere);

      if ($optionalWhere) {
        $where .= " AND (" . implode(" OR ", $optionalWhere) . ")";
      }
    } elseif ($optionalWhere) {

      $where = "WHERE (" . implode(" OR ", $optionalWhere) . ")";
    }

    // =====================================================
    // QUERY
    // =====================================================
    $normalizeDropdownField = static function (string $field) use ($table, $knownDropdownTables): ?array {
      $fieldTable = $table;
      $fieldName = $field;
      if (str_contains($field, '.')) [$fieldTable, $fieldName] = explode('.', $field, 2);
      if (!in_array($fieldTable, $knownDropdownTables, true) || !preg_match('/^[A-Za-z0-9_]+$/', $fieldName)) return null;
      return [$fieldTable, $fieldName];
    };
    $labelFields = array_values(array_filter(array_map($normalizeDropdownField, $profile['dropdown']['label_fields'] ?? [])));
    $textExpression = "`$table`.`$labelField`";
    if (count($labelFields) > 1) {
      $quotedLabelFields = array_map(static fn($field) => "`{$field[0]}`.`{$field[1]}`", $labelFields);
      $textExpression = "CONCAT_WS(' — ', " . implode(', ', $quotedLabelFields) . ')';
    }

    $query = "
    SELECT
      `$table`.`$valueField` AS value,
      $textExpression AS text
    FROM `$table`
    $joinSQL
    $where
    ORDER BY `$table`.`$labelField` ASC
    LIMIT $limit
  ";

    $rows = $this->db
      ->query($query, $params)
      ->fetchAll();

    // Data nomenklatur lama tidak selalu mempunyai baris parent lengkap.
    // Parent tetap harus dapat dipilih pada form edit/add, sehingga kode parent
    // yang nyata dipakai oleh child disajikan sebagai opsi virtual. Ketika
    // master parent sudah tersedia, uraian master tetap diprioritaskan.
    if ($profileKey === 'rekening_kegiatan' && $requestedHierarchyLevel) {
      $childLevelMap = [
        'urusan' => 'bidang',
        'bidang' => 'program',
        'program' => 'kegiatan',
        'kegiatan' => 'sub_kegiatan',
      ];
      $childLevel = $childLevelMap[$requestedHierarchyLevel] ?? null;
      if ($childLevel) {
        $inferred = $this->db->query(
          "SELECT DISTINCT child.parent_kode AS value,
                  COALESCE(parent.uraian, CONCAT(child.parent_kode, ' — induk nomenklatur')) AS text
             FROM rekening_kegiatan child
             LEFT JOIN rekening_kegiatan parent
               ON parent.kode = child.parent_kode AND parent.status = 1
            WHERE child.level = ? AND child.status = 1
              AND child.parent_kode IS NOT NULL AND child.parent_kode <> ''
            ORDER BY child.parent_kode ASC
            LIMIT $limit",
          [$childLevel]
        )->fetchAll();

        $byValue = [];
        foreach (array_merge($rows, $inferred) as $option) {
          $byValue[(string)$option['value']] = $option;
        }
        $rows = array_values($byValue);
      }
    }

    // Edit record orphan tetap memperlihatkan nilai tersimpan agar pengguna
    // tidak melihat "Pilih" dan tidak tanpa sengaja menghapus relasinya.
    if ($currentValue !== null && $currentValue !== '') {
      $hasCurrent = false;
      foreach ($rows as $option) {
        if ((string)$option['value'] === (string)$currentValue) {
          $hasCurrent = true;
          break;
        }
      }
      if (!$hasCurrent) {
        $rows[] = ['value' => $currentValue, 'text' => $currentValue . ' — induk nomenklatur'];
      }
    }

    // =====================================================
    // RESPONSE
    // =====================================================
    return JsonResponse::success(
      "Dropdown loaded",
      [],
      $rows
    );
  }
  private function handleVersioning(
    string $table,
    array $profile,
    array $request,
    array $filtered,
    array $oldData,
    string $primaryKey
  ) {

    if (empty($profile['versioning'])) {
      return null;
    }

    $config = $profile['versioning'];

    if (($config['mode'] ?? '') !== 'insert_on_change') {
      return null;
    }

    $fields = $config['fields'] ?? [];

    if (empty($fields)) {
      return null;
    }

    $changed = false;

    foreach ($fields as $field) {

      if (!isset($filtered[$field])) {
        continue;
      }

      if ($filtered[$field] != ($oldData[$field] ?? null)) {
        $changed = true;
        break;
      }
    }

    if (!$changed) {
      return null;
    }

    // ==================================================
    // 🔥 CEK DUPLIKAT (PAKAI RULE PROFILE)
    // ==================================================

    if (!empty($profile['not_duplicate'])) {

      $whereParts = [];
      $params = [];

      foreach ($profile['not_duplicate'] as $f) {

        $val = $filtered[$f] ?? $oldData[$f] ?? null;

        $whereParts[] = "`$f` = ?";
        $params[] = $val;
      }
      // // tambahkan pengecualian ID aktif
      $whereParts[] = "`$primaryKey` != ?"; // // exclude current row
      $params[] = $oldData[$primaryKey]; // // ambil id existing
      $exists = $this->db->query(
        "SELECT $primaryKey FROM `$table`
       WHERE " . implode(" AND ", $whereParts) . "
       LIMIT 1",
        $params
      )->fetch();

      if ($exists) {
        return JsonResponse::error("Data duplicate (versioning)");
      }
    }

    // ==================================================
    // 🔥 INSERT BARU
    // ==================================================

    $newRequest = array_merge($request, $filtered);

    unset($newRequest['id_row']);
    unset($newRequest['id']);

    return $this->insert($table, $newRequest);
  }
  // path: DynamicTableService.php

  private function handleWriteRelations(
    string $table,
    int $id,
    array $request,
    array $profile
  ): void {

    if (empty($profile['write_relations'])) {
      return;
    }

    foreach ($profile['write_relations'] as $relTable => $rel) {

      $fk = $rel['fk'] ?? null;
      if (!$fk) continue;

      // =====================================
      // 🔥 AUTO DETECT MODE
      // =====================================
      $mode = $this->detectRelationMode($relTable); // // FIX

      // =====================================
      // 🔥 DELETE EXISTING (SYNC MODE DEFAULT)
      // =====================================
      $this->db->delete($relTable, "WHERE `$fk` = ?", [$id]); // // FIX

      // =====================================
      // 🔥 KV MODE
      // =====================================
      if ($mode === 'kv') {

        foreach ($request as $key => $val) {

          if (is_array($val)) continue;
          if (in_array($key, ['action', 'tbl'])) continue;

          $this->db->insert($relTable, [
            $fk => $id,
            'meta_key' => $key,
            'meta_value' => $val
          ]);
        }

        continue;
      }

      // =====================================
      // 🔥 JSON MODE
      // =====================================
      if ($mode === 'json') {

        $columns = $this->getTableColumns($relTable);

        $jsonField = in_array('struktur_json', $columns)
          ? 'struktur_json'
          : 'meta_json';

        // 🔥 FIX CYCLIC
        $data = $request; // //

        unset($data['action'], $data['tbl']); // //

        // ==========================================
        // 🔥 FIX: HAPUS SELF REFERENCE
        // ==========================================
        if (isset($data['struktur_json'])) { // //
          unset($data['struktur_json']); // //
        }

        // ==========================================
        // 🔥 JIKA ADA PAYLOAD KHUSUS
        // ==========================================
        if (isset($request['struktur_json']) && is_array($request['struktur_json'])) { // //
          $data = $request['struktur_json']; // //
        }
        // 🔥 FIX WAJIB DI SINI
        $data = $this->sanitizeStruktur($data);
        if ($relTable === 'trx_naskah_struktur') {
          require_once __DIR__.'/TataNaskahFormatService.php';
          $data = TataNaskahFormatService::personalNames($data);
        }
        $this->db->insert($relTable, [
          $fk => $id,
          $jsonField => json_encode($data)
        ]);

        continue;
      }

      // =====================================
      // 🔥 TABLE MODE (MULTI ROW)
      // =====================================
      $source = $rel['source'] ?? null;

      if (!$source || empty($request[$source])) {
        continue;
      }

      foreach ($request[$source] as $row) {

        $insert = [$fk => $id];

        $columns = $this->getTableColumns($relTable);

        foreach ($columns as $col) {

          if ($col === $fk) continue;

          $insert[$col] = $row[$col] ?? null;
        }

        $this->db->insert($relTable, $insert);
      }
    }
  }
  // path: DynamicTableService.php

  private function deleteRelations(
    string $table,
    int $id,
    array $profile
  ): void {

    if (empty($profile['write_relations'])) return;

    $id = (int)$id;
    if ($id <= 0) return; // FIX HARD

    foreach ($profile['write_relations'] as $relTable => $rel) {

      $fk = $rel['fk'] ?? null;

      if (!$fk || !is_string($fk) || $fk === '') {
        continue; // skip relasi rusak
      }

      $this->db->delete(
        $relTable,
        "WHERE `$fk` = ?",
        [$id]
      );
    }
  }
  // path: DynamicTableService.php

  private function detectRelationMode(string $table): string
  {
    $columns = $this->getTableColumns($table);

    // KV MODE
    if (in_array('meta_key', $columns) && in_array('meta_value', $columns)) {
      return 'kv';
    }

    // JSON MODE
    if (in_array('meta_json', $columns) || in_array('struktur_json', $columns)) {
      return 'json';
    }

    // DEFAULT = TABLE
    return 'table';
  }
  private function insertJson(string $table, array $request): string
  {
    // =====================================
    // 🔥 AMBIL struktur_json
    // =====================================
    if (empty($request['struktur_json'])) {
      return JsonResponse::error("struktur_json wajib ada");
    }

    $json = $request['struktur_json'];

    if (is_string($json)) {
      $json = json_decode($json, true);
    }

    // =====================================
    // 🔥 FIX DOUBLE NESTED (KRITIS)
    // =====================================
    if (isset($json['struktur_json'])) {
      $json = $json['struktur_json'];
    }

    if (!is_array($json)) {
      return JsonResponse::error("struktur_json tidak valid");
    }

    // =====================================
    // 🔥 INJECT KE REQUEST ROOT
    // =====================================
    // supaya semua engine lama tetap jalan
    $request = [
      ...$request,
      ...$json
    ];

    // =====================================
    // 🔥 PANGGIL ENGINE LAMA (TANPA DIUBAH)
    // =====================================
    return $this->insert($table, $request);
  }
  private function updateJson(string $table, array $request): string
  {
    if (empty($request['id_row'])) {
      return JsonResponse::error("id_row wajib ada");
    }

    if (empty($request['struktur_json'])) {
      return JsonResponse::error("struktur_json wajib ada");
    }

    $profile = $this->getProfileByTable($table);

    if (empty($profile['json_update'])) {
      return JsonResponse::error("json_update belum dikonfigurasi");
    }

    $cfg = $profile['json_update'];

    $mode = $cfg['mode'] ?? 'direct';
    $relTable = $cfg['relation_table'];
    $fk = $cfg['fk'];
    $jsonField = $cfg['json_field'];
    $versionFields = $cfg['versioning_fields'] ?? [];

    $id = $request['id_row'];
    $primaryKey = $this->getPrimaryKey($table);

    // ambil data lama
    $old = $this->db->query(
      "SELECT * FROM `$table` WHERE `$primaryKey` = ?",
      [$id]
    )->fetch();

    if (!$old) {
      return JsonResponse::error("Data tidak ditemukan");
    }

    // parse json
    $json = $request['struktur_json'];

    if (is_string($json)) {
      $json = json_decode($json, true);
    }

    if (isset($json['struktur_json'])) {
      $json = $json['struktur_json'];
    }

    if (!is_array($json)) {
      return JsonResponse::error("struktur_json tidak valid");
    }

    $json = $this->sanitizeStruktur($json);
    if ($table === 'trx_naskah_dinas') {
      require_once __DIR__.'/TataNaskahFormatService.php';
      $json = TataNaskahFormatService::personalNames($json);
    }

    // =====================================
    // MODE: DIRECT
    // =====================================
    if ($mode === 'direct') {
      $this->db->begin();
      try {
        $this->db->delete($relTable, "WHERE `$fk` = ?", [$id]);
        $relation = ['naskah_id' => $id, $jsonField => json_encode($json, JSON_UNESCAPED_UNICODE), 'kd_wilayah' => $old['kd_wilayah'] ?? null, 'kd_opd' => $old['kd_opd'] ?? null, 'tahun' => $old['tahun'] ?? null, 'tgl_insert' => date('Y-m-d H:i:s'), 'username_insert' => $this->user['username'] ?? 'system'];
        $relationColumns = $this->getTableColumns($relTable);
        $relation = array_intersect_key($relation, array_flip($relationColumns));
        $this->db->insert($relTable, $relation);
        $header = [];
        foreach (['jenis_id', 'nomor', 'klasifikasi_id', 'tanggal_surat', 'perihal'] as $field) if (array_key_exists($field, $json) && in_array($field, $this->getTableColumns($table), true)) $header[$field] = $json[$field];
        if (isset($header['tanggal_surat'])) {
          $parsed = strtotime((string)$header['tanggal_surat']);
          if ($parsed === false) unset($header['tanggal_surat']);
          else $header['tanggal_surat'] = date('Y-m-d', $parsed);
        }
        if ($header) {
          $header['tgl_update'] = date('Y-m-d H:i:s');
          $header['username_update'] = $this->user['username'] ?? 'system';
          $header = array_intersect_key($header, array_flip($this->getTableColumns($table)));
          $this->db->update($table, $header, "WHERE `$primaryKey` = ?", [$id]);
        }
        $this->logActivity($table, $id, 'update');
        $this->db->commit();
      } catch (Throwable $e) {
        $this->db->rollback();
        throw $e;
      }
      return JsonResponse::success("Perubahan naskah berhasil disimpan", ['id' => $id]);
    }

    // =====================================
    // MODE: SMART VERSIONING
    // =====================================
    if ($mode === 'smart_versioning') {

      $isChanged = false;

      foreach ($versionFields as $field) {

        $newVal = $request[$field] ?? $old[$field];

        if ($field === 'tanggal_surat') {
          $newVal = $this->normalizeToMySQLDateTime($newVal);
        }

        if ($newVal != $old[$field]) {
          $isChanged = true;
          break;
        }
      }

      // ===============================
      // TIDAK BERUBAH → UPDATE
      // ===============================
      if (!$isChanged) {

        $this->db->delete($relTable, "WHERE `$fk` = ?", [$id]);

        $this->db->insert($relTable, [
          $fk => $id,
          $jsonField => json_encode($json)
        ]);

        return JsonResponse::success("JSON berhasil diupdate");
      }

      // ===============================
      // BERUBAH → INSERT BARU
      // ===============================
      $newData = $old;

      unset($newData[$primaryKey]);

      foreach ($versionFields as $field) {
        if (isset($request[$field])) {
          $newData[$field] = $request[$field];
        }
      }

      $newData = $this->injectAudit($newData, 'insert');

      try {
        $this->validateDuplicate($table, $newData);
      } catch (\Throwable $e) {
        return JsonResponse::error($e->getMessage());
      }

      $newId = $this->insertSafe($table, $newData);

      $this->db->insert($relTable, [
        $fk => $newId,
        $jsonField => json_encode($json)
      ]);

      return JsonResponse::success("Versi baru berhasil dibuat", [
        'insert_id' => $newId
      ]);
    }

    // =====================================
    // MODE: VERSIONING ONLY
    // =====================================
    if ($mode === 'versioning_only') {

      $newData = $old;
      unset($newData[$primaryKey]);

      $newData = $this->injectAudit($newData, 'insert');

      $newId = $this->insertSafe($table, $newData);

      $this->db->insert($relTable, [
        $fk => $newId,
        $jsonField => json_encode($json)
      ]);

      return JsonResponse::success("Versi baru dibuat", [
        'insert_id' => $newId
      ]);
    }

    return JsonResponse::error("Mode json_update tidak dikenali");
  }
  private function sanitizeStruktur(array $struktur): array
  {
    array_walk_recursive($struktur, function (&$value, $key) {

      // // hanya filter field text
      if ($key === 'text' && is_string($value)) {

        // // blok string PHP function
        if (str_contains($value, 'function') || str_contains($value, 'public function')) {
          $value = ''; // // kosongkan karena terdeteksi code injection
        }

        // // bersihkan tag HTML berbahaya
        $value = strip_tags($value);

        // // trim whitespace
        $value = trim($value);
      }
    });

    return $struktur;
  }
}
