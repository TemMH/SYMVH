<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class VideoPublicationRepository
{
    public function __construct(private readonly Connection $db) {}

    public function lockVideo(int $videoId): void
    {
        $this->db->fetchOne('SELECT id FROM video WHERE id = ? FOR UPDATE', [$videoId]);
    }

    public function recordFirst(int $videoId): ?int
    {
        $id = $this->db->fetchOne('INSERT INTO video_publication (video_id) VALUES (?) ON CONFLICT (video_id) DO NOTHING RETURNING id', [$videoId]);
        return $id === false ? null : (int) $id;
    }
}
