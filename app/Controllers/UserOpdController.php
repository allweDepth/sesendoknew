<?php

require_once __DIR__.'/../Core/Auth.php';
require_once __DIR__.'/../Services/JsonResponse.php';
require_once __DIR__.'/../Services/UserSubActivityAssignments.php';
require_once __DIR__.'/../Services/OpdMenuAccess.php';

class UserOpdController extends Controller
{
    private const REGIONAL = ['super_admin', 'admin_wilayah'];
    private const ASSIGNABLE = ['pa_kpa', 'ppk', 'pptk', 'ppk_skpd', 'bendahara', 'pejabat_pengadaan', 'pokja_ulp', 'staf_opd', 'viewer'];

    private function guard(): array
    {
        if (!Auth::check()) throw new RuntimeException('Sesi login tidak valid.');
        $user = Auth::user();
        if (!in_array($user['type_user'], OpdMenuAccess::USER_MANAGERS, true)) {
            throw new RuntimeException('Pengguna tidak memiliki akses untuk mengelola user OPD.');
        }
        return $user;
    }

    private function roles(array $user): array
    {
        if ($this->regional($user)) return array_merge(['admin_opd', 'kepala_opd'], self::ASSIGNABLE);
        if ($user['type_user'] === 'pa_kpa') return array_values(array_diff(self::ASSIGNABLE, ['pa_kpa']));
        return self::ASSIGNABLE;
    }

    private function regional(array $user): bool
    {
        return in_array($user['type_user'], self::REGIONAL, true);
    }

    public function index(): void
    {
        try {
            $user = $this->guard();
            $roles = $this->roles($user);
            $roleMatrix = require __DIR__.'/../Config/role_matrix.php';
            $this->view('pengaturan/user_opd', [
                'roles' => $roles,
                'roleMatrix' => $roleMatrix,
                'menuAccess' => OpdMenuAccess::matrix(array_keys($roleMatrix)),
                'user' => $user,
                'regional' => $this->regional($user),
                'officialScopeReady' => OpdMenuAccess::hasOpdYear(Auth::scopedUser()),
                'canManageOfficials' => in_array($user['type_user'], OpdMenuAccess::PERSONNEL_EDITORS, true),
                'canAssign' => in_array($user['type_user'], UserSubActivityAssignments::MANAGERS, true),
                'assignmentRoles' => UserSubActivityAssignments::ROLES,
            ]);
        } catch (Throwable $e) {
            http_response_code(403);
            echo htmlspecialchars($e->getMessage());
        }
    }

    public function list(): void
    {
        $this->json(function (array $user, DB $db) {
            $roles = $this->roles($user);
            $sql = 'SELECT id,pegawai_id,username,email,nama,nip,kd_opd,nama_org,kd_wilayah,type_user,tahun,kontak_person,
                    (disable=1 OR disable_login=1) AS disable FROM user_sesendok_biila WHERE kd_wilayah=?';
            $params = [$user['kd_wilayah']];
            if (!$this->regional($user)) {
                $sql .= ' AND kd_opd=?';
                $params[] = $user['kd_opd'];
            }
            $placeholders = implode(',', array_fill(0, count($roles), '?'));
            $rows = $db->query("$sql AND type_user IN ($placeholders) ORDER BY nama", [...$params, ...$roles])->fetchAll();
            return JsonResponse::success('Daftar user OPD', [], $rows);
        });
    }

    public function employees(): void
    {
        $this->json(function (array $user, DB $db) {
            [$sql, $params] = $this->employeeQuery($user);
            $rows = $db->query("$sql ORDER BY nama,id", $params)->fetchAll();
            return JsonResponse::success('Daftar ASN sesuai lingkup pengelola', [], $rows);
        });
    }

