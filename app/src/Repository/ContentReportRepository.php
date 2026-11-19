<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class ContentReportRepository
{
    public function __construct(private readonly Connection $db) {}

    public function commentAuthor(int $videoId, int $commentId): ?int
    {
        $author = $this->db->fetchOne('SELECT author_id FROM video_comment WHERE id = ? AND video_id = ? AND moderated_at IS NULL', [$commentId, $videoId]);
        return $author === false ? null : (int) $author;
    }

    public function reportVideo(int $videoId, int $reporterId, string $category, string $reason): bool
    {
        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO video_report (reporter_id, video_id, author_id, title_snapshot, category, reason, created_at)
            SELECT :reporter, v.id, v.owner_id, v.title, :category, :reason, CURRENT_TIMESTAMP AT TIME ZONE 'UTC'
            FROM video v WHERE v.id = :video AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL
            ON CONFLICT (reporter_id, video_id) DO NOTHING
            SQL, ['reporter' => $reporterId, 'video' => $videoId, 'category' => $category, 'reason' => $reason]) > 0;
    }

    public function reportComment(int $videoId, int $commentId, int $reporterId, string $category, string $reason): bool
    {
        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO comment_report (reporter_id, comment_id, video_id, author_id, comment_snapshot, category, reason, created_at)
            SELECT :reporter, c.id, c.video_id, c.author_id, c.body, :category, :reason, CURRENT_TIMESTAMP AT TIME ZONE 'UTC'
            FROM video_comment c JOIN video v ON v.id = c.video_id
            WHERE c.id = :comment AND c.video_id = :video AND c.moderated_at IS NULL AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL
            ON CONFLICT (reporter_id, comment_id) DO NOTHING
            SQL, ['reporter' => $reporterId, 'video' => $videoId, 'comment' => $commentId, 'category' => $category, 'reason' => $reason]) > 0;
    }
}
