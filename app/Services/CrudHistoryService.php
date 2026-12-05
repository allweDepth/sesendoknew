<?php

require_once __DIR__ . '/DynamicTable/DynamicSanitizer.php';

final class CrudHistoryService
{
    private const PER_PAGE = 30;
    private const RESTORABLE_FIELDS = [
        'halaman_berita' => ['kd_wilayah', 'kd_opd', 'judul', 'slug', 'jenis_halaman', 'aktif',
            'html_aktif', 'konten', 'gambar', 'keterangan', 'is_deleted'],
        'satuan_neo' => ['value', 'uraian', 'sebutan_lain', 'disable', 'aksi',
            'keterangan', 'peraturan_id', 'is_deleted'],
    ];

    public function __construct(private DB $db)
    {
    }

    public static function isMessageTable(string $table): bool
    {
        return (bool)preg_match('/^(wallchat|pesan|(?:private_)?messages?)(?:_|$)/i', $table);
    }

    public static function hasReplayPolicy(string $table): bool
    {
        return isset(self::RESTORABLE_FIELDS[$table]);
    }

    public function page(string $table, string $username, int $page): array
    {
        $where = "l.table_name NOT REGEXP '^(wallchat|pesan|(private_)?messages?)(_|$)'";
        $params = [];
        if ($table !== '') {
            $where .= ' AND l.table_name=?';
            $params[] = $table;
        }
        if ($username !== '') {
            $where .= ' AND l.username=?';
            $params[] = $username;
        }

        $total = (int)$this->db->query("SELECT COUNT(*) FROM log_activity l WHERE $where", $params)->fetchColumn();
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * self::PER_PAGE;
        $rows = $this->db->query(
            "SELECT l.id, l.table_name, l.record_id, l.action, l.username, l.created_at,
                l.old_data IS NOT NULL AS has_before, l.new_data IS NOT NULL AS has_after,
                r.direction, r.username AS replay_by, r.created_at AS replay_at,
                NOT EXISTS (SELECT 1 FROM log_activity n
                    WHERE n.table_name=l.table_name AND n.record_id=l.record_id AND n.id>l.id) AS is_latest
             FROM log_activity l
             LEFT JOIN crud_reversal r ON r.id=(SELECT MAX(rr.id) FROM crud_reversal rr WHERE rr.log_id=l.id)
             WHERE $where ORDER BY l.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset", $params
        )->fetchAll();

        foreach ($rows as &$row) {
            $row['available'] = null;
            if ($row['is_latest'] && self::hasReplayPolicy($row['table_name'])) {
                $entry = $this->entry((int)$row['id']);
                [$before, $after] = $this->states($entry) ?? [null, null];
                $expected = $row['direction'] === 'undo' ? $before : $after;
                if ($expected !== null && $this->matches($this->current($entry), $expected)) {
                    $row['available'] = $row['direction'] === 'undo' ? 'redo' : 'undo';
                }
            }
        }
        unset($row);
        return compact('rows', 'total', 'page', 'pages');
    }