    private function employeeQuery(array $user): array
    {
        $sql = 'SELECT id,kd_wilayah,kd_opd,CONCAT_WS(" ",NULLIF(gelar_depan,""),nama,NULLIF(gelar,"")) AS nama,
                nip,email,kontak_person FROM db_asn_pemda_neo
                WHERE kd_wilayah=? AND is_deleted=0 AND disable=0 AND COALESCE(aktif,1)=1';
        $params = [$user['kd_wilayah']];
        if (!$this->regional($user)) {
            $sql .= ' AND kd_opd=?';
            $params[] = $user['kd_opd'];
        }
        return [$sql, $params];
    }

    private function employee(DB $db, array $user, int $id): array
    {
        [$sql, $params] = $this->employeeQuery($user);
        $employee = $db->query("$sql AND id=?", [...$params, $id])->fetch();
        if (!$employee) throw new InvalidArgumentException('Pilih ASN aktif dari wilayah atau OPD yang dikelola.');
        return $employee;
    }

    private function target(DB $db, array $user, int $id, bool $lock = false): array
    {
        $row = $db->query(
            'SELECT id,pegawai_id,kd_wilayah,kd_opd,type_user,nama_org FROM user_sesendok_biila WHERE id=?'.($lock ? ' FOR UPDATE' : ''),
            [$id]
        )->fetch();
        if (!$row || !in_array($row['type_user'], $this->roles($user), true)
            || $row['kd_wilayah'] !== $user['kd_wilayah']
            || (!$this->regional($user) && $row['kd_opd'] !== $user['kd_opd'])) {
            throw new InvalidArgumentException('User di luar lingkup pengelola.');
        }
        return $row;
    }

    private function scope(array $user, array $employee): array
    {
        $year = (int)($user['tahun'] ?? 0);
        if (!$year || empty($employee['kd_opd'])) throw new InvalidArgumentException('OPD ASN dan tahun aktif harus tersedia.');
        return [$employee['kd_wilayah'], $employee['kd_opd'], $year];
    }

    public function assignments(): void
    {
        $this->json(function (array $user, DB $db) {
            $id = (int)($_GET['id'] ?? 0);
            $target = $id ? $this->target($db, $user, $id) : null;
            $employee = $this->employee($db, $user, (int)($_GET['pegawai_id'] ?? 0));
            $scope = $this->scope($user, $employee);
            $service = new UserSubActivityAssignments($db);
            $role = (string)($_GET['type_user'] ?? '');
            if (!in_array($role, $this->roles($user), true)) throw new InvalidArgumentException('Role di luar kewenangan pengelola.');
            $sameScope = $target && (int)$target['pegawai_id'] === (int)$employee['id']
                && $target['kd_opd'] === $employee['kd_opd'] && $target['type_user'] === $role;
            $manuallyAssignable = isset(UserSubActivityAssignments::ROLES[$role]);
            $rows = $service->rows($sameScope && $manuallyAssignable ? $id : 0, $scope);
            return JsonResponse::success('Penugasan subkegiatan', [], [
                'scope' => $scope,
                'options' => $manuallyAssignable ? $service->options($scope) : [],
                'assignments' => $rows,
                'official_assignments' => $service->officialRows((int)$employee['id'], $scope, $role),
                'revision' => $service->revision($rows),
            ]);
        });
    }

