<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class OutboxRepository
{
    public function __construct(private readonly Connection $db) {}

    public function lockNext(): array|false
    {
        return $this->db->fetchAssociative(<<<'SQL'
            SELECT id, body, headers, queue_name FROM messenger_messages
            WHERE queue_name IN ('default', 'notifications')
              AND available_at <= CURRENT_TIMESTAMP AT TIME ZONE 'UTC'
              AND (delivered_at IS NULL OR delivered_at < (CURRENT_TIMESTAMP AT TIME ZONE 'UTC') - INTERVAL '120 seconds')
            ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED
            SQL);
    }

    public function remove(int $id): void { $this->db->delete('messenger_messages', ['id' => $id]); }

    public function quarantine(int $id): void
    {
        $this->db->executeStatement("UPDATE messenger_messages SET queue_name = 'failed', delivered_at = NULL WHERE id = ?", [$id]);
    }

    public function status(): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT queue_name, COUNT(*) AS pending, MIN(created_at) AS oldest
            FROM messenger_messages WHERE queue_name IN ('default', 'notifications', 'failed')
            GROUP BY queue_name ORDER BY queue_name
            SQL);
    }
}
