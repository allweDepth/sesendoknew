<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

DB::getInstance()->query(
    "CREATE TABLE IF NOT EXISTS crud_reversal (
        id BIGINT NOT NULL AUTO_INCREMENT,
        log_id BIGINT NOT NULL,
        direction ENUM('undo','redo') NOT NULL,
        username VARCHAR(100) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_crud_reversal_log (log_id, id),
        FOREIGN KEY (log_id) REFERENCES log_activity(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
echo "Riwayat Undo/Redo CRUD siap.\n";
