<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query(
    "ALTER TABLE wallchat
      ADD COLUMN IF NOT EXISTS expire_after_read_seconds INT UNSIGNED NULL,
      ADD COLUMN IF NOT EXISTS expires_at DATETIME(6) NULL,
      ADD INDEX IF NOT EXISTS idx_wallchat_expiry (type, expires_at)"
);
$db->query(
    "CREATE EVENT IF NOT EXISTS wallchat_purge_expired
     ON SCHEDULE EVERY 1 SECOND
     ENABLE
     DO DELETE FROM wallchat
        WHERE type='private' AND attachment_path IS NULL AND expires_at <= UTC_TIMESTAMP(6)
        ORDER BY expires_at LIMIT 1000"
);

if ($db->query('SELECT @@GLOBAL.event_scheduler')->fetchColumn() !== 'ON') {
    fwrite(STDERR, "Aktifkan event_scheduler di MariaDB agar pesan terhapus walau aplikasi ditutup.\n");
    exit(1);
}
echo "Skema dan jadwal penghapusan pesan pribadi siap.\n";
