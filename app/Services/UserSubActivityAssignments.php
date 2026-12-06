<?php

final class UserSubActivityAssignments
{
    public const MANAGERS = ['admin_wilayah', 'kepala_opd'];
    public const ROLES = [
        'ppk' => 'PPK',
        'pptk' => 'PPTK',
        'pejabat_pengadaan' => 'PEJABAT_PENGADAAN',
        'staf_opd' => 'STAF',
        'viewer' => 'VIEWER',
    ];

    public function __construct(private DB $db) {}

    private const SCOPED_ROLES = ['ppk','pptk','staf_opd','editor','viewer','user','pejabat_pengadaan','pokja_ulp'];
    private const OFFICIAL_ROLES = ['ppk' => 'PPK', 'pptk' => 'PPTK'];

    public static function isScoped(array $user): bool
    {
        return in_array($user['type_user'] ?? 'viewer', self::SCOPED_ROLES, true);
    }

    public static function userScope(array $user): array
    {
        return [$user['kd_wilayah'] ?? '', $user['kd_opd'] ?? '', (int)($user['tahun'] ?? 0)];
    }

    public function officialRows(int $employeeId, array $scope, string $role): array
    {
        return $this->db->query(
            "SELECT id,kd_sub_keg,jenis_pejabat AS peran,nomor_sk,berlaku_mulai,berlaku_sampai,
                (jenis_pejabat=?) AS matches_login_role,
                CASE WHEN CURDATE()<berlaku_mulai THEN 'Terjadwal' WHEN CURDATE()>berlaku_sampai THEN 'Berakhir' ELSE 'Aktif' END AS status
             FROM pejabat_tahunan_neo WHERE pegawai_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND jenis_pejabat IN ('PPK','PPTK')
               AND is_deleted=0 AND COALESCE(kd_sub_keg,'')<>'' ORDER BY kd_sub_keg,berlaku_mulai,id",
            [self::OFFICIAL_ROLES[$role] ?? '', $employeeId, ...$scope]
        )->fetchAll();
    }

