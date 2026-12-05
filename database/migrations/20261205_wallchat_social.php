<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

$db = DB::getInstance();
$db->query(
    "CREATE TABLE IF NOT EXISTS wallchat_friend (
        user_low INT NOT NULL,
        user_high INT NOT NULL,
        requested_by INT NOT NULL,
        accepted_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_low, user_high),
        KEY idx_wallchat_friend_high (user_high, accepted_at),
        KEY idx_wallchat_friend_requests (requested_by, accepted_at, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS wallchat_group (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        owner_id INT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS wallchat_group_member (
        group_id INT UNSIGNED NOT NULL,
        user_id INT NOT NULL,
        joined_after_id INT UNSIGNED NULL,
        PRIMARY KEY (group_id, user_id),
        KEY idx_wallchat_group_member_user (user_id, joined_after_id),
        FOREIGN KEY (group_id) REFERENCES wallchat_group(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$db->query(
    "CREATE TABLE IF NOT EXISTS wallchat_group_message (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        group_id INT UNSIGNED NOT NULL,
        user_id INT NOT NULL,
        payload MEDIUMTEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_wallchat_group_message (group_id, id),
        FOREIGN KEY (group_id) REFERENCES wallchat_group(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
echo "Skema pertemanan dan grup siap.\n";
