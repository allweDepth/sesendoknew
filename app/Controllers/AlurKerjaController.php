<?php

require_once __DIR__.'/../Core/Controller.php';
require_once __DIR__.'/../Core/Auth.php';
require_once __DIR__.'/../Core/DB.php';
require_once __DIR__.'/../Services/OpdMenuAccess.php';
require_once __DIR__.'/../Services/BizagiWorkflow.php';

final class AlurKerjaController extends Controller
{
  private const URL = '/sakip/alur-kerja';
  private const SCOPE = 'kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0';
  private array $user;
  private ?array $scope;
  private bool $canEdit;

  public function __construct()
  {
    $this->user = Auth::scopedUser();
    $this->scope = OpdMenuAccess::hasOpdYear($this->user) && $this->user['kd_opd'] !== '0'
      ? [$this->user['kd_wilayah'], $this->user['kd_opd'], (int)$this->user['tahun']] : null;
    $this->canEdit = $this->scope !== null && in_array($this->user['type_user'], OpdMenuAccess::WORKFLOW_EDITORS, true);
  }

  public function index(): void
  {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $scope = $this->scope;
    $canManage = $this->canEdit;
    $canEdit = $canManage && (!$id || ($_GET['mode'] ?? '') !== 'buka');
    $clipboard = $this->clipboard();
    $flash = $_SESSION['alur_kerja_flash'] ?? null;
    unset($_SESSION['alur_kerja_flash']);
    $rows = [];
    $row = null;
    $canvases = [];
    $performanceTreeNodes = [];
    if ($scope && $id) {
      $row = $this->find($id, $scope);
      if (!$row) {
        http_response_code(404);
        $flash = ['error', 'Alur kerja tidak ditemukan pada wilayah, OPD, dan tahun aktif.'];
      } else {
        $canvases = BizagiWorkflow::read($row['model'], true);
        $performanceTreeNodes = DB::getInstance()->query(
          'SELECT id, kode_kinerja, uraian_kinerja, jenjang
          FROM pohon_kinerja_neo
          WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0
          ORDER BY parent_id, kode_kinerja, id',
          $scope
        )->fetchAll();
        unset($row['model']);
      }
    } elseif ($scope) {
      $rows = DB::getInstance()->query('SELECT id, nama, deskripsi, versi, tgl_update, username_update
        FROM sakip_alur_kerja_neo WHERE '.self::SCOPE.' ORDER BY id DESC', $scope)->fetchAll();
    }
    $this->view($row ? 'alur_kerja/editor' : 'alur_kerja/index',
      compact('scope', 'canEdit', 'canManage', 'rows', 'row', 'canvases', 'performanceTreeNodes', 'flash', 'clipboard'));
  }

  public function save(): void
  {
    $this->requireWrite();
    $id = $this->postInt('id');
    try {
      $name = $this->postText('nama', 180, true);
      $description = $this->postText('deskripsi', 1000);
      if (!$id) {
        $archive = isset($_POST['import']) || isset($_FILES['model']) && ($_FILES['model']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
          ? $this->uploadedModel() : BizagiWorkflow::create($name);
        $id = $this->insert($name, $description, $archive);
        $this->finish('success', 'Alur kerja ditambahkan.', self::URL.'?id='.$id);
        return;
      }

      $row = $this->find($id, $this->scope);
      if (!$row) {
        $this->finish('error', 'Alur kerja tidak ditemukan pada lingkup aktif.', self::URL, 404);
        return;
      }
      $version = $this->postInt('versi');
      $target = self::URL.'?id='.$id;
      if ((int)$row['versi'] !== $version) {
        $this->finish('error', 'Alur kerja telah berubah. Buka kembali diagram sebelum menyimpan.', $target, 409);
        return;
      }
      $json = $_POST['changes'] ?? '{}';
      $changes = is_string($json) ? json_decode($json, true, 32, JSON_THROW_ON_ERROR) : null;
      if (!is_array($changes)) throw new InvalidArgumentException('Perubahan diagram tidak valid.');
      $replace = isset($_POST['replace']);
      if ($replace && $changes) throw new InvalidArgumentException('Simpan perubahan kanvas sebelum mengganti berkas BPM.');
      if (!$replace) $this->validatePerformanceTreeLinks($changes);
      $archive = $replace ? $this->uploadedModel() : BizagiWorkflow::patch($row['model'], $changes);
      $updated = DB::getInstance()->query('UPDATE sakip_alur_kerja_neo
        SET nama=?, deskripsi=?, model=?, versi=versi+1, username_update=?, tgl_update=CURRENT_TIMESTAMP
        WHERE id=? AND versi=? AND '.self::SCOPE,
        [$name, $description, $archive, $this->user['username'], $id, $version, ...$this->scope])->rowCount();
      if (!$updated) {
        $this->finish('error', 'Alur kerja telah berubah. Buka kembali diagram sebelum menyimpan.', $target, 409);
        return;
      }
      $view = $_POST['canvas'] ?? '';
      if (is_string($view) && preg_match('/^\d{1,3}:\d{1,3}$/D', $view)) $target .= '&diagram='.rawurlencode($view);
      $this->finish('success', $replace ? 'Berkas BPM diperbarui.' : 'Alur kerja disimpan.',
        $target, 200, ['version' => $version + 1]);
    } catch (InvalidArgumentException | JsonException $e) {
      $this->finish('error', $e instanceof JsonException ? 'Perubahan diagram tidak valid.' : $e->getMessage(),
        self::URL.($id ? '?id='.$id : ''), 422);
    }
  }

  public function delete(): void
  {
    $this->requireWrite();
    $affected = DB::getInstance()->query('UPDATE sakip_alur_kerja_neo
      SET is_deleted=1, versi=versi+1, username_update=?, tgl_update=CURRENT_TIMESTAMP WHERE id=? AND versi=? AND '.self::SCOPE,
      [$this->user['username'], $this->postInt('id'), $this->postInt('versi'), ...$this->scope])->rowCount();
    $this->finish($affected ? 'success' : 'error', $affected ? 'Alur kerja dihapus.' : 'Alur kerja sudah berubah atau tidak ditemukan.', self::URL, $affected ? 200 : 409);
  }

  public function export(): void
  {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $row = $this->scope ? $this->find($id, $this->scope) : null;
    if (!$row) {
      http_response_code(404);
      echo 'Alur kerja tidak ditemukan pada lingkup aktif.';
      return;
    }
    $excel = ($_GET['format'] ?? '') === 'xlsx';
    $extension = $excel ? 'xlsx' : 'bpm';
    $bytes = $row['model'];
    if ($excel) {
      require_once __DIR__.'/../Services/WorkflowExcel.php';
      if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
      $bytes = WorkflowExcel::export($row['nama'], BizagiWorkflow::read($bytes));
    }
    $name = trim(preg_replace('/[^\pL\pN ._-]+/u', '-', $row['nama']), " .-");
    $name = $name ?: 'alur-kerja';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: '.($excel ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/octet-stream'));
    header("Content-Disposition: attachment; filename=\"alur-kerja-$id.$extension\"; filename*=UTF-8''".rawurlencode($name.'.'.$extension));
    header('Content-Length: '.strlen($bytes));
    echo $bytes;
    exit;
  }

