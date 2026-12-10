<?php

require_once __DIR__.'/../Services/OpdMenuAccess.php';
require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/../Services/JsonResponse.php';
require_once __DIR__ . '/../Services/MapsShapefileWriter.php';

class MapsController extends Controller
{
    private const MANAGER_ROLES = OpdMenuAccess::MAP_MANAGERS;
    private const MAX_FILE_BYTES = 32 * 1024 * 1024;
    private const MAX_LAYER_BYTES = 96 * 1024 * 1024;
    private const SHAPEFILE_COMPONENTS = [
        'shp', 'shx', 'dbf', 'prj', 'cpg', 'qix', 'sbn', 'sbx', 'ain', 'aih',
        'atx', 'ixs', 'mxs', 'shp.xml', 'shx.xml', 'dbf.xml',
    ];

    public function index(): void
    {
        $this->renderPage('map');
    }

    public function layersPage(): void
    {
        $this->renderPage('layers');
    }

    public function uploadPage(): void
    {
        $this->renderPage('upload');
    }

    private function renderPage(string $mode): void
    {
        $user = $this->requireUser();
        $canManage = $this->canManageLayers($user);
        if ($mode === 'upload' && !$canManage) {
            http_response_code(403);
            echo 'Role ini tidak memiliki akses untuk mengunggah SHP.';
            return;
        }
        $this->view('maps/index', [
            'canManageLayers' => $canManage,
            'mode' => $mode,
        ]);
    }

    public function layers(): void
    {
        $this->beginJson();
        try {
            $user = $this->requireUser();
            [$where, $params] = $this->scopeFilter($user);
            $rows = DB::getInstance()->query(
                "SELECT id,nama_layer,original_name,ukuran,kd_wilayah,kd_opd,username_insert,tgl_insert,components_json,style_json,storage_dir
                 FROM maps_layers WHERE is_deleted=0{$where} ORDER BY tgl_insert DESC,id DESC",
                $params
            )->fetchAll();
            foreach ($rows as &$row) {
                $row['revision'] = hash('sha256', (string)$row['storage_dir']);
                unset($row['storage_dir']);
                $row['id'] = (int)$row['id'];
                $row['ukuran'] = (int)$row['ukuran'];
                $row['components'] = json_decode((string)$row['components_json'], true) ?: ['shp'];
                unset($row['components_json']);
                $row['style'] = json_decode((string)($row['style_json'] ?? ''), true) ?: [];
                unset($row['style_json']);
            }

            unset($row);
            echo JsonResponse::success('Daftar layer peta', [], [
                'rows' => $rows,
                'can_manage' => $this->canManageLayers($user),
            ]);
        } catch (Throwable $e) {
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        }
    }

