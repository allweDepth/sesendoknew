<?php

require_once __DIR__.'/BudgetScheduleService.php';
require_once __DIR__.'/UserSubActivityAssignments.php';

final class BudgetDetailAccess
{
    public const TABLES = [
        'rkpd'=>'rkpd_neo', 'renja'=>'renja_neo', 'rka'=>'rka_neo', 'dpa'=>'dpa_neo',
        'rkpd_p'=>'rkpd_p_neo', 'renja_p'=>'renja_p_neo', 'rka_p'=>'rka_p_neo', 'dppa'=>'dppa_neo',
    ];
    public const MANAGERS = ['super_admin','admin_wilayah','admin_opd','kepala_opd','pa_kpa'];
    public const SCOPED_EDITORS = ['ppk','pptk','staf_opd','editor'];
    public const OTHER_DETAIL_EDITORS = ['ppk_skpd','bendahara','pejabat_pengadaan','pokja_ulp'];

    public static function allowsRole(array $user, string $action): bool
    {
        $role = $user['type_user'] ?? 'viewer';
        if ($action === 'view' || in_array($role, self::MANAGERS, true)) return true;
        return $action === 'delete' ? $role === 'pptk' : in_array($role, [...self::SCOPED_EDITORS, ...self::OTHER_DETAIL_EDITORS], true);
    }

    public static function assertAssignment(DB $db, array $user, string $code, string $action): void
    {
        if (!self::allowsRole($user, $action)) throw new RuntimeException('Role ini hanya memiliki akses baca pada dokumen anggaran.');
        if ($action !== 'view' && $code === '') throw new InvalidArgumentException('Pilih subkegiatan untuk mengubah dokumen.');
        $flag = match ($action) {
            'view' => 'dapat_lihat',
            'delete' => 'dapat_hapus',
            default => 'dapat_input',
        };
        if (!(new UserSubActivityAssignments($db))->permits($user, $code, $flag)) {
            throw new RuntimeException('Aksi ini di luar penugasan aktif subkegiatan pengguna.');
        }
    }

    public static function assertUnlocked(DB $db, string $table, array $scope, string $code, bool $lock = false): void
    {
        if (!in_array($table, self::TABLES, true) || $code === '') return;
        $rows = $db->query(
            "SELECT kunci,setujui FROM `$table` WHERE kd_wilayah=? AND kd_opd=? AND tahun=?
             AND kd_sub_keg=? AND is_deleted=0".($lock ? ' FOR UPDATE' : ' AND (kunci=1 OR setujui=1) LIMIT 1'),
            [...$scope,$code]
        );
        foreach ($rows as $row) {
            if ($row['kunci'] || $row['setujui']) {
                throw new RuntimeException('Dokumen sub kegiatan sudah disetujui atau dikunci.');
            }
        }
    }
}