  public function copy(): void
  {
    $id = $this->postInt('id');
    $row = $this->scope ? $this->find($id, $this->scope, false) : null;
    if (!$row) {
      $this->finish('error', 'Alur kerja sumber tidak ditemukan pada lingkup aktif.', self::URL, 404);
      return;
    }
    $_SESSION['alur_kerja_clipboard'] = [
      'account' => $this->accountSignature(), 'id' => $id, 'scope' => $this->scope, 'versi' => $row['versi'],
    ];
    $this->finish('success', 'Alur kerja disalin. Pilih lingkup tujuan lalu klik Tempel sebagai Baru.', self::URL);
  }

  public function paste(): void
  {
    $this->requireWrite();
    $clip = $this->clipboard();
    $row = $clip ? $this->find($clip['id'], $clip['scope']) : null;
    if (!$row || (int)$row['versi'] !== (int)$clip['versi']) {
      unset($_SESSION['alur_kerja_clipboard']);
      $this->finish('error', 'Salinan sumber tidak tersedia. Salin kembali dari daftar.', self::URL, 404);
      return;
    }
    $name = mb_substr($row['nama'], 0, 169).' (Salinan)';
    $id = $this->insert($name, $row['deskripsi'], $row['model']);
    $this->finish('success', 'Salinan ditambahkan ke wilayah, OPD, dan tahun aktif.', self::URL.'?id='.$id);
  }