    public function saveStyle(): void
    {
        $this->beginJson();
        try {
            $user = $this->requireUser();
            if (!$this->canManageLayers($user)) {
                throw new RuntimeException('Role Anda tidak dapat mengubah simbologi layer.');
            }
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $style = json_decode((string)($_POST['style'] ?? ''), true);
            if (!$id || !is_array($style)) throw new InvalidArgumentException('Pengaturan simbologi tidak valid.');
            $validated = [
                'renderer' => ($style['renderer'] ?? 'simple') === 'categorized' ? 'categorized' : 'simple',
                'color' => $this->validColor($style['color'] ?? null),
                'fill_color' => $this->validColor($style['fill_color'] ?? null),
                'fill_opacity' => $this->boundedNumber($style['fill_opacity'] ?? null, 0, 1),
                'weight' => $this->boundedNumber($style['weight'] ?? null, 0.5, 10),
                'line_style' => $this->validLineStyle($style['line_style'] ?? 'solid'),
                'point_radius' => $this->boundedNumber($style['point_radius'] ?? null, 2, 16),
                'label_field' => $this->validFieldName($style['label_field'] ?? ''),
                'show_labels' => !empty($style['show_labels']),
                'label_font' => $this->validLabelFont($style['label_font'] ?? 'Arial, sans-serif'),
                'label_size' => $this->boundedNumber($style['label_size'] ?? 12, 8, 24),
                'label_color' => $this->validColor($style['label_color'] ?? '#1f2937'),
                'label_bold' => !empty($style['label_bold']),
                'category_field' => $this->validFieldName($style['category_field'] ?? ''),
                'categories' => $this->validateCategories($style['categories'] ?? []),
            ];
            if ($validated['renderer'] === 'categorized'
                && ($validated['category_field'] === '' || !$validated['categories'])) {
                throw new InvalidArgumentException('Pilih field dan klasifikasikan kategori sebelum menyimpan simbologi categorized.');
            }
            [$where, $params] = $this->scopeFilter($user);
            $db = DB::getInstance();
            $row = $db->query("SELECT id FROM maps_layers WHERE id=? AND is_deleted=0{$where} LIMIT 1", [$id, ...$params])->fetch();
            if (!$row) throw new RuntimeException('Layer tidak ditemukan dalam wilayah/OPD Anda.');
            $db->update('maps_layers', ['style_json' => json_encode($validated, JSON_THROW_ON_ERROR)], 'WHERE id=?', [$id]);
            echo JsonResponse::success('Simbologi layer berhasil disimpan.');
        } catch (Throwable $e) {
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        }
    }