    public function replay(int $id, string $direction, string $actor): void
    {
        if (!in_array($direction, ['undo', 'redo'], true)) throw new InvalidArgumentException('Aksi riwayat tidak valid.');
        $entry = $this->entry($id);
        $states = $this->states($entry);
        if ($states === null) throw new DomainException('Transaksi ini tidak memiliki snapshot yang aman dipulihkan.');
        [$before, $after] = $states;
        $table = $entry['table_name'];

        $this->db->begin();
        try {
            $current = $this->current($entry, true);
            $latest = $this->db->query(
                'SELECT id FROM log_activity WHERE table_name=? AND record_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',
                [$table, $entry['record_id']]
            )->fetchColumn();
            $previous = $this->db->query(
                'SELECT direction FROM crud_reversal WHERE log_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$id]
            )->fetchColumn();
            $expectedDirection = $previous === 'undo' ? 'redo' : 'undo';
            [$expected, $target] = $direction === 'undo' ? [$after, $before] : [$before, $after];
            if ((int)$latest !== $id || $direction !== $expectedDirection || !$this->matches($current, $expected)) {
                throw new DomainException('Data sudah berubah atau aksi telah dijalankan. Muat ulang riwayat.');
            }

            $changes = array_filter($target, fn($value, $field) => !$this->same($value, $current[$field]), ARRAY_FILTER_USE_BOTH);
            $this->checkDuplicates($table, $entry['record_id'], $target);
            $this->db->update($table, [
                ...$changes, 'tgl_update' => date('Y-m-d H:i:s'), 'username_update' => $actor,
            ], 'WHERE id=?', [$entry['record_id']]);
            $this->db->insert('crud_reversal', [
                'log_id' => $id, 'direction' => $direction, 'username' => mb_substr($actor, 0, 100),
            ]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function entry(int $id): array
    {
        return $this->db->query(
            'SELECT table_name, record_id, action, old_data, new_data FROM log_activity WHERE id=?', [$id]
        )->fetch() ?: [];
    }

    private function states(array $entry): ?array
    {
        $table = $entry['table_name'] ?? '';
        $action = $entry['action'] ?? '';
        if (!self::hasReplayPolicy($table) || !in_array($action, ['insert', 'update', 'delete'], true)) return null;
        if ($table === 'satuan_neo' && $action !== 'update') return null;

        $old = json_decode($entry['old_data'] ?? 'null', true);
        $new = json_decode($entry['new_data'] ?? 'null', true);
        if ($action === 'insert') {
            if (!is_array($new)) return null;
            $before = array_replace($new, ['is_deleted' => 1]);
            $after = $new;
        } else {
            if (!is_array($old) || ($action === 'update' && !is_array($new))) return null;
            $before = $old;
            $after = $action === 'delete'
                ? array_replace($old, ['is_deleted' => 1])
                : array_replace($old, $new);
        }
        $keys = array_fill_keys(self::RESTORABLE_FIELDS[$table], true);
        $before = array_intersect_key($before, $keys);
        $after = array_intersect_key($after, $keys);
        if (count($before) !== count($keys) || count($after) !== count($keys) || $this->matches($before, $after)) return null;

        $fixed = $table === 'satuan_neo'
            ? ['value', 'peraturan_id', 'disable', 'is_deleted']
            : ['kd_wilayah', 'kd_opd', 'jenis_halaman', 'gambar'];
        foreach ($fixed as $field) {
            if (!$this->same($before[$field], $after[$field])) return null;
        }
        if ($table === 'halaman_berita') {
            if ($before['jenis_halaman'] !== 'berita' || !empty($before['gambar'])) return null;
            $sanitizer = new \App\Services\DynamicTable\DynamicSanitizer(null);
            foreach ([$before, $after] as $snapshot) {
                if (!is_string($snapshot['konten']) || $snapshot['konten'] !== $sanitizer->sanitizeValue($snapshot['konten'], ['html' => true])) return null;
            }
        }
        return [$before, $after];
    }

    private function current(array $entry, bool $lock = false): array
    {
        // The caller validates the table against RESTORABLE_FIELDS first.
        $table = $entry['table_name'];
        return $this->db->query(
            "SELECT * FROM `$table` WHERE id=?" . ($lock ? ' FOR UPDATE' : ''), [$entry['record_id']]
        )->fetch() ?: [];
    }

    private function matches(array $current, array $expected): bool
    {
        foreach ($expected as $field => $value) {
            if (!array_key_exists($field, $current) || !$this->same($current[$field], $value)) return false;
        }
        return true;
    }

    private function same($a, $b): bool
    {
        if ($a === null || $b === null) return $a === $b;
        return is_scalar($a) && is_scalar($b) && (string)$a === (string)$b;
    }

    private function checkDuplicates(string $table, int|string $id, array $target): void
    {
        if ((int)$target['is_deleted'] !== 0) return;
        if ($table === 'satuan_neo') {
            $sql = 'SELECT id FROM satuan_neo WHERE id<>? AND uraian <=> ? AND peraturan_id=? AND is_deleted=0 LIMIT 1 FOR UPDATE';
            $params = [$id, $target['uraian'], $target['peraturan_id']];
        } else {
            if (!$target['slug']) return;
            $sql = 'SELECT id FROM halaman_berita WHERE id<>? AND kd_wilayah <=> ? AND slug=? AND is_deleted=0 LIMIT 1 FOR UPDATE';
            $params = [$id, $target['kd_wilayah'], $target['slug']];
        }
        if ($this->db->query($sql, $params)->fetchColumn()) {
            throw new DomainException('Aksi dibatalkan karena menghasilkan data duplikat.');
        }
    }
}