  private function uploadedModel(): string
  {
    $file = $_FILES['model'] ?? [];
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > BizagiWorkflow::MAX_BYTES
      || !is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)
      || !preg_match('/\.bpm$/iD', $file['name']) || !is_uploaded_file($file['tmp_name'])) {
      throw new InvalidArgumentException('Pilih file Bizagi .bpm dengan ukuran maksimal 3 MB.');
    }
    $archive = file_get_contents($file['tmp_name']);
    if ($archive === false || strlen($archive) > BizagiWorkflow::MAX_BYTES) throw new InvalidArgumentException('File BPM tidak dapat dibaca.');
    BizagiWorkflow::read($archive);
    return $archive;
  }

  private function insert(string $name, string $description, string $archive): int
  {
    $db = DB::getInstance();
    $db->query('INSERT INTO sakip_alur_kerja_neo
      (kd_wilayah,kd_opd,tahun,nama,deskripsi,model,username_insert,username_update) VALUES (?,?,?,?,?,?,?,?)',
      [...$this->scope, $name, $description, $archive, $this->user['username'], $this->user['username']]);
    return (int)$db->lastInsertId();
  }

  private function find(int $id, array $scope, bool $includeModel = true): ?array
  {
    $fields = 'id, nama, deskripsi, versi'.($includeModel ? ', model' : '');
    return DB::getInstance()->query("SELECT $fields FROM sakip_alur_kerja_neo WHERE id=? AND ".self::SCOPE, [$id, ...$scope])->fetch() ?: null;
  }

  private function validatePerformanceTreeLinks(array $changes): void
  {
    $ids = [];
    foreach ($changes as $views) {
      if (!is_array($views)) continue;
      foreach ($views as $operations) {
        if (!is_array($operations)) continue;
        foreach ($operations as $operation) {
          if (!is_array($operation) || ($operation['action'] ?? '') !== 'properties'
            || !array_key_exists('performanceTreeId', $operation)) continue;
          $value = $operation['performanceTreeId'];
          if ($value === '' || $value === null) continue;
          if ((!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9]\d{0,17}$/D', (string)$value)) {
            throw new InvalidArgumentException('Tautan Pohon Kinerja tidak valid.');
          }
          $ids[(int)$value] = true;
        }
      }
    }
    if (!$ids) return;
    $values = array_keys($ids);
    $placeholders = implode(',', array_fill(0, count($values), '?'));
    $found = DB::getInstance()->query(
      "SELECT id FROM pohon_kinerja_neo
      WHERE id IN ($placeholders) AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0",
      [...$values, ...$this->scope]
    )->fetchAll();
    if (count($found) !== count($values)) {
      throw new InvalidArgumentException('Pilih item Pohon Kinerja yang tersedia pada OPD dan tahun aktif.');
    }
  }

  private function accountSignature(): array
  {
    $user = Auth::user();
    return [$user['id'], $user['type_user'], $user['kd_wilayah'], $user['kd_opd']];
  }

  private function clipboard(): ?array
  {
    $clipboard = $_SESSION['alur_kerja_clipboard'] ?? null;
    return $clipboard && $clipboard['account'] === $this->accountSignature() ? $clipboard : null;
  }

  private function postInt(string $key): int
  {
    return filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
  }

  private function postText(string $key, int $max, bool $required = false): string
  {
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max
      || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value) || ($required && trim($value) === '')) {
      throw new InvalidArgumentException($required ? 'Nama alur kerja wajib diisi dan maksimal '.$max.' karakter.' : 'Deskripsi tidak valid.');
    }
    return trim($value);
  }

  private function requireWrite(): void
  {
    if ($this->canEdit) return;
    $this->finish('error', 'Anda memerlukan hak kelola dan satu OPD serta tahun aktif untuk melakukan aksi ini.', self::URL, 403);
    exit;
  }

  private function finish(string $kind, string $message, string $path, int $status = 200, array $extra = []): void
  {
    $url = app_url($path);
    if ($this->isAjax()) {
      http_response_code($status);
      header('Content-Type: application/json; charset=UTF-8');
      echo json_encode(['success' => $kind === 'success', 'message' => $message, 'url' => $url] + $extra, JSON_UNESCAPED_UNICODE);
      return;
    }
    $_SESSION['alur_kerja_flash'] = [$kind, $message];
    header('Location: '.$url, true, 303);
  }
}