    public function activeCodes(array $user, string $flag = 'dapat_lihat'): array
    {
        [$sql, $params] = self::grantQuery($user, $flag, 's.kd_wilayah=? AND s.kd_opd=? AND s.tahun=?', self::userScope($user));
        return $this->db->query($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function permits(array $user, string $code, string $flag = 'dapat_lihat'): bool
    {
        if (!self::isScoped($user)) return true;
        return $code !== '' && in_array($code, $this->activeCodes($user, $flag), true);
    }

    public static function condition(array $user, string $alias, string $flag = 'dapat_lihat'): array
    {
        if (!self::isScoped($user)) return ['', []];
        if (!preg_match('/^[A-Za-z_]+$/D', $alias)) throw new InvalidArgumentException('Alias penugasan tidak valid.');
        $fields = ['kd_wilayah','kd_opd','kd_sub_keg'];
        $filter = implode(' AND ', array_map(
            static fn($field) => "s.$field COLLATE utf8mb4_unicode_ci=$alias.$field COLLATE utf8mb4_unicode_ci",
            $fields
        ))." AND s.tahun=$alias.tahun";
        [$sql, $params] = self::grantQuery($user, $flag, $filter, []);
        return [" AND EXISTS ($sql)", $params];
    }

    private static function grantQuery(array $user, string $flag, string $filter, array $filterArgs): array
    {
        if (!in_array($flag, ['dapat_lihat','dapat_input','dapat_hapus'], true)) {
            throw new InvalidArgumentException('Izin penugasan tidak valid.');
        }
        $userId = (int)($user['id'] ?? 0);
        $active = "s.is_deleted=0 AND s.berlaku_mulai<=CURDATE() AND s.berlaku_sampai>=CURDATE() AND COALESCE(s.kd_sub_keg,'')<>''";
        $sql = "SELECT s.kd_sub_keg COLLATE utf8mb4_unicode_ci AS kd_sub_keg FROM user_subkegiatan_neo s
                WHERE s.user_id=? AND s.dapat_lihat=1 AND s.$flag=1 AND $active AND $filter";
        $params = [$userId, ...$filterArgs];
        $role = $user['type_user'] ?? '';
        if (isset(self::OFFICIAL_ROLES[$role]) && ($flag !== 'dapat_hapus' || $role === 'pptk')) {
            // Derive access from the current account and official record to make
            // expiry, reassignment and revocation effective without a second write.
            $sql .= " UNION SELECT s.kd_sub_keg COLLATE utf8mb4_unicode_ci FROM pejabat_tahunan_neo s
                JOIN user_sesendok_biila u ON u.id=? AND u.pegawai_id=s.pegawai_id
                  AND BINARY u.kd_wilayah=BINARY s.kd_wilayah AND BINARY u.kd_opd=BINARY s.kd_opd
                JOIN db_asn_pemda_neo e ON e.id=s.pegawai_id
                  AND BINARY e.kd_wilayah=BINARY s.kd_wilayah AND BINARY e.kd_opd=BINARY s.kd_opd
                WHERE u.type_user=? AND u.disable=0 AND u.disable_login=0
                  AND e.is_deleted=0 AND e.disable=0 AND COALESCE(e.aktif,1)=1
                  AND s.jenis_pejabat=? AND $active AND $filter";
            array_push($params, $userId, $role, self::OFFICIAL_ROLES[$role], ...$filterArgs);
        }
        return [$sql, $params];
    }

    public function options(array $scope): array
    {
        $sources = ['group_sub_kegiatan', 'renja_neo', 'rka_neo', 'dpa_neo', 'renja_p_neo', 'rka_p_neo', 'dppa_neo'];
        $selects = [];
        $params = [];
        foreach ($sources as $table) {
            $group = $table === 'group_sub_kegiatan';
            $filter = $group ? 'COALESCE(disable,0)=0' : 'is_deleted=0';
            $label = $group ? "NULLIF(nama_sub_keg,'')" : 'NULL';
            $selects[] = "SELECT CONVERT(kd_sub_keg USING utf8mb4) COLLATE utf8mb4_unicode_ci AS code,
                $label AS label FROM `$table` WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND $filter
                AND kd_sub_keg IS NOT NULL AND kd_sub_keg<>''";
            array_push($params, ...$scope);
        }
        $sourceSql = implode(' UNION ALL ', $selects);
        return $this->db->query(
            "SELECT available.code, COALESCE(MAX(available.label),MAX(r.uraian)) AS label
             FROM ($sourceSql) available
             LEFT JOIN rekening_kegiatan r ON r.level='sub_kegiatan'
                AND CONVERT(r.kode USING utf8mb4) COLLATE utf8mb4_unicode_ci=available.code
             GROUP BY available.code ORDER BY available.code",
            $params
        )->fetchAll();
    }

    public function rows(int $userId, array $scope): array
    {
        if (!$userId) return [];
        return $this->db->query(
            'SELECT id,kd_sub_keg,peran,berlaku_mulai,berlaku_sampai,dapat_lihat,dapat_input,dapat_setujui,dapat_hapus,keterangan
             FROM user_subkegiatan_neo WHERE user_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 ORDER BY id',
            [$userId, ...$scope]
        )->fetchAll();
    }

    public function revision(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function replace(int $userId, array $scope, string $role, array $entries, array $existing, string $actor): void
    {
        $options = $this->options($scope);
        $codes = array_fill_keys(array_column($options, 'code'), true);
        $previous = array_column($existing, null, 'id');
        $selected = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) throw new InvalidArgumentException('Format penugasan tidak valid.');
            $id = (int)($entry['id'] ?? 0);
            if ($id && !isset($previous[$id])) throw new InvalidArgumentException('Penugasan sudah berubah. Buka ulang editor.');
            $old = $previous[$id] ?? null;
            $code = (string)($entry['code'] ?? '');
            $start = $this->date($entry['start'] ?? null);
            $end = $this->date($entry['end'] ?? null);
            if ($end < $start) throw new InvalidArgumentException('Tanggal selesai harus sama dengan atau sesudah tanggal mulai.');
            if (!isset($codes[$code]) && ($old['kd_sub_keg'] ?? null) !== $code) {
                throw new InvalidArgumentException('Pilih subkegiatan yang tersedia pada OPD dan tahun aktif.');
            }
            $peran = $old['peran'] ?? self::ROLES[$role];
            $key = json_encode([$code, $peran, $start], JSON_THROW_ON_ERROR);
            if (isset($selected[$key])) throw new InvalidArgumentException('Subkegiatan dan tanggal mulai penugasan duplikat.');
            $selected[$key] = [
                'code' => $code, 'peran' => $peran, 'start' => $start, 'end' => $end,
                'view' => empty($entry['view']) ? 0 : 1,
                'input' => $role !== 'viewer' && !empty($entry['view']) && !empty($entry['input']) ? 1 : 0,
                'approve' => (int)($old['dapat_setujui'] ?? 0),
                'delete' => $role === 'pptk' && array_key_exists('delete', $entry)
                    ? (int)(!empty($entry['view']) && !empty($entry['delete']))
                    : (int)($old['dapat_hapus'] ?? 0),
                'note' => $old['keterangan'] ?? null,
            ];
        }

        $keep = [];
        foreach ($selected as $row) {
            $matching = $this->db->query(
                'SELECT kd_wilayah,kd_opd,tahun FROM user_subkegiatan_neo
                 WHERE user_id=? AND kd_sub_keg=? AND peran=? AND berlaku_mulai=? AND is_deleted=0 FOR UPDATE',
                [$userId, $row['code'], $row['peran'], $row['start']]
            )->fetch(PDO::FETCH_NUM);
            if ($matching && [$matching[0], $matching[1], (int)$matching[2]] !== $scope) {
                throw new InvalidArgumentException('Gunakan tanggal mulai berbeda dari penugasan subkegiatan pada OPD atau tahun lain.');
            }
            $this->db->query(
                'INSERT INTO user_subkegiatan_neo
                   (user_id,kd_sub_keg,peran,berlaku_mulai,berlaku_sampai,dapat_lihat,dapat_input,dapat_setujui,dapat_hapus,keterangan,kd_wilayah,kd_opd,tahun,username_insert)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), berlaku_sampai=VALUES(berlaku_sampai),
                   dapat_lihat=VALUES(dapat_lihat), dapat_input=VALUES(dapat_input), dapat_setujui=VALUES(dapat_setujui),
                   dapat_hapus=VALUES(dapat_hapus), keterangan=VALUES(keterangan), kd_wilayah=VALUES(kd_wilayah),
                   kd_opd=VALUES(kd_opd), tahun=VALUES(tahun), is_deleted=0',
                [$userId, ...array_values($row), ...$scope, $actor]
            );
            $keep[] = (int)$this->db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
        }
        foreach (array_diff(array_keys($previous), $keep) as $removedId) {
            $this->db->update('user_subkegiatan_neo', ['is_deleted' => 1], 'WHERE id=?', [$removedId]);
        }
    }

    public function revoke(int $userId): void
    {
        $this->db->query('UPDATE user_subkegiatan_neo SET is_deleted=1 WHERE user_id=? AND is_deleted=0', [$userId]);
    }

    private function date(mixed $value): string
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Isi tanggal mulai dan selesai penugasan.');
        }
        return $value;
    }
}
