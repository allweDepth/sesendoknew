<?php

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';
require_once __DIR__ . '/../../app/Services/CrudHistoryService.php';

$db = DB::getInstance();
$db->query(
    "CREATE TABLE IF NOT EXISTS row_change_audit (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        table_name VARCHAR(100) NOT NULL,
        row_key LONGTEXT NOT NULL,
        operation ENUM('insert','update','delete','restore') NOT NULL,
        actor_id BIGINT UNSIGNED NULL,
        username VARCHAR(255) NOT NULL,
        actor_role VARCHAR(32) NULL,
        kd_wilayah VARCHAR(60) NULL,
        kd_opd VARCHAR(60) NULL,
        tahun SMALLINT UNSIGNED NULL,
        changes LONGTEXT NOT NULL,
        occurred_at DATETIME(6) NOT NULL,
        INDEX idx_audit_table (table_name,id),
        INDEX idx_audit_user (username,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$columns = $db->query(
    "SELECT c.TABLE_NAME, c.COLUMN_NAME, c.DATA_TYPE, c.COLUMN_KEY
     FROM information_schema.COLUMNS c
     JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
     WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
       AND COALESCE(c.GENERATION_EXPRESSION,'')=''
     ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION"
)->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

$primaryKeys = $db->query(
    "SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='PRIMARY' ORDER BY TABLE_NAME,SEQ_IN_INDEX"
)->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);

$identifier = static fn(string $value): string => '`' . str_replace('`', '``', $value) . '`';
$literal = static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'";
$isMetadata = static fn(string $field): bool => in_array($field,
    ['tgl_insert','tgl_update','username_insert','username_update','created_at','updated_at','created_by','updated_by'], true);
$hideValue = static function (string $table, string $field, string $type): bool {
    if ($table === 'user_sesendok_biila') {
        return !in_array($field, ['type_user', 'disable', 'disable_login', 'tahun'], true);
    }
    return preg_match('/asn|pegawai|riwayat_(jabatan|pangkat)|pejabat|rekanan|naskah|keuangan_transaksi/', $table)
        || preg_match('/pass|token|secret|cipher|hash|private|kunci_publik|signatur|tanda_tangan|kontak|telepon|alamat|email|nik|nip|npwp|rekening|file|path|link|foto|gambar|dokumen|storage|lampiran|nomor_bukti|nomor_sp/i', $field)
        || !in_array($type, ['tinyint','smallint','mediumint','int','bigint','decimal','float','double',
            'date','datetime','timestamp','time','year','char','varchar','enum','set'], true);
};

$excluded = [
    'auth_rate_limits', 'cache_schema_naskah', 'crud_reversal', 'log_activity', 'row_change_audit',
    'trx_nomor_counter', 'import_logs', 'anggaran_approval_log_neo', 'anggaran_copy_log',
    'anggaran_workflow_log', 'trx_naskah_status_history',
];
$count = 0;
foreach ($columns as $table => $fields) {
    if (in_array($table, $excluded, true) || CrudHistoryService::isMessageTable($table)) continue;
    $names = array_column($fields, 'COLUMN_NAME');
    $keys = $primaryKeys[$table] ?? array_values(array_intersect(['id','kode','value','kd_wilayah','kd_opd','tahun'], $names));
    $quotedTable = $identifier($table);
    $tableLiteral = $literal($table);

    foreach (['insert','update','delete'] as $event) {
        $row = $event === 'delete' ? 'OLD' : 'NEW';
        $tableFields = static fn(string $field): string => in_array($field, $names, true)
            ? "$row." . $identifier($field) : 'NULL';
        $region = $tableFields('kd_wilayah');
        $opd = $tableFields('kd_opd');
        $year = $tableFields('tahun');
        $rowKey = static function (string $alias) use ($keys, $hideValue, $table, $fields, $literal, $identifier): string {
            $pairs = [];
            $types = array_column($fields, 'DATA_TYPE', 'COLUMN_NAME');
            foreach ($keys as $key) {
                $value = "$alias." . $identifier($key);
                if ($hideValue($table, $key, $types[$key]) && !in_array($key, ['id','tahun','kd_wilayah','kd_opd'], true)) {
                    $value = "SHA2(CAST($value AS BINARY),256)";
                }
                $pairs[] = $literal($key) . ", $value";
            }
            return 'JSON_OBJECT(' . implode(', ', $pairs) . ')';
        };
        $key = $rowKey($row);
        $oldKey = $event === 'update' ? $rowKey('OLD') : $key;
        $operation = $literal($event);
        if ($event === 'update' && in_array('is_deleted', $names, true)) {
            $operation = "CASE
                WHEN NOT (OLD.is_deleted <=> NEW.is_deleted) AND NEW.is_deleted=1 THEN 'delete'
                WHEN OLD.is_deleted=1 AND COALESCE(NEW.is_deleted,0)=0 THEN 'restore'
                ELSE 'update' END";
        }

        $diff = [];
        foreach ($fields as ['COLUMN_NAME' => $field, 'DATA_TYPE' => $type]) {
            if ($isMetadata($field) || ($table === 'user_sesendok_biila' && in_array($field, ['tgl_login','remember_token'], true))) continue;
            $column = $identifier($field);
            $old = $event !== 'insert' ? "OLD.$column" : 'NULL';
            $new = $event !== 'delete' ? "NEW.$column" : 'NULL';
            $entry = "'column', " . $literal($field);
            if (!$hideValue($table, $field, $type)) {
                $format = static fn(string $value): string => "LEFT(CAST($value AS CHAR CHARACTER SET utf8mb4), 300)";
                $entry .= ", 'before', " . $format($old) . ", 'after', " . $format($new);
            }
            $diff[] = "IF NOT (CAST($old AS BINARY) <=> CAST($new AS BINARY)) THEN
                SET field_changes=JSON_ARRAY_APPEND(field_changes,'$',JSON_OBJECT($entry));
            END IF;";
        }
        $trigger = $identifier('audit_' . $event . '_' . substr(hash('sha256', $table), 0, 24));
        $statements = implode("\n", $diff);
        $when = $event === 'update' ? 'JSON_LENGTH(field_changes)>0' : 'TRUE';
        $db->query(
            "CREATE OR REPLACE TRIGGER $trigger AFTER $event ON $quotedTable FOR EACH ROW
             BEGIN
               DECLARE field_changes LONGTEXT DEFAULT '[]';
               $statements
               IF $when THEN
                 INSERT INTO row_change_audit
                   (table_name,row_key,operation,actor_id,username,actor_role,kd_wilayah,kd_opd,tahun,changes,occurred_at)
                 VALUES ($tableLiteral,
                    IF(CAST($oldKey AS BINARY) <=> CAST($key AS BINARY), $key,
                        JSON_OBJECT('before', $oldKey, 'after', $key)),
                    $operation, @sesendok_actor_id,
                    COALESCE(NULLIF(@sesendok_actor_username,''), USER()), @sesendok_actor_role,
                    $region, $opd, $year, field_changes, UTC_TIMESTAMP(6));
               END IF;
             END"
        );
    }
    $count++;
}
echo "Riwayat perubahan aktif pada $count tabel bisnis.\n";
