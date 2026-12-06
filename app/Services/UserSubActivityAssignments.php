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
                'delete' => (int)($old['dapat_hapus'] ?? 0),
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