    public function upload(): void
    {
        $this->beginJson();
        $directory = null;
        try {
            $user = $this->requireUser();
            if (!$this->canManageLayers($user)) {
                throw new RuntimeException('Hanya admin OPD, kepala OPD, atau PA/KPA yang dapat menambahkan layer.');
            }
            $files = $this->normalizeFiles($_FILES['files'] ?? []);
            if (count($files) !== 1 || strtolower(pathinfo($files[0]['name'], PATHINFO_EXTENSION)) !== 'zip') {
                throw new InvalidArgumentException('Unggah satu paket .zip berisi file SHP dan seluruh berkas pendampingnya.');
            }
            $archiveUpload = $files[0];
            if (($archiveUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || $archiveUpload['size'] < 1 || $archiveUpload['size'] > self::MAX_LAYER_BYTES) {
                throw new InvalidArgumentException('Paket ZIP gagal diunggah atau ukurannya melebihi 96 MB.');
            }
            $components = $this->readShapefileArchive($archiveUpload['tmp_name']);
            $totalSize = array_sum(array_map('strlen', $components));

            $scope = $this->requireOpdScope($user);
            $scopeDirectory = preg_replace('/[^A-Za-z0-9._-]/', '_', $scope['kd_wilayah'] . '-' . $scope['kd_opd']);
            $relativeDirectory = 'storage/uploads/maps/' . $scopeDirectory . '/' . bin2hex(random_bytes(16));
            $directory = dirname(__DIR__, 2) . '/' . $relativeDirectory;
            if (!mkdir($directory, 0770, true) && !is_dir($directory)) {
                throw new RuntimeException('Folder penyimpanan layer peta tidak dapat dibuat.');
            }

            foreach ($components as $extension => $contents) {
                if (file_put_contents($directory . '/layer.' . $extension, $contents, LOCK_EX) !== strlen($contents)) {
                    throw new RuntimeException('File ' . $extension . ' gagal disimpan.');
                }
            }

            $displayName = trim((string)($_POST['nama_layer'] ?? ''));
            if ($displayName === '') $displayName = pathinfo((string)$archiveUpload['name'], PATHINFO_FILENAME);
            $displayName = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $displayName) ?? '');
            $nameLength = function_exists('mb_strlen') ? mb_strlen($displayName) : strlen($displayName);
            if ($displayName === '' || $nameLength > 160) {
                throw new InvalidArgumentException('Nama layer harus berisi 1–160 karakter.');
            }

            $db = DB::getInstance();
            $db->insert('maps_layers', [
                'nama_layer' => $displayName,
                'original_name' => basename((string)$archiveUpload['name']),
                'storage_dir' => $relativeDirectory,
                'components_json' => json_encode(array_keys($components), JSON_THROW_ON_ERROR),
                'ukuran' => $totalSize,
                'kd_wilayah' => $scope['kd_wilayah'],
                'kd_opd' => $scope['kd_opd'],
                'username_insert' => (string)($user['username'] ?? 'user'),
                'user_id' => (int)$user['id'],
                'tgl_insert' => date('Y-m-d H:i:s'),
                'is_deleted' => 0,
            ]);
            echo JsonResponse::success('Layer berhasil disimpan untuk OPD Anda.', [], ['id' => (int)$db->lastInsertId()]);
        } catch (Throwable $e) {
            if ($directory !== null && is_dir($directory)) {
                foreach (glob($directory . '/*') ?: [] as $path) {
                    if (is_file($path)) unlink($path);
                }
                rmdir($directory);
            }
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        }
    }

    public function saveGeometry(): void
    {
        $this->beginJson();
        $directories = [];
        $db = null;
        $transaction = false;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Gunakan POST untuk menyimpan SHP.');
            $user = $this->requireUser();
            if (!$this->canManageLayers($user)) throw new RuntimeException('Role Anda tidak dapat menggambar atau mengedit SHP.');
            $scope = $this->requireOpdScope($user);
            $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
            if ($id === false || $id < 0) throw new InvalidArgumentException('ID layer tidak valid.');
            $collection = json_decode((string)($_POST['geojson'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
            $fields = json_decode((string)($_POST['fields'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($collection) || !is_array($fields)) throw new InvalidArgumentException('Geometri atau field SHP tidak valid.');
            $components = MapsShapefileWriter::build($collection, $fields);
            $divideField = trim((string)($_POST['divide_field'] ?? ''));
            $name = trim((string)($_POST['nama_layer'] ?? ''));
            $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
            if ($name === '' || $nameLength > 160 || !preg_match('//u', $name) || preg_match('/[\x00-\x1F\x7F]/', $name)) throw new InvalidArgumentException('Nama layer harus berisi 1–160 karakter.');
            $db = DB::getInstance();
            $db->begin();
            $transaction = true;
            if ($id) {
                [$where, $params] = $this->scopeFilter($user);
                $existing = $db->query("SELECT id,storage_dir FROM maps_layers WHERE id=? AND is_deleted=0{$where} FOR UPDATE", [$id, ...$params])->fetch();
                if (!$existing) throw new RuntimeException('Layer tidak ditemukan dalam wilayah/OPD Anda.');
                if (!hash_equals(hash('sha256', (string)$existing['storage_dir']), (string)($_POST['revision'] ?? ''))) {
                    throw new RuntimeException('Layer telah diubah pengguna lain. Tutup editor dan muat ulang layer sebelum mengedit.');
                }
            }
            $packages = [['name' => $name, 'components' => $components]];
            if ($divideField !== '') {
                if (!in_array($divideField, array_column($fields, 'name'), true)) throw new InvalidArgumentException('Field pemisah tidak ditemukan.');
                $groups = [];
                foreach ($collection['features'] as $feature) {
                    $value = $feature['properties'][$divideField] ?? null;
                    $key = json_encode($value, JSON_THROW_ON_ERROR);
                    if (!isset($groups[$key])) $groups[$key] = ['value' => $value, 'features' => []];
                    $groups[$key]['features'][] = $feature;
                }
                if (count($groups) < 2 || count($groups) > 50) throw new InvalidArgumentException('Divide layer membutuhkan 2–50 nilai field yang berbeda.');
                $packages = [];
                foreach ($groups as $group) {
                    $suffix = $group['value'] === null ? 'kosong' : (is_bool($group['value']) ? ($group['value'] ? 'ya' : 'tidak') : (string)$group['value']);
                    $label = preg_replace('/[\x00-\x1F\x7F]/u', '', $name . ' - ' . $suffix) ?? $name;
                    $label = function_exists('mb_strcut') ? mb_strcut($label, 0, 160, 'UTF-8') : substr($label, 0, 160);
                    $packages[] = ['name' => $label, 'components' => MapsShapefileWriter::build(['type' => 'FeatureCollection', 'features' => $group['features']], $fields)];
                }
            }
            $savedIds = [];
            foreach ($packages as $package) {
                $components = $package['components'];
                $scopeDirectory = preg_replace('/[^A-Za-z0-9._-]/', '_', $scope['kd_wilayah'] . '-' . $scope['kd_opd']);
                $relativeDirectory = 'storage/uploads/maps/' . $scopeDirectory . '/' . bin2hex(random_bytes(16));
                $directory = dirname(__DIR__, 2) . '/' . $relativeDirectory;
                if (!mkdir($directory, 0770, true) && !is_dir($directory)) throw new RuntimeException('Folder SHP tidak dapat dibuat.');
                $directories[] = $directory;
                foreach ($components as $extension => $contents) {
                    if (file_put_contents($directory . '/layer.' . $extension, $contents, LOCK_EX) !== strlen($contents)) throw new RuntimeException('Komponen SHP gagal disimpan.');
                }
                $data = [
                    'nama_layer' => $package['name'], 'original_name' => $package['name'] . '.zip', 'storage_dir' => $relativeDirectory,
                    'components_json' => json_encode(array_keys($components), JSON_THROW_ON_ERROR),
                    'ukuran' => array_sum(array_map('strlen', $components)),
                ];
                if ($id && $divideField === '') {
                    $db->update('maps_layers', $data, 'WHERE id=?', [$id]);
                    $savedIds[] = $id;
                } else {
                    $db->insert('maps_layers', $data + [
                        'kd_wilayah' => $scope['kd_wilayah'], 'kd_opd' => $scope['kd_opd'],
                        'username_insert' => (string)($user['username'] ?? 'user'), 'user_id' => (int)$user['id'],
                        'tgl_insert' => date('Y-m-d H:i:s'), 'is_deleted' => 0,
                    ]);
                    $savedIds[] = (int)$db->lastInsertId();
                }
            }
            $db->commit();
            $transaction = false;
            // Previous component folders remain available as a recoverable snapshot.
            echo JsonResponse::success('Geometri dan field SHP berhasil disimpan.', [], ['id' => $savedIds[0], 'ids' => $savedIds]);
        } catch (Throwable $e) {
            if ($transaction && $db) $db->rollback();
            foreach ($directories as $directory) {
                foreach (glob($directory . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
                rmdir($directory);
            }
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        }
    }

    public function download(): void
    {
        $temporary = null;
        try {
            $user = $this->requireUser();
            $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('ID layer tidak valid.');
            [$where, $params] = $this->scopeFilter($user);
            $row = DB::getInstance()->query("SELECT storage_dir,components_json FROM maps_layers WHERE id=? AND is_deleted=0{$where}", [$id, ...$params])->fetch();
            if (!$row) throw new RuntimeException('Layer tidak ditemukan dalam wilayah/OPD Anda.');
            $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/maps');
            $directory = realpath(dirname(__DIR__, 2) . '/' . $row['storage_dir']);
            if (!$root || !$directory || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) throw new RuntimeException('Folder SHP tidak tersedia.');
            if (!class_exists(ZipArchive::class)) throw new RuntimeException('Ekstensi ZIP tidak tersedia.');
            $temporary = tempnam(sys_get_temp_dir(), 'maps-download-');
            if (!$temporary) throw new RuntimeException('Paket unduhan gagal dibuat.');
            $zip = new ZipArchive();
            if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Paket ZIP gagal dibuat.');
            foreach (json_decode($row['components_json'], true) ?: [] as $part) {
                if (!in_array($part, self::SHAPEFILE_COMPONENTS, true)) continue;
                $file = realpath($directory . '/layer.' . $part);
                if (!$file || !str_starts_with($file, $directory . DIRECTORY_SEPARATOR) || !is_file($file)) throw new RuntimeException('Komponen SHP tidak tersedia.');
                $zip->addFile($file, 'layer.' . $part);
            }
            if (!$zip->close()) throw new RuntimeException('Paket ZIP gagal diselesaikan.');
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="layer-' . $id . '.zip"');
            header('Content-Length: ' . filesize($temporary));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($temporary);
        } catch (Throwable $e) {
            $this->beginJson();
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        } finally {
            if ($temporary && is_file($temporary)) unlink($temporary);
        }
    }

    public function file(): void
    {
        $user = $this->requireUser();
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $part = strtolower((string)($_GET['part'] ?? ''));
        if (!$id || !in_array($part, self::SHAPEFILE_COMPONENTS, true)) {
            http_response_code(400);
            exit('Permintaan file peta tidak valid.');
        }

        [$where, $params] = $this->scopeFilter($user, 'm.');
        $row = DB::getInstance()->query(
            "SELECT m.storage_dir,m.components_json,m.original_name
             FROM maps_layers m WHERE m.id=? AND m.is_deleted=0{$where} LIMIT 1",
            [$id, ...$params]
        )->fetch();
        $components = $row ? (json_decode((string)$row['components_json'], true) ?: []) : [];
        if (!$row || !in_array($part, $components, true)) {
            http_response_code(404);
            exit('Komponen shapefile tidak ditemukan.');
        }

        $root = realpath(dirname(__DIR__, 2) . '/storage/uploads/maps');
        $directory = realpath(dirname(__DIR__, 2) . '/' . $row['storage_dir']);
        $file = $directory ? realpath($directory . '/layer.' . $part) : false;
        if (!$root || !$directory || !$file || !str_starts_with($directory, $root . DIRECTORY_SEPARATOR)
            || !str_starts_with($file, $directory . DIRECTORY_SEPARATOR) || !is_file($file)) {
            http_response_code(404);
            exit('File shapefile tidak tersedia.');
        }

        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="' . rawurlencode((string)$row['original_name']) . '"');
        readfile($file);
        exit;
    }

    public function delete(): void
    {
        $this->beginJson();
        try {
            $user = $this->requireUser();
            if (!$this->canManageLayers($user)) {
                throw new RuntimeException('Role Anda tidak dapat menghapus layer peta.');
            }
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) throw new InvalidArgumentException('Layer peta tidak valid.');
            [$where, $params] = $this->scopeFilter($user);
            $db = DB::getInstance();
            $exists = $db->query("SELECT id FROM maps_layers WHERE id=? AND is_deleted=0{$where} LIMIT 1", [$id, ...$params])->fetch();
            if (!$exists) throw new RuntimeException('Layer tidak ditemukan dalam wilayah/OPD Anda.');
            $db->update('maps_layers', ['is_deleted' => 1], 'WHERE id=?', [$id]);
            echo JsonResponse::success('Layer berhasil dihapus dari peta.');
        } catch (Throwable $e) {
            echo JsonResponse::error($e->getMessage(), $e instanceof DatabaseError ? $e->httpStatus : 400);
        }
    }

    private function beginJson(): void
    {
        if (ob_get_level() > 0) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
    }

    private function requireUser(): array
    {
        if (!Auth::check()) throw new RuntimeException('Sesi login tidak valid.');
        return Auth::user();
    }

    private function canManageLayers(array $user): bool
    {
        return in_array((string)($user['type_user'] ?? ''), self::MANAGER_ROLES, true)
            && !empty($user['kd_wilayah'])
            && !empty($user['kd_opd'])
            && (string)$user['kd_opd'] !== '0';
    }

    private function requireOpdScope(array $user): array
    {
        $wilayah = trim((string)($user['kd_wilayah'] ?? ''));
        $opd = trim((string)($user['kd_opd'] ?? ''));
        if ($wilayah === '' || $opd === '' || $opd === '0') {
            throw new RuntimeException('Pilih atau lengkapi wilayah dan OPD sebelum mengelola layer peta.');
        }
        return ['kd_wilayah' => $wilayah, 'kd_opd' => $opd];
    }

    private function scopeFilter(array $user, string $alias = ''): array
    {
        $prefix = $alias !== '' ? $alias : '';
        $where = '';
        $params = [];
        $role = (string)($user['type_user'] ?? '');
        if ($role === 'super_admin') {
            foreach (['kd_wilayah' => 'scope_kd_wilayah', 'kd_opd' => 'scope_kd_opd'] as $column => $sessionKey) {
                if (!empty($_SESSION[$sessionKey])) {
                    $where .= " AND {$prefix}{$column}=?";
                    $params[] = (string)$_SESSION[$sessionKey];
                }
            }
        } elseif (in_array($role, ['admin_wilayah', 'tapd'], true)) {
            $wilayah = trim((string)($user['kd_wilayah'] ?? ''));
            if ($wilayah === '') throw new RuntimeException('Wilayah pengguna belum ditentukan.');
            $where .= " AND {$prefix}kd_wilayah=?";
            $params[] = $wilayah;
            if (!empty($_SESSION['scope_kd_opd'])) {
                $where .= " AND {$prefix}kd_opd=?";
                $params[] = (string)$_SESSION['scope_kd_opd'];
            }
        } else {
            $scope = $this->requireOpdScope($user);
            $where .= " AND {$prefix}kd_wilayah=? AND {$prefix}kd_opd=?";
            $params[] = $scope['kd_wilayah'];
            $params[] = $scope['kd_opd'];
        }
        return [$where, $params];
    }

    private function normalizeFiles(array $upload): array
    {
        if (!isset($upload['name']) || !is_array($upload['name'])) return [];
        $files = [];
        foreach ($upload['name'] as $index => $name) {
            if ((int)($upload['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $files[] = [
                'name' => (string)$name,
                'tmp_name' => (string)($upload['tmp_name'][$index] ?? ''),
                'size' => (int)($upload['size'][$index] ?? 0),
                'error' => (int)($upload['error'][$index] ?? UPLOAD_ERR_NO_FILE),
            ];
        }
        return $files;
    }

    private function readShapefileArchive(string $path): array
    {
        $archive = new ZipArchive();
        if ($archive->open($path) !== true) throw new InvalidArgumentException('Paket ZIP tidak dapat dibuka.');
        $componentExtensions = self::SHAPEFILE_COMPONENTS;
        usort($componentExtensions, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));
        try {
            if ($archive->numFiles < 1 || $archive->numFiles > 64) {
                throw new InvalidArgumentException('Paket ZIP harus berisi maksimal 64 berkas.');
            }
            $shapefiles = [];
            $entries = [];
            $expandedBytes = 0;
            foreach (range(0, $archive->numFiles - 1) as $index) {
                $stat = $archive->statIndex($index);
                if (!$stat || str_ends_with((string)$stat['name'], '/')) continue;
                $archiveName = str_replace('\\', '/', (string)$stat['name']);
                $name = basename($archiveName);
                if (str_starts_with($name, '._') || str_contains('/' . $archiveName, '/__MACOSX/')) continue;
                $lowerName = strtolower($name);
                $extension = null;
                foreach ($componentExtensions as $candidate) {
                    if (str_ends_with($lowerName, '.' . $candidate)) {
                        $extension = $candidate;
                        break;
                    }
                }
                if ($extension === null) continue;
                $baseName = substr($lowerName, 0, -strlen('.' . $extension));
                if ($baseName === '') throw new InvalidArgumentException('Nama komponen shapefile di dalam ZIP tidak valid.');
                $entries[] = ['index' => $index, 'extension' => $extension, 'base' => $baseName, 'size' => (int)$stat['size']];
                if ($extension === 'shp') $shapefiles[] = $baseName;
                $expandedBytes += (int)$stat['size'];
                if ((int)$stat['size'] > self::MAX_FILE_BYTES || $expandedBytes > self::MAX_LAYER_BYTES) {
                    throw new InvalidArgumentException('Batas komponen adalah 32 MB per file dan 96 MB seluruh shapefile.');
                }
            }
            if (count(array_unique($shapefiles)) !== 1) {
                throw new InvalidArgumentException('Paket ZIP harus berisi tepat satu file .shp.');
            }
            $shapefileBase = $shapefiles[0];
            $components = [];
            foreach ($entries as $entry) {
                if ($entry['base'] !== $shapefileBase) continue;
                if (isset($components[$entry['extension']])) {
                    throw new InvalidArgumentException('Paket ZIP berisi komponen shapefile duplikat.');
                }
                $contents = $archive->getFromIndex($entry['index']);
                if (!is_string($contents) || strlen($contents) !== $entry['size']) {
                    throw new RuntimeException('Berkas shapefile di dalam ZIP gagal dibaca.');
                }
                $components[$entry['extension']] = $contents;
            }
            if (!isset($components['shp'])) throw new InvalidArgumentException('File .shp wajib ada di dalam ZIP.');
            return $components;
        } finally {
            $archive->close();
        }
    }

    private function validateCategories($categories): array
    {
        if (!is_array($categories) || count($categories) > 1000) {
            throw new InvalidArgumentException('Kategori harus berupa daftar maksimal 1.000 nilai.');
        }
        $validated = [];
        $seen = [];
        foreach ($categories as $category) {
            if (!is_array($category) || !array_key_exists('value', $category)) {
                throw new InvalidArgumentException('Format kategori simbologi tidak valid.');
            }
            $value = (string)$category['value'];
            if (strlen($value) > 255 || isset($seen[$value])) {
                throw new InvalidArgumentException('Nilai kategori terlalu panjang atau duplikat.');
            }
            $seen[$value] = true;
            $validated[] = [
                'value' => $value,
                'color' => $this->validColor($category['color'] ?? null),
                'line_style' => $this->validLineStyle($category['line_style'] ?? 'solid'),
                'weight' => $this->boundedNumber($category['weight'] ?? 2, 0.5, 10),
            ];
        }
        return $validated;
    }

    private function validColor($value): string
    {
        $value = (string)$value;
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) throw new InvalidArgumentException('Warna simbologi tidak valid.');
        return strtolower($value);
    }

    private function validLineStyle($value): string
    {
        $value = (string)$value;
        if (!in_array($value, ['solid', 'dash', 'dot', 'dash-dot'], true)) {
            throw new InvalidArgumentException('Jenis garis simbologi tidak valid.');
        }
        return $value;
    }

    private function validLabelFont($value): string
    {
        $value = (string)$value;
        if (!in_array($value, ['Arial, sans-serif', 'Verdana, sans-serif', 'Georgia, serif', 'monospace'], true)) {
            throw new InvalidArgumentException('Jenis font label tidak valid.');
        }
        return $value;
    }

    private function boundedNumber($value, float $min, float $max): float
    {
        if (!is_numeric($value)) throw new InvalidArgumentException('Nilai simbologi tidak valid.');
        $number = (float)$value;
        if (!is_finite($number) || $number < $min || $number > $max) throw new InvalidArgumentException('Nilai simbologi berada di luar batas.');
        return $number;
    }

    private function validFieldName($value): string
    {
        $value = (string)$value;
        if ($value !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,10}$/', $value)) {
            throw new InvalidArgumentException('Nama field label tidak valid.');
        }
        return $value;
    }
}
