<?php

final class WallchatSocialModel
{
    public const MAX_GROUP_MEMBERS = 12;

    public function __construct(private DB $db)
    {
    }

    public function friends(int $user): array
    {
        return $this->db->query(
            'SELECT u.id, u.nama, u.username, f.requested_by, f.accepted_at IS NOT NULL AS accepted
             FROM wallchat_friend f JOIN user_sesendok_biila u ON u.id=IF(f.user_low=?, f.user_high, f.user_low)
             WHERE (f.user_low=? OR f.user_high=?) AND u.disable=0
             AND (f.accepted_at IS NOT NULL OR f.requested_by<>?) ORDER BY u.nama, u.username',
            [$user, $user, $user, $user]
        )->fetchAll();
    }

    public function areFriends(int $a, int $b, bool $lock = false): bool
    {
        return (bool)$this->db->query(
            'SELECT 1 FROM wallchat_friend WHERE user_low=? AND user_high=? AND accepted_at IS NOT NULL'
            . ($lock ? ' FOR UPDATE' : ''),
            [min($a, $b), max($a, $b)]
        )->fetchColumn();
    }

    public function inviteFriend(int $user, string $username): void
    {
        $this->db->begin();
        try {
            $this->db->query('SELECT id FROM user_sesendok_biila WHERE id=? FOR UPDATE', [$user])->fetch();
            $count = $this->db->query(
                'SELECT COUNT(*) FROM wallchat_friend WHERE requested_by=? AND accepted_at IS NULL', [$user]
            )->fetchColumn();
            $peer = (int)$this->db->query(
                'SELECT id FROM user_sesendok_biila WHERE username=? AND id<>? AND disable=0', [$username, $user]
            )->fetchColumn();
            if ($peer && (int)$count < 20) {
                $this->db->query(
                    'INSERT INTO wallchat_friend (user_low,user_high,requested_by) VALUES (?,?,?)
                     ON DUPLICATE KEY UPDATE requested_by=requested_by',
                    [min($user, $peer), max($user, $peer), $user]
                );
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function updateFriend(int $user, int $peer, bool $accept): void
    {
        $pair = [min($user, $peer), max($user, $peer)];
        if ($accept) {
            $this->db->query(
                'UPDATE wallchat_friend SET accepted_at=UTC_TIMESTAMP()
                 WHERE user_low=? AND user_high=? AND requested_by=? AND accepted_at IS NULL', [...$pair, $peer]
            );
        } else {
            $this->db->begin();
            try {
                $this->db->query('DELETE FROM wallchat_friend WHERE user_low=? AND user_high=?', $pair);
                $this->db->query(
                    'DELETE FROM wallchat_call WHERE (caller_id=? AND receiver_id=?) OR (caller_id=? AND receiver_id=?)',
                    [$user, $peer, $peer, $user]
                );
                $this->db->commit();
            } catch (Throwable $error) {
                $this->db->rollback();
                throw $error;
            }
        }
    }

    public function groups(int $user): array
    {
        return $this->db->query(
            'SELECT g.id, g.name, m.joined_after_id IS NOT NULL AS joined, u.nama AS inviter
             FROM wallchat_group_member m JOIN wallchat_group g ON g.id=m.group_id
             JOIN user_sesendok_biila u ON u.id=g.owner_id WHERE m.user_id=? ORDER BY g.id DESC',
            [$user]
        )->fetchAll();
    }

    public function createGroup(int $user, string $name, array $peers): ?int
    {
        $this->db->begin();
        try {
            sort($peers);
            foreach ($peers as $peer) {
                if (!$this->areFriends($user, $peer, true)) {
                    $this->db->rollback();
                    return null;
                }
            }
            $id = (int)$this->db->insert('wallchat_group', ['name' => $name, 'owner_id' => $user]);
            $this->db->query('INSERT INTO wallchat_group_member (group_id,user_id,joined_after_id) VALUES (?,?,0)', [$id, $user]);
            foreach ($peers as $peer) {
                $this->db->query('INSERT INTO wallchat_group_member (group_id,user_id) VALUES (?,?)', [$id, $peer]);
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function updateGroup(int $user, int $group, bool $join): bool
    {
        $this->db->begin();
        try {
            $owner = $this->lockGroup($group);
            $membership = $owner ? $this->db->query(
                'SELECT user_id FROM wallchat_group_member WHERE group_id=? AND user_id=?', [$group, $user]
            )->fetchColumn() : false;
            if (!$membership || ($join && !$this->areFriends($user, $owner))) {
                $this->db->rollback();
                return false;
            }
            if ($join) {
                $latest = $this->db->query(
                    'SELECT COALESCE(MAX(id),0) FROM wallchat_group_message WHERE group_id=?', [$group]
                )->fetchColumn();
                $this->db->query(
                    'UPDATE wallchat_group_member SET joined_after_id=? WHERE group_id=? AND user_id=? AND joined_after_id IS NULL',
                    [$latest, $group, $user]
                );
            } else {
                $this->db->query('DELETE FROM wallchat_group_member WHERE group_id=? AND user_id=?', [$group, $user]);
                $this->db->query(
                    'DELETE FROM wallchat_group WHERE id=? AND NOT EXISTS
                     (SELECT 1 FROM wallchat_group_member WHERE group_id=? AND joined_after_id IS NOT NULL)', [$group, $group]
                );
            }
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function lockGroup(int $group): int
    {
        return (int)$this->db->query('SELECT owner_id FROM wallchat_group WHERE id=? FOR UPDATE', [$group])->fetchColumn();
    }

    public function groupKeys(int $user, int $group): ?array
    {
        $rows = $this->db->query(
            'SELECT u.id, u.message_public_key, u.message_device_epoch FROM wallchat_group_member self_member
             JOIN wallchat_group_member m ON m.group_id=self_member.group_id AND m.joined_after_id IS NOT NULL
             JOIN user_sesendok_biila u ON u.id=m.user_id AND u.disable=0 AND u.disable_login=0 AND u.private_messages_enabled=1
             WHERE self_member.group_id=? AND self_member.user_id=? AND self_member.joined_after_id IS NOT NULL',
            [$group, $user]
        )->fetchAll();
        if (!$rows) return null;
        $keys = [];
        foreach ($rows as $row) {
            $key = json_decode($row['message_public_key'] ?? '', true);
            if (!is_array($key)) return null;
            $keys[(int)$row['id']] = $key + ['device_epoch' => (int)$row['message_device_epoch']];
        }
        return isset($keys[$user]) ? $keys : null;
    }

    public function groupMessages(int $user, int $group): array
    {
        return $this->db->query(
            'SELECT p.id, p.user_id, p.created_at, p.payload, u.nama, u.username FROM wallchat_group_member m
             JOIN wallchat_group_message p ON p.group_id=m.group_id AND p.id>m.joined_after_id
             JOIN user_sesendok_biila u ON u.id=p.user_id WHERE m.group_id=? AND m.user_id=?
             ORDER BY p.id DESC LIMIT 50', [$group, $user]
        )->fetchAll();
    }

    public function sendGroup(int $user, int $group, string $envelope, array $recipientIds): bool
    {
        $this->db->begin();
        try {
            $groupExists = $this->lockGroup($group);
            $keys = $groupExists ? $this->groupKeys($user, $group) : null;
            if ($keys === null || count($keys) !== count($recipientIds) || array_diff(array_keys($keys), $recipientIds)
                || !WallchatDeviceService::matchEpochs($this->db, $recipientIds, json_decode($envelope, true)['epochs'] ?? [], true)) {
                $this->db->rollback();
                return false;
            }
            $this->db->query('INSERT INTO wallchat_group_message (group_id,user_id,payload) VALUES (?,?,?)',
                [$group, $user, $envelope]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }
}