    public function save(): void
    {
        $this->json(function (array $user, DB $db) {
            $role = (string)($_POST['type_user'] ?? '');
            if (!in_array($role, $this->roles($user), true)) throw new InvalidArgumentException('Role di luar kewenangan pengelola.');
            $employee = $this->employee($db, $user, (int)($_POST['pegawai_id'] ?? 0));
            $id = (int)($_POST['id'] ?? 0);
            $username = trim((string)($_POST['username'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Isi username dan email login yang valid.');
            }
            if ((!$id || $password !== '') && strlen($password) < 8) {
                throw new InvalidArgumentException('Password minimal 8 karakter.');
            }
            $disable = empty($_POST['disable']) ? 0 : 1;
            $db->begin();
            $target = $id ? $this->target($db, $user, $id, true) : null;
            $scopeChanged = $target && ($target['type_user'] !== $role || $target['kd_opd'] !== $employee['kd_opd']
                || (int)$target['pegawai_id'] !== (int)$employee['id']);
            $org = $db->query(
                'SELECT uraian FROM organisasi_neo WHERE kode=? AND kd_wilayah=? AND is_deleted=0 ORDER BY disable,id DESC LIMIT 1',
                [$employee['kd_opd'], $employee['kd_wilayah']]
            )->fetchColumn();
            $data = [
                'pegawai_id' => $employee['id'], 'username' => $username, 'email' => $email,
                'nama' => $employee['nama'], 'nip' => $employee['nip'], 'type_user' => $role,
                'kontak_person' => $employee['kontak_person'] ?? '', 'kd_wilayah' => $employee['kd_wilayah'],
                'kd_opd' => $employee['kd_opd'], 'nama_org' => $org ?: (($target['kd_opd'] ?? null) === $employee['kd_opd'] ? $target['nama_org'] : ($employee['kd_opd'] ?: 'OPD')),
                'disable' => $disable, 'disable_login' => $disable,
            ];
            if ($password !== '') $data['password'] = password_hash($password, PASSWORD_DEFAULT);
            if ($db->query('SELECT id FROM user_sesendok_biila WHERE (username=? OR email=?) AND id<>? LIMIT 1', [$username, $email, $id])->fetch()) {
                throw new InvalidArgumentException('Username atau email sudah digunakan.');
            }
            if ($target) {
                $db->update('user_sesendok_biila', $data, 'WHERE id=?', [$id]);
            } else {
                $data['tahun'] = $user['tahun'];
                $data['tgl_daftar'] = date('Y-m-d H:i:s');
                $id = $db->insert('user_sesendok_biila', $data);
            }
            $service = new UserSubActivityAssignments($db);
            if ($scopeChanged) $service->revoke($id);
            if (isset($_POST['assignments'])) {
                $this->saveAssignments($service, $user, $employee, $id, $role);
            }
            $db->commit();
            return JsonResponse::success('User berhasil disimpan dari master kepegawaian', ['id' => $id]);
        });
    }

    private function saveAssignments(UserSubActivityAssignments $service, array $user, array $employee, int $id, string $role): void
    {
        if (!in_array($user['type_user'], UserSubActivityAssignments::MANAGERS, true) || !isset(UserSubActivityAssignments::ROLES[$role])) {
            throw new InvalidArgumentException('Pengelola atau role ini tidak dapat mengubah penugasan subkegiatan.');
        }
        $scope = $this->scope($user, $employee);
        $rows = $service->rows($id, $scope);
        $submittedScope = json_decode((string)($_POST['assignment_scope'] ?? ''), true);
        if ($submittedScope !== $scope || $service->revision($rows) !== ($_POST['assignment_revision'] ?? '')) {
            throw new InvalidArgumentException('Penugasan atau tahun aktif sudah berubah. Buka ulang editor.');
        }
        $entries = json_decode((string)$_POST['assignments'], true);
        if (!is_array($entries) || !array_is_list($entries)) throw new InvalidArgumentException('Format penugasan tidak valid.');
        $service->replace($id, $scope, $role, $entries, $rows, $user['username']);
    }

    public function delete(): void
    {
        $this->json(function (array $user, DB $db) {
            $id = (int)($_POST['id'] ?? 0);
            $db->begin();
            $this->target($db, $user, $id, true);
            $db->update('user_sesendok_biila', ['disable' => 1, 'disable_login' => 1], 'WHERE id=?', [$id]);
            (new UserSubActivityAssignments($db))->revoke($id);
            $db->commit();
            return JsonResponse::success('User dinonaktifkan dan penugasannya dicabut');
        });
    }

    private function json(callable $action): void
    {
        header('Content-Type: application/json;charset=UTF-8');
        try {
            $user = $this->guard();
        } catch (Throwable $e) {
            echo JsonResponse::error($e->getMessage(), 403);
            return;
        }
        $db = null;
        try {
            $db = DB::getInstance();
            echo $action($user, $db);
        } catch (Throwable $e) {
            if ($db && $db->inTransaction()) $db->rollback();
            echo JsonResponse::error($e->getMessage(), 400);
        }
    }
}
