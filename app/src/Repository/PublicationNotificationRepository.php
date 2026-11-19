<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class PublicationNotificationRepository
{
    public function __construct(private readonly Connection $db) {}

    public function publication(int $id): array|false
    {
        return $this->db->fetchAssociative(<<<'SQL'
            SELECT p.id, p.created_at, v.id AS video_id, v.owner_id, v.title
            FROM video_publication p JOIN video v ON v.id = p.video_id
            WHERE p.id = ? AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL
            FOR UPDATE OF p
            SQL, [$id]);
    }

    public function recipients(array $publication, int $after): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT s.subscriber_id, COALESCE(n.email_enabled, true) AS email_enabled,
                   COALESCE(n.in_app_enabled, true) AS in_app_enabled
            FROM author_subscription s
            LEFT JOIN notification_preferences n ON n.user_id = s.subscriber_id
            WHERE s.author_id = ? AND s.subscriber_id > ? AND s.created_at <= ?
            ORDER BY s.subscriber_id LIMIT 100
            SQL, [$publication['owner_id'], $after, $publication['created_at']]);
    }

    public function create(array $publication, array $recipient): ?int
    {
        if (!$recipient['email_enabled'] && !$recipient['in_app_enabled']) return null;
        $id = $this->db->fetchOne(<<<'SQL'
            INSERT INTO user_notification (user_id, publication_id, content_type, content_id, action, content_snapshot, in_app_enabled, created_at)
            VALUES (?, ?, 'video', ?, 'published', ?, ?, CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
            ON CONFLICT (user_id, publication_id) DO NOTHING RETURNING id
            SQL, [$recipient['subscriber_id'], $publication['id'], $publication['video_id'], $publication['title'], $recipient['in_app_enabled'] ? 'true' : 'false']);
        return $id === false ? null : (int) $id;
    }
}
