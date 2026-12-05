<?php

class WallchatModel
{
    public const PRIVATE_EXPIRY_OPTIONS = [
        'none' => 'Tidak pernah',
        '0' => 'Langsung setelah dibaca',
        '10' => '10 detik setelah dibaca',
        '20' => '20 detik setelah dibaca',
        '30' => '30 detik setelah dibaca',
        '60' => '1 menit setelah dibaca',
        '3600' => '1 jam setelah dibaca',
        '86400' => '24 jam setelah dibaca',
    ];

    private const PRIVATE_VISIBLE = "w.type='private' AND w.is_deleted=0
        AND (w.expires_at IS NULL OR w.expires_at > UTC_TIMESTAMP(6))
        AND ((w.user_id=? AND w.sender_device_epoch=? AND w.deleted_by_sender=0)
             OR (w.receiver_id=? AND w.receiver_device_epoch=? AND w.deleted_by_receiver=0))
        AND EXISTS (SELECT 1 FROM user_sesendok_biila device WHERE device.id=?
            AND ? IN (device.message_device_epoch,device.message_trusted_epoch) AND device.private_messages_enabled=1
            AND device.disable=0 AND device.disable_login=0)";

    private $db;
    private MessageCryptoService $crypto;

    public function __construct()
    {
        $this->db = DB::getInstance();
        require_once __DIR__ . '/../Services/MessageCryptoService.php';
        $this->crypto = new MessageCryptoService();
    }

    /* ==========================================
       GET FEEDS (POST UTAMA)
    ========================================== */
    public function getFeeds(int $limit = 30): array
    {
        $limit = max(1, min($limit, 50));
        $feeds = $this->db->query(
            "SELECT w.id, w.user_id, w.type, w.content, w.content_ciphertext, w.content_nonce,
                    w.created_at, w.updated_at, w.theme, w.attachment_name, w.attachment_path,
                    w.attachment_mime, w.attachment_size,
                    COALESCE(NULLIF(TRIM(u.nama), ''), 'Pengguna') AS nama, u.kd_wilayah AS author_region, u.kd_opd AS author_opd
             FROM wallchat w
             JOIN user_sesendok_biila u ON u.id = w.user_id
             WHERE w.parent_id IS NULL
               AND w.type = 'status'
               AND w.is_deleted = 0
             ORDER BY w.created_at DESC, w.id DESC
             LIMIT {$limit}"
        )->fetchAll();

        if (!$feeds) {
            return [];
        }

        $postIds = array_map(static fn(array $feed): int => (int)$feed['id'], $feeds);
        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $comments = $this->db->query(
            "SELECT w.id, w.parent_id, w.user_id, w.type, w.content, w.content_ciphertext, w.content_nonce,
                    u.kd_wilayah AS author_region, u.kd_opd AS author_opd,
                    COALESCE(NULLIF(TRIM(u.nama), ''), 'Pengguna') AS nama
             FROM wallchat w
             JOIN user_sesendok_biila u ON u.id = w.user_id
             WHERE w.parent_id IN ({$placeholders})
               AND w.type = 'comment'
               AND w.is_deleted = 0
             ORDER BY w.created_at ASC",
            $postIds
        )->fetchAll();

        $commentsByPost = [];
        foreach ($comments as $comment) {
            $comment['content'] = $this->crypto->decrypt(
                $comment['content_ciphertext'] ?? null,
                $comment['content_nonce'] ?? null,
                $comment['content'] ?? ''
            );
            $commentsByPost[(int)$comment['parent_id']][] = $comment;
        }

        foreach ($feeds as &$feed) {
            $feed['content'] = $this->crypto->decrypt(
                $feed['content_ciphertext'] ?? null,
                $feed['content_nonce'] ?? null,
                $feed['content'] ?? ''
            );
            $feed['comments'] = $commentsByPost[(int)$feed['id']] ?? [];
            $feed['attachment_available'] = self::attachmentFile($feed['attachment_path'] ?? null) !== null;
        }
        unset($feed);

        return $feeds;
    }

