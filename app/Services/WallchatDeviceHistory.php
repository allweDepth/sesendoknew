<?php

final class WallchatDeviceHistory
{
    private const PAGE_SIZE = 20;

    public function __construct(private DB $db)
    {
    }

    public static function code(string $modulus): string
    {
        return strtoupper(substr(hash('sha256', $modulus), 0, 16));
    }

    public function page(int $user, string $code, int $directAfter, int $groupAfter): array
    {
        return $this->authorized($user, $code, function (array $account, array $key) use ($user, $directAfter, $groupAfter): array {
            $messages = [];
            foreach ([false => $directAfter, true => $groupAfter] as $group => $cursor) {
                $rows = $this->historyRows($account, $user, (bool)$group, $cursor);
                foreach ($rows as $row) {
                    $payload = json_decode($row['payload'] ?? '', true);
                    $messages[] = [
                        'id' => (int)$row['id'], 'group' => (bool)$group,
                        'has_envelope' => $row['payload'] !== null, 'wrapped' => $payload['keys'][$user] ?? null,
                    ];
                }
            }
            return ['key' => $key, 'messages' => $messages];
        });
    }

    public function save(int $user, string $code, array $records): array
    {
        return $this->authorized($user, $code, function (array $account) use ($user, $records): array {
            $moved = 0;
            foreach ($records as $record) {
                $group = $record['group'];
                $id = $record['id'];
                $row = $this->historyRows($account, $user, $group, $id, true)[0] ?? null;
                if (!$row) continue;
                $value = $row['payload'];
                if ($value !== null) {
                    $payload = json_decode($value, true);
                    if (empty($payload['keys'][$user]) || !is_string($record['wrapped'])) continue;
                    $payload['keys'][$user] = $record['wrapped'];
                    $payload['epochs'][$user] = (int)$account['message_device_epoch'];
                    $value = json_encode($payload, JSON_THROW_ON_ERROR);
                } elseif ($record['wrapped'] !== null) {
                    continue;
                }
                if ($group) {
                    $this->db->query('UPDATE wallchat_group_message SET payload=? WHERE id=?', [$value, $id]);
                } else {
                    $side = (int)$row['user_id'] === $user ? 'sender_device_epoch' : 'receiver_device_epoch';
                    $this->db->query(
                        "UPDATE wallchat_private SET e2e_payload=?, $side=? WHERE id=?",
                        [$value, (int)$account['message_device_epoch'], $id]
                    );
                }
                $moved++;
            }
            return ['moved' => $moved];
        }, true);
    }

    private function historyRows(array $account, int $user, bool $group, int $cursor, bool $exact = false): array
    {
        $operator = $exact ? '=' : '>';
        $limit = $exact ? 1 : self::PAGE_SIZE;
        $locking = $exact ? ' FOR UPDATE' : '';
        $epoch = (int)$account['message_trusted_epoch'];
        if ($group) {
            $epochPath = '$.epochs."' . $user . '"';
            $keysPath = '$.keys."' . $user . '"';
            return $this->db->query(
                "SELECT p.id,p.payload FROM wallchat_group_member m
                 JOIN wallchat_group_message p ON p.group_id=m.group_id AND p.id>m.joined_after_id
                 WHERE m.user_id=? AND p.id $operator ? AND JSON_EXTRACT(p.payload,?) IS NOT NULL
                   AND COALESCE(JSON_EXTRACT(p.payload,?), 0)=? ORDER BY p.id LIMIT $limit$locking",
                [$user, $cursor, $keysPath, $epochPath, $epoch]
            )->fetchAll();
        }
        return $this->db->query(
            "SELECT id,user_id,e2e_payload AS payload FROM wallchat_private WHERE id $operator ? AND is_deleted=0
               AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP(6))
               AND ((user_id=? AND sender_device_epoch=? AND deleted_by_sender=0)
                 OR (receiver_id=? AND receiver_device_epoch=? AND deleted_by_receiver=0))
             ORDER BY id LIMIT $limit$locking",
            [$cursor, $user, $epoch, $user, $epoch]
        )->fetchAll();
    }

    private function authorized(int $user, string $code, callable $apply, bool $write = false): array
    {
        if ($write) $this->db->begin();
        try {
            $devices = new WallchatDeviceService($this->db);
            $account = $devices->account($user, $write);
            $key = json_decode($account['message_public_key'] ?? '', true);
            if (!$account || !$devices->verified($account) || !$devices->isTrusted($account)
                || $account['message_device_epoch'] === $account['message_trusted_epoch']
                || !is_array($key) || !hash_equals(self::code($key['n']), $code)) {
                throw new DomainException('Kode salah atau perangkat aktif sudah berubah.');
            }
            $data = $apply($account, $key);
            if ($write) $this->db->commit();
            return $data;
        } catch (Throwable $error) {
            if ($write) $this->db->rollback();
            throw $error;
        }
    }
}
