<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class VideoEngagementRepository
{
    public function __construct(private readonly Connection $db) {}

    public function recordView(int $videoId, string $viewerHash): void
    {
        $this->db->executeStatement(<<<'SQL'
            WITH accepted AS (
                INSERT INTO video_viewer (video_id, viewer_hash, viewed_at)
                VALUES (:video, :viewer, CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
                ON CONFLICT (video_id, viewer_hash) DO UPDATE SET viewed_at = EXCLUDED.viewed_at
                WHERE video_viewer.viewed_at <= EXCLUDED.viewed_at - INTERVAL '10 days'
                RETURNING video_id
            )
            UPDATE video SET view_count = view_count + 1 WHERE id IN (SELECT video_id FROM accepted)
            SQL, ['video' => $videoId, 'viewer' => $viewerHash]);
    }

    public function viewCount(int $videoId): int
    {
        return (int) $this->db->fetchOne('SELECT view_count FROM video WHERE id = ?', [$videoId]);
    }

    public function likes(int $videoId, ?int $userId): array
    {
        $count = (int) $this->db->fetchOne('SELECT COUNT(*) FROM video_like WHERE video_id = ?', [$videoId]);
        $liked = $userId !== null && $this->db->fetchOne('SELECT 1 FROM video_like WHERE video_id = ? AND user_id = ?', [$videoId, $userId]) !== false;
        return ['count' => $count, 'liked' => $liked];
    }

    public function setLike(int $videoId, int $userId, bool $liked): void
    {
        if ($liked) {
            $this->db->executeStatement('INSERT INTO video_like (video_id, user_id) VALUES (?, ?) ON CONFLICT DO NOTHING', [$videoId, $userId]);
        } else {
            $this->db->executeStatement('DELETE FROM video_like WHERE video_id = ? AND user_id = ?', [$videoId, $userId]);
        }
    }

    public function comments(int $videoId, int $limit, ?int $cursor, bool $oldestFirst): array
    {
        $sql = 'SELECT c.id, c.body, c.created_at, u.id AS author_id, u.display_name FROM video_comment c JOIN app_user u ON u.id = c.author_id WHERE c.video_id = :video AND c.moderated_at IS NULL';
        $params = ['video' => $videoId];
        if ($cursor !== null) {
            $sql .= $oldestFirst ? ' AND c.id > :cursor' : ' AND c.id < :cursor';
            $params['cursor'] = $cursor;
        }
        $sql .= ($oldestFirst ? ' ORDER BY c.id ASC' : ' ORDER BY c.id DESC').' LIMIT '.(int) $limit;
        return $this->db->fetchAllAssociative($sql, $params);
    }

    /** @return array<string, mixed> */
    public function addComment(int $videoId, int $userId, string $body): array
    {
        $comment = $this->db->fetchAssociative("INSERT INTO video_comment (video_id, author_id, body, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP AT TIME ZONE 'UTC') RETURNING id, body, created_at, author_id", [$videoId, $userId, $body]);
        if ($comment === false) throw new \LogicException('The inserted comment was not returned');

        return $comment;
    }

    public function deleteComment(int $videoId, int $commentId, int $userId, bool $isOwner): bool
    {
        return $this->db->executeStatement('DELETE FROM video_comment WHERE video_id = ? AND id = ?'.($isOwner ? '' : ' AND author_id = ?'), $isOwner ? [$videoId, $commentId] : [$videoId, $commentId, $userId]) > 0;
    }

    public function authorViews(int $userId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(view_count), 0) FROM video WHERE owner_id = ?', [$userId]);
    }
}
