<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__ . '/../../app/Core/DB.php';
require_once __DIR__ . '/../../app/Services/MessageCryptoService.php';

$db = DB::getInstance();
$crypto = new MessageCryptoService();
$db->query('CREATE TABLE IF NOT EXISTS wallchat_private LIKE wallchat');
$db->query("ALTER TABLE wallchat_private ADD CONSTRAINT IF NOT EXISTS chk_wallchat_private_type CHECK (type='private')");

$db->begin();
try {
    $cursor = 0;
    $moved = 0;
    do {
        $rows = $db->query(
            "SELECT * FROM wallchat WHERE type='private' AND id>? ORDER BY id LIMIT 1 FOR UPDATE", [$cursor]
        )->fetchAll();
        foreach ($rows as $row) {
            $cursor = (int)$row['id'];
            if ($row['content'] !== '') {
                if ($row['e2e_payload'] === null && $row['content_ciphertext'] === null) {
                    $sealed = $crypto->encrypt($row['content']);
                    $row['content_ciphertext'] = $sealed['ciphertext'];
                    $row['content_nonce'] = $sealed['nonce'];
                    $row['encryption_version'] = 'server-v1';
                }
                $row['content'] = '';
            }
            if ($row['attachment_path'] === null && $row['expire_after_read_seconds'] === null && !empty($row['is_ephemeral'])) {
                $row['expire_after_read_seconds'] = 0;
                if ($row['read_at'] !== null && $row['expires_at'] === null) $row['expires_at'] = gmdate('Y-m-d H:i:s');
            }
            $db->insert('wallchat_private', $row);
            $db->query("DELETE FROM wallchat WHERE type='private' AND id=?", [$cursor]);
            $moved++;
        }
    } while ($rows);
    $db->commit();
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}

$db->query(
    'CREATE EVENT IF NOT EXISTS wallchat_private_purge_expired ON SCHEDULE EVERY 1 SECOND ENABLE
     DO DELETE FROM wallchat_private WHERE attachment_path IS NULL AND expires_at <= UTC_TIMESTAMP(6)
        ORDER BY expires_at LIMIT 1000'
);
$db->query('DROP EVENT IF EXISTS wallchat_purge_expired');
$db->query("ALTER TABLE wallchat ADD CONSTRAINT IF NOT EXISTS chk_wallchat_no_private CHECK (type<>'private')");
if ($db->query('SELECT @@GLOBAL.event_scheduler')->fetchColumn() !== 'ON') {
    fwrite(STDERR, "Aktifkan event_scheduler agar pesan kedaluwarsa terhapus saat aplikasi ditutup.\n");
    exit(1);
}
printf("Pesan pribadi dipindahkan ke wallchat_private: %d.\n", $moved);
