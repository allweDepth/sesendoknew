<?php

require_once __DIR__ . '/../Services/CrudHistoryService.php';
require_once __DIR__ . '/../Services/RowChangeAuditService.php';

final class CrudHistoryController extends Controller
{
    public function index(): void
    {
        if (!$this->allow()) return;
        $filters = $this->filters(INPUT_GET);
        if (filter_input(INPUT_GET, 'mode') === 'perubahan') {
            $data = (new RowChangeAuditService(DB::getInstance()))->page(...array_values($filters));
            $this->view('crud_history/changes', [...$data, 'filters' => $filters]);
            return;
        }
        $data = (new CrudHistoryService(DB::getInstance()))->page(...array_values($filters));
        $flash = $_SESSION['crud_history_flash'] ?? null;
        unset($_SESSION['crud_history_flash']);
        $this->view('crud_history/index', [...$data, 'filters' => $filters, 'flash' => $flash]);
    }

    public function replay(): void
    {
        if (!$this->allow()) return;
        $id = filter_input(INPUT_POST, 'log_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $direction = $_POST['direction'] ?? null;
        if (!$id || !is_string($direction)) {
            http_response_code(422);
            echo 'Aksi riwayat tidak valid.';
            return;
        }
        try {
            (new CrudHistoryService(DB::getInstance()))->replay($id, $direction, (string)Auth::user()['username']);
            $_SESSION['crud_history_flash'] = ['success' => true, 'message' => 'Perubahan berhasil diproses dan dicatat.'];
        } catch (DomainException | InvalidArgumentException $error) {
            $_SESSION['crud_history_flash'] = ['success' => false, 'message' => $error->getMessage()];
        }
        header('Location: ' . app_url('/riwayat-crud?' . http_build_query($this->filters(INPUT_POST))), true, 303);
    }

    private function allow(): bool
    {
        if (Auth::check() && (Auth::user()['type_user'] ?? '') === 'super_admin') return true;
        http_response_code(403);
        echo 'Riwayat CRUD hanya tersedia untuk Super Admin.';
        return false;
    }

    private function filters(int $source): array
    {
        return [
            'table' => substr(trim((string)filter_input($source, 'table')), 0, 100),
            'username' => mb_substr(trim((string)filter_input($source, 'username')), 0, 255),
            'page' => (int)filter_input($source, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
        ];
    }
}
