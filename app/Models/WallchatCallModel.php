<?php

final class WallchatCallModel
{
    private const ACTIVE = 'caller_until > UTC_TIMESTAMP() AND receiver_until > UTC_TIMESTAMP()';

    public function __construct(private DB $db)
    {
    }

    public function poll(int $userId, ?string $id): ?array
    {
        if ($id !== null) {
            return $this->db->query(
                'SELECT id, kind, answer IS NOT NULL AS answered,
                 IF(caller_id=?, answer, NULL) AS answer
                 FROM wallchat_call WHERE id=? AND (caller_id=? OR receiver_id=?) AND ' . self::ACTIVE,
                [$userId, $id, $userId, $userId]
            )->fetch() ?: null;
        }

        return $this->db->query(
            'SELECT c.id, c.kind, c.caller_id, c.offer, u.nama, u.username
             FROM wallchat_call c JOIN user_sesendok_biila u ON u.id=c.caller_id
             WHERE c.receiver_id=? AND c.answer IS NULL AND ' . self::ACTIVE . ' LIMIT 1',
            [$userId]
        )->fetch() ?: null;
    }

    public function start(string $id, int $caller, int $receiver, string $kind, string $offer): bool
    {
        $this->db->begin();
        try {
            $epochs = json_decode($offer, true)['epochs'] ?? [];
            $devicesMatch = WallchatDeviceService::matchEpochs($this->db, [$caller, $receiver], $epochs, true);
            $busy = $this->db->query(
                'SELECT id FROM wallchat_call WHERE (caller_id IN (?,?) OR receiver_id IN (?,?))
                 AND ' . self::ACTIVE . ' LIMIT 1', [$caller, $receiver, $caller, $receiver]
            )->fetch();
            if (!$devicesMatch || $busy || !(new WallchatSocialModel($this->db))->areFriends($caller, $receiver, true)) {
                $this->db->rollback();
                return false;
            }

            $this->db->query(
                'INSERT INTO wallchat_call (id,caller_id,receiver_id,kind,offer,caller_until,receiver_until)
                 VALUES (?,?,?,?,?,TIMESTAMPADD(SECOND, 60, UTC_TIMESTAMP()),TIMESTAMPADD(SECOND, 60, UTC_TIMESTAMP()))',
                [$id, $caller, $receiver, $kind, $offer]
            );
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function incomingCaller(string $id, int $receiver): ?int
    {
        $caller = $this->db->query(
            'SELECT caller_id FROM wallchat_call WHERE id=? AND receiver_id=? AND answer IS NULL AND ' . self::ACTIVE,
            [$id, $receiver]
        )->fetchColumn();
        return $caller === false ? null : (int)$caller;
    }

    public function answer(string $id, int $receiver, string $answer): bool
    {
        return $this->db->query(
            'UPDATE wallchat_call SET answer=?, receiver_until=TIMESTAMPADD(SECOND, 75, UTC_TIMESTAMP()),
             caller_until=TIMESTAMPADD(SECOND, 75, UTC_TIMESTAMP())
             WHERE id=? AND receiver_id=? AND answer IS NULL AND ' . self::ACTIVE,
            [$answer, $id, $receiver]
        )->rowCount() === 1;
    }

    public function heartbeat(string $id, int $userId): void
    {
        $this->db->query(
            'UPDATE wallchat_call
             SET caller_until=IF(caller_id=?, TIMESTAMPADD(SECOND, 75, UTC_TIMESTAMP()), caller_until),
                 receiver_until=IF(receiver_id=?, TIMESTAMPADD(SECOND, 75, UTC_TIMESTAMP()), receiver_until)
             WHERE id=? AND answer IS NOT NULL AND (caller_id=? OR receiver_id=?) AND ' . self::ACTIVE,
            [$userId, $userId, $id, $userId, $userId]
        );
    }

    public function end(string $id, int $userId): void
    {
        $this->db->query('DELETE FROM wallchat_call WHERE id=? AND (caller_id=? OR receiver_id=?)', [$id, $userId, $userId]);
    }
}