    public static function attachmentFile(?string $relative): ?string
    {
        if (!$relative) return null;
        $root = dirname(__DIR__, 2);
        $allowed = realpath($root . '/storage/uploads/messages');
        $file = realpath($root . '/' . $relative);
        if (!$allowed || !$file || !str_starts_with($file, $allowed . DIRECTORY_SEPARATOR)) return null;
        return is_file($file) && is_readable($file) ? $file : null;
    }

    /* ==========================================
       GET COMMENTS BY POST
    ========================================== */
    public function getComments($parent_id)
    {
        $rows=$this->db
            ->table('wallchat w')
            ->selectQB("w.id, w.parent_id, w.content, w.content_ciphertext, w.content_nonce,
                COALESCE(NULLIF(TRIM(u.nama), ''), 'Pengguna') AS nama")
            ->join('user_sesendok_biila u', 'u.id = w.user_id')
            ->where('w.parent_id = ?', [$parent_id])
            ->where("w.type = 'comment'")
            ->where('w.is_deleted = 0')
            ->orderBy('w.created_at ASC')
            ->qbGet();
        foreach($rows as &$row)$row['content']=$this->crypto->decrypt($row['content_ciphertext']??null,$row['content_nonce']??null,$row['content']??'');
        return $rows;
    }

    /* ==========================================
       INSERT POST / COMMENT
    ========================================== */
public function store($data)
{
    $isE2e = !empty($data['e2e_payload']);
    $encrypted = $isE2e ? ['ciphertext'=>null,'nonce'=>null] : $this->crypto->encrypt((string)$data['content']);
    $theme = (string)($data['theme'] ?? 'default');
    if (!in_array($theme, ['default', 'ocean', 'sunset', 'forest', 'midnight'], true)) {
        $theme = 'default';
    }
    $expiry = $data['expire_after_read_seconds'] ?? null;
    if ($expiry !== null && (($data['type'] ?? '') !== 'private'
        || !is_int($expiry) || !isset(self::PRIVATE_EXPIRY_OPTIONS[$expiry])
        || isset($data['attachment_path']))) {
        throw new InvalidArgumentException('Pengaturan pesan sementara tidak valid');
    }
    $attachment = $data['private_attachment_bytes'] ?? null;
    if ($attachment !== null && (($data['type'] ?? '') !== 'private' || !is_string($attachment)
        || isset($data['attachment_path']) || strlen($attachment) !== (int)($data['attachment_size'] ?? 0))) {
        throw new InvalidArgumentException('Lampiran pesan pribadi tidak valid');
    }
    $sealed = $attachment === null ? null : $this->crypto->encrypt($attachment);
    $table = ($data['type'] ?? '') === 'private' ? 'wallchat_private' : 'wallchat';
    return $this->db->insert($table, [
        ...($expiry === null ? [] : ['expire_after_read_seconds' => $expiry]),
        ...($sealed === null ? [] : [
            'attachment_ciphertext' => $sealed['ciphertext'],
            'attachment_nonce' => $sealed['nonce'],
        ]),
        ...array_intersect_key($data, ['sender_device_epoch' => true, 'receiver_device_epoch' => true]),
        'user_id'    => $data['user_id'],
        'parent_id'  => $data['parent_id'] ?? null,
        'receiver_id'=> $data['receiver_id'] ?? null,
        'type'       => $data['type'] ?? 'status',
        // New records never keep readable message text in the database.
        'content'    => '',
        'content_ciphertext' => $encrypted['ciphertext'],
        'content_nonce' => $encrypted['nonce'],
        'e2e_payload' => $data['e2e_payload'] ?? null,
        'encryption_version' => $isE2e ? 'webcrypto-v1' : 'server-v1',
        'is_ephemeral' => !empty($data['is_ephemeral']) ? 1 : 0,
        'attachment_name' => $data['attachment_name'] ?? null,
        'attachment_path' => $data['attachment_path'] ?? null,
        'attachment_mime' => $data['attachment_mime'] ?? null,
        'attachment_size' => (int)($data['attachment_size'] ?? 0),
        'theme' => $theme,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => null,
        'is_deleted' => 0,
        'username_insert' => $data['username']
    ]);
}

    /* ==========================================
       UPDATE POST / COMMENT
    ========================================== */
    public function update($id, $content)
    {
        $encrypted = $this->crypto->encrypt((string)$content);
        $row=$this->db->query('SELECT attachment_path FROM wallchat WHERE id=? AND user_id=? AND is_deleted=0',[$id,$userId])->fetch();
        $result=$this->db->update(
            'wallchat',
            [
                'content'    => '',
                'content_ciphertext' => $encrypted['ciphertext'],
                'content_nonce' => $encrypted['nonce'],
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'WHERE id = ?',
            [$id]
        );
        if($result&&$row)$this->deletePhysicalAttachment($row['attachment_path']??null);
        return $result;
    }

    public function updateOwned(int $id, int $userId, string $content, ?string $theme = null, ?array $attachment = null): bool
    {
        $this->db->begin();
        try {
            $row = $this->db->query(
                "SELECT type,attachment_path FROM wallchat WHERE id=? AND user_id=? AND is_deleted=0
                 AND type IN ('status','comment') FOR UPDATE", [$id, $userId]
            )->fetch();
            $newPath = $attachment === null ? ($row['attachment_path'] ?? null) : ($attachment['attachment_path'] ?? null);
            if (!$row || ($row['type'] === 'comment' && ($attachment !== null || mb_strlen($content) > 1000))
                || ($content === '' && ($row['type'] !== 'status' || !$newPath))) {
                $this->db->rollback();
                return false;
            }

            $encrypted = $this->crypto->encrypt($content);
            $data = ['content' => '', 'content_ciphertext' => $encrypted['ciphertext'],
                'content_nonce' => $encrypted['nonce'], 'updated_at' => date('Y-m-d H:i:s')];
            if ($row['type'] === 'status' && in_array($theme, ['default', 'ocean', 'sunset', 'forest', 'midnight'], true)) {
                $data['theme'] = $theme;
            }
            if ($attachment !== null) {
                $data += [
                    'attachment_path' => $newPath,
                    'attachment_name' => $attachment['attachment_name'] ?? null,
                    'attachment_mime' => $attachment['attachment_mime'] ?? null,
                    'attachment_size' => $attachment['attachment_size'] ?? 0,
                ];
            }
            $this->db->update('wallchat', $data, 'WHERE id=?', [$id]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
        $oldPath = $row['attachment_path'];
        if ($oldPath && $oldPath !== $newPath) {
            try {
                $referenced = $this->db->query(
                    'SELECT EXISTS(SELECT 1 FROM wallchat WHERE attachment_path=?)
                          OR EXISTS(SELECT 1 FROM wallchat_private WHERE attachment_path=?)', [$oldPath, $oldPath]
                )->fetchColumn();
                if (!$referenced) $this->deletePhysicalAttachment($oldPath);
            } catch (Throwable $error) {
                // The replacement is already committed. Keep it even if old file cleanup fails.
                error_log('Lampiran Wall lama gagal dibersihkan untuk posting ' . $id);
            }
        }
        return true;
    }

    /* ==========================================
       SOFT DELETE
    ========================================== */
    public function delete($id, int $userId)
    {
        return $this->db->update(
            'wallchat',
            ['is_deleted' => 1],
            "WHERE id = ? AND user_id = ? AND type IN ('status','comment')",
            [$id, $userId]
        );
    }

    public static function canDeleteWall(array $actor, array $post): bool
    {
        if (!in_array($post['type'], ['status', 'comment'], true) || empty($actor['id'])) return false;
        $role = $actor['type_user'] ?? '';
        if ((int)$actor['id'] === (int)$post['user_id'] || $role === 'super_admin') return true;
        $region = (string)($actor['kd_wilayah'] ?? '');
        if ($region === '' || $region === '0' || $region !== (string)($post['author_region'] ?? '')) return false;
        if ($role === 'admin_wilayah') return true;
        $opd = (string)($actor['kd_opd'] ?? '');
        return in_array($role, ['kepala_opd', 'admin_opd'], true)
            && $opd !== '' && $opd !== '0' && $opd === (string)($post['author_opd'] ?? '');
    }

    public function deleteFromWall(int $id, int $actorId): bool
    {
        $this->db->begin();
        try {
            $actor = $this->db->query(
                'SELECT id, username, type_user, kd_wilayah, kd_opd FROM user_sesendok_biila WHERE id=? AND disable=0 AND disable_login=0 FOR UPDATE',
                [$actorId]
            )->fetch();
            $post = $this->db->query(
                "SELECT w.user_id, w.type, u.kd_wilayah AS author_region, u.kd_opd AS author_opd FROM wallchat w
                 JOIN user_sesendok_biila u ON u.id=w.user_id
                 WHERE w.id=? AND w.is_deleted=0 AND w.type IN ('status','comment') FOR UPDATE", [$id]
            )->fetch();
            if (!$actor || !$post || !self::canDeleteWall($actor, $post)) {
                $this->db->rollback();
                return false;
            }
            $this->db->query(
                'UPDATE wallchat SET is_deleted=1, username_update=? WHERE id=?', [$actor['username'], $id]
            );
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function purgeExpired(): void
    {
        $this->db->query("DELETE FROM wallchat_private WHERE type='private' AND attachment_path IS NULL
            AND expires_at <= UTC_TIMESTAMP(6) ORDER BY expires_at LIMIT 1000");
    }

    public function privateConversations(int $userId, int $epoch = 0): array
    {
        return $this->db->query(
            "SELECT p.id, p.nama, p.username, c.latest_at, c.unread
             FROM (
                 SELECT IF(w.user_id=?, w.receiver_id, w.user_id) peer_id,
                     MAX(w.created_at) latest_at, MAX(w.id) latest_id,
                     SUM(w.receiver_id=? AND w.read_at IS NULL) unread
                 FROM wallchat_private w WHERE " . self::PRIVATE_VISIBLE . "
                 GROUP BY peer_id
             ) c JOIN user_sesendok_biila p ON p.id=c.peer_id
             ORDER BY c.latest_at DESC, c.latest_id DESC",
            [$userId, $userId, $userId, $epoch, $userId, $epoch, $userId, $epoch]
        )->fetchAll();
    }

    public function getPrivateMessages(int $userId, ?int $peerId = null, int $epoch = 0): array
    {
        $params = [$userId, $epoch, $userId, $epoch, $userId, $epoch];
        if ($peerId !== null) {
            array_push($params, $userId, $peerId, $peerId, $userId);
        }
        $pair = $peerId === null ? '' : ' AND ((w.user_id=? AND w.receiver_id=?) OR (w.user_id=? AND w.receiver_id=?))';
        $rows = $this->db->query(
            'SELECT w.id, w.user_id, w.created_at, w.read_at, w.expire_after_read_seconds,
                    w.e2e_payload, w.content, w.content_ciphertext, w.content_nonce, w.attachment_name,
                    w.attachment_path, w.attachment_ciphertext IS NOT NULL AS encrypted_attachment,
                    TIMESTAMPDIFF(MICROSECOND, UTC_TIMESTAMP(6), w.expires_at) DIV 1000 remaining_ms
             FROM wallchat_private w WHERE ' . self::PRIVATE_VISIBLE . $pair . '
             ORDER BY w.created_at DESC, w.id DESC LIMIT 50',
            $params
        )->fetchAll();

        return array_map(fn(array $row): array => $this->privateMessageData($row, $userId), $rows);
    }

    private function privateMessageData(array $row, int $userId, bool $opened = false): array
    {
        $expiry = $row['expire_after_read_seconds'];
        $outgoing = (int)$row['user_id'] === $userId;
        $locked = !$opened && !$outgoing && $expiry !== null && (int)$expiry === 0;
        $payload = $row['e2e_payload'] ? json_decode($row['e2e_payload'], true) : null;
        $wrapped = $payload['keys'][$userId] ?? null;
        if (isset($payload['keys'])) $payload['keys'] = [$userId => $wrapped];
        return [
            'id' => (int)$row['id'],
            'outgoing' => $outgoing,
            'created_at' => $row['created_at'],
            'read' => $row['read_at'] !== null,
            'expiry' => $expiry === null ? null : (int)$expiry,
            'remaining_ms' => isset($row['remaining_ms']) ? (int)$row['remaining_ms'] : null,
            'locked' => $locked,
            'wrapped_key' => $locked ? $wrapped : null,
            'payload' => $locked ? null : $payload,
            'content' => $locked || $row['e2e_payload'] ? null : $this->crypto->decrypt(
                $row['content_ciphertext'], $row['content_nonce'], $row['content']
            ),
            'attachment' => !$locked && ($row['attachment_path'] || !empty($row['encrypted_attachment']))
                ? $row['attachment_name'] : null,
        ];
    }

    public function readPrivate(int $id, int $userId, bool $openOnce = false, int $epoch = 0): ?array
    {
        $this->db->begin();
        try {
            $fields = $openOnce ? 'w.*' : 'w.expire_after_read_seconds';
            $row = $this->db->query(
                "SELECT $fields FROM wallchat_private w WHERE w.id=? AND w.receiver_id=? AND w.deleted_by_receiver=0
                 AND " . self::PRIVATE_VISIBLE . ' FOR UPDATE',
                [$id, $userId, $userId, $epoch, $userId, $epoch, $userId, $epoch]
            )->fetch();

            if (!$row || $openOnce !== ($row['expire_after_read_seconds'] !== null
                && (int)$row['expire_after_read_seconds'] === 0)) {
                $this->db->rollback();
                return null;
            }

            if ($openOnce) {
                $data = $this->privateMessageData($row, $userId, true);
                if ($row['attachment_path'] !== null || (!$data['payload']
                    && ($data['content'] === null || $data['content'] === '[Pesan tidak dapat dibuka]'))) {
                    $this->db->rollback();
                    return null;
                }
                if ($row['attachment_ciphertext'] !== null) {
                    $bytes = $this->decryptAttachment($row);
                    if ($bytes === null) {
                        throw new RuntimeException('Lampiran terenkripsi tidak dapat dibuka');
                    }
                    $data['download'] = [
                        'name' => $row['attachment_name'], 'mime' => $row['attachment_mime'],
                        'bytes' => base64_encode($bytes),
                    ];
                }
                $this->db->query("DELETE FROM wallchat_private WHERE id=? AND attachment_path IS NULL", [$id]);
                $this->db->commit();
                return ['opened' => $data];
            }

            $this->db->query(
                "UPDATE wallchat_private SET expires_at=TIMESTAMPADD(SECOND, expire_after_read_seconds, UTC_TIMESTAMP(6)),
                 read_at=NOW(), deleted_by_receiver=IF(expire_after_read_seconds IS NULL AND is_ephemeral=1, 1, 0)
                 WHERE id=? AND read_at IS NULL",
                [$id]
            );
            $state = $this->db->query(
                'SELECT deleted_by_receiver, TIMESTAMPDIFF(MICROSECOND, UTC_TIMESTAMP(6), expires_at) DIV 1000 remaining_ms
                 FROM wallchat_private WHERE id=?', [$id]
            )->fetch();
            $this->db->commit();
            return [
                'hidden' => (bool)$state['deleted_by_receiver'],
                'remaining_ms' => $state['remaining_ms'] === null ? null : (int)$state['remaining_ms'],
            ];
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function markRead(int $id, int $userId): bool
    {
        return $this->readPrivate($id, $userId) !== null;
    }

    public function deletePrivate(int $id, int $userId, int $epoch = 0): bool
    {
        $this->db->begin();
        try {
            $row = $this->db->query(
                'SELECT w.user_id, w.deleted_by_sender, w.deleted_by_receiver, w.attachment_path, w.expire_after_read_seconds
                 FROM wallchat_private w WHERE w.id=? AND ' . self::PRIVATE_VISIBLE . ' FOR UPDATE',
                [$id, $userId, $epoch, $userId, $epoch, $userId, $epoch]
            )->fetch();
            if (!$row) {
                $this->db->rollback();
                return false;
            }
            $column = (int)$row['user_id'] === $userId ? 'deleted_by_sender' : 'deleted_by_receiver';
            $row[$column] = 1;
            $both = $row['deleted_by_sender'] && $row['deleted_by_receiver'];
            if ($both && $row['expire_after_read_seconds'] !== null && $row['attachment_path'] === null) {
                $this->db->query('DELETE FROM wallchat_private WHERE id=?', [$id]);
            } elseif ($both) {
                $this->db->query(
                    "UPDATE wallchat_private SET is_deleted=1, content='', content_ciphertext=NULL,
                     content_nonce=NULL, e2e_payload=NULL, attachment_ciphertext=NULL, attachment_nonce=NULL
                     WHERE id=?", [$id]
                );
            } else {
                $this->db->query("UPDATE wallchat_private SET $column=1 WHERE id=?", [$id]);
            }
            $this->db->commit();
            if ($both) $this->deletePhysicalAttachment($row['attachment_path']);
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function deletePhysicalAttachment(?string $relative): void
    {
        if(!$relative)return;$root=realpath(dirname(__DIR__,2));$allowed=$root?realpath($root.'/storage/uploads/messages'):false;$file=$root?realpath($root.'/'.ltrim($relative,'/')):false;
        if($allowed&&$file&&str_starts_with($file,$allowed.DIRECTORY_SEPARATOR)&&is_file($file))@unlink($file);
    }

    public function privateFile(int $id, int $userId, int $epoch = 0): ?array
    {
        $row = $this->db->query(
            'SELECT w.attachment_path, w.attachment_mime, w.attachment_name,
                    w.attachment_ciphertext, w.attachment_nonce, w.attachment_size
             FROM wallchat_private w WHERE w.id=? AND ' . self::PRIVATE_VISIBLE . '
             AND (w.user_id=? OR w.expire_after_read_seconds IS NULL
                  OR (w.expire_after_read_seconds>0 AND w.read_at IS NOT NULL))',
            [$id, $userId, $epoch, $userId, $epoch, $userId, $epoch, $userId]
        )->fetch();
        if (!$row) return null;
        if ($row['attachment_ciphertext'] !== null) {
            $row['bytes'] = $this->decryptAttachment($row);
            if ($row['bytes'] === null) return null;
        }
        return $row;
    }

    private function decryptAttachment(array $row): ?string
    {
        $bytes = $this->crypto->decryptAuthenticated((string)$row['attachment_ciphertext'], (string)$row['attachment_nonce']);
        return $bytes !== null && strlen($bytes) === (int)$row['attachment_size'] ? $bytes : null;
    }

    /* ==========================================
       FIND SINGLE POST
    ========================================== */
    public function find($id)
    {
        return $this->db
            ->table('wallchat')
            ->where('id = ?', [$id])
            ->where('is_deleted = 0')
            ->qbFirst();
    }
}
