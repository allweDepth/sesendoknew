<?php

final class RowChangeAuditService
{
    private const PER_PAGE = 30;

    public function __construct(private DB $db)
    {
    }

    public function available(): bool
    {
        return (bool)$this->db->query(
            "SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='row_change_audit' AND TABLE_TYPE='BASE TABLE'"
        )->fetchColumn();
    }

    public function page(string $table, string $username, int $page): array
    {
        if (!$this->available()) return ['available' => false, 'rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        $where = [];
        $params = [];
        if ($table !== '') {
            $where[] = 'table_name=?';
            $params[] = $table;
        }
        if ($username !== '') {
            $where[] = 'username=?';
            $params[] = $username;
        }
        $filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int)$this->db->query("SELECT COUNT(*) FROM row_change_audit$filter", $params)->fetchColumn();
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * self::PER_PAGE;
        $rows = $this->db->query(
            "SELECT * FROM row_change_audit$filter ORDER BY id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        )->fetchAll();
        $timezone = new DateTimeZone(getenv('SESENDOK_TIMEZONE') ?: 'Asia/Makassar');
        $utc = new DateTimeZone('UTC');
        foreach ($rows as &$row) {
            $row['occurred_at'] = (new DateTimeImmutable($row['occurred_at'], $utc))->setTimezone($timezone)->format('d/m/Y H:i:s T');
            $row['changes'] = json_decode($row['changes'], true) ?: [];
        }
        unset($row);
        return ['available' => true, ...compact('rows', 'total', 'page', 'pages')];
    }
}
