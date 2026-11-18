<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class SubscriptionFeedRepository
{
    public function __construct(private readonly Connection $db) {}

    public function page(int $subscriberId, int $limit, ?int $before): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.id AS cursor, v.id AS video_id
            FROM video_publication p
            JOIN video v ON v.id = p.video_id
            JOIN author_subscription s ON s.author_id = v.owner_id AND s.subscriber_id = :subscriber
            WHERE v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL
            SQL.($before === null ? '' : ' AND p.id < '.(int) $before).' ORDER BY p.id DESC LIMIT '.(int) $limit, ['subscriber' => $subscriberId]);
    }
}
