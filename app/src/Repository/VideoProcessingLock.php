<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class VideoProcessingLock
{
    private const NAMESPACE = 26711;
    public function __construct(private readonly Connection $db) {}
    public function acquire(int $videoId): bool
    {
        return (bool) $this->db->fetchOne('SELECT pg_try_advisory_lock(?, ?)', [self::NAMESPACE, $videoId]);
    }
    public function release(int $videoId): void
    {
        $this->db->fetchOne('SELECT pg_advisory_unlock(?, ?)', [self::NAMESPACE, $videoId]);
    }
}
