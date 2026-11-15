<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class NotificationRepository
{
    public function __construct(private readonly Connection $db) {}

    public function create(array $event, string $action, int $moderatorId, ?string $explanation, bool $inAppEnabled = true): int
    {
        return (int) $this->db->fetchOne(<<<'SQL'
            INSERT INTO user_notification (user_id, moderator_id, content_type, content_id, action, content_snapshot, explanation, in_app_enabled, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP AT TIME ZONE 'UTC') RETURNING id
            SQL, [$event['user_id'], $moderatorId, $event['type'], $event['id'], $action, $event['content'], $explanation, $inAppEnabled ? 'true' : 'false']);
    }

    public function page(int $userId, ?int $before): array
    {
        $sql = 'SELECT id, content_type, content_id, action, content_snapshot, explanation, created_at, read_at FROM user_notification WHERE user_id = :user AND in_app_enabled = true';
        $params = ['user' => $userId];
        if ($before !== null) { $sql .= ' AND id < :before'; $params['before'] = $before; }
        return $this->db->fetchAllAssociative($sql.' ORDER BY id DESC LIMIT 21', $params);
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ? AND in_app_enabled = true AND read_at IS NULL', [$userId]);
    }

    public function markRead(int $userId, int $id): bool
    {
        return $this->db->executeStatement("UPDATE user_notification SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP AT TIME ZONE 'UTC') WHERE id = ? AND user_id = ? AND in_app_enabled = true", [$id, $userId]) > 0;
    }
}
