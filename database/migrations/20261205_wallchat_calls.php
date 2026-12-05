<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query(
    "CREATE TABLE IF NOT EXISTS wallchat_call (
        id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        caller_id INT NOT NULL,
        receiver_id INT NOT NULL,
        kind ENUM('audio', 'video') NOT NULL,
        offer MEDIUMTEXT NOT NULL,
        answer MEDIUMTEXT NULL,
        caller_until DATETIME NOT NULL,
        receiver_until DATETIME NOT NULL,
        KEY idx_wallchat_call_caller (caller_id, caller_until),
        KEY idx_wallchat_call_receiver (receiver_id, receiver_until),
        KEY idx_wallchat_call_caller_until (caller_until),
        KEY idx_wallchat_call_receiver_until (receiver_until)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$db->query(
    "CREATE EVENT IF NOT EXISTS wallchat_purge_calls
     ON SCHEDULE EVERY 15 SECOND ENABLE
     DO DELETE FROM wallchat_call
        WHERE caller_until <= UTC_TIMESTAMP() OR receiver_until <= UTC_TIMESTAMP() LIMIT 1000"
);
echo "Skema panggilan pribadi siap.\n";
