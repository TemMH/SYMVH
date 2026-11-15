<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class ModerationRepository
{
    public function __construct(private readonly Connection $db) {}

    public function reports(string $status, int $page, string $sort): array
    {
        $order = $sort === 'count' ? 'report_count DESC, latest_report_at DESC' : 'latest_report_at DESC, report_count DESC';
        $rows = $this->db->fetchAllAssociative(<<<SQL
            WITH reports AS (
                SELECT 'video' AS type, r.id, r.video_id AS target_id, r.video_id, r.author_id, r.reporter_id, r.title_snapshot AS content, r.category, r.reason, r.status, r.created_at, r.reviewed_at,
                    EXISTS (SELECT 1 FROM video v WHERE v.id = r.video_id AND v.moderated_at IS NOT NULL) AS is_hidden
                FROM video_report r WHERE r.status = :video_status
                UNION ALL
                SELECT 'comment' AS type, r.id, r.comment_id AS target_id, r.video_id, r.author_id, r.reporter_id, r.comment_snapshot AS content, r.category, r.reason, r.status, r.created_at, r.reviewed_at,
                    EXISTS (SELECT 1 FROM video_comment c WHERE c.id = r.comment_id AND c.moderated_at IS NOT NULL) AS is_hidden
                FROM comment_report r WHERE r.status = :comment_status
            ), grouped AS (
                SELECT type, MIN(id) AS id, target_id, MAX(video_id) AS video_id, MAX(author_id) AS author_id,
                    (ARRAY_AGG(content ORDER BY created_at DESC, id DESC))[1] AS content,
                    COUNT(*)::int AS report_count, MAX(created_at) AS latest_report_at, BOOL_OR(is_hidden) AS is_hidden,
                    JSON_AGG(JSON_BUILD_OBJECT('id', id, 'reporter_id', reporter_id, 'category', category, 'reason', reason, 'created_at', created_at) ORDER BY created_at DESC, id DESC) AS reports
                FROM reports
                GROUP BY type, target_id, CASE WHEN target_id IS NULL THEN id ELSE NULL END
            )
            SELECT * FROM grouped ORDER BY $order, type DESC, id DESC LIMIT 51 OFFSET :offset
            SQL, ['video_status' => $status, 'comment_status' => $status, 'offset' => ($page - 1) * 50], ['video_status' => \Doctrine\DBAL\ParameterType::STRING, 'comment_status' => \Doctrine\DBAL\ParameterType::STRING, 'offset' => \Doctrine\DBAL\ParameterType::INTEGER]);
        foreach ($rows as &$row) {
            $row['report_count'] = (int) $row['report_count'];
            $row['reports'] = json_decode($row['reports'], true, flags: JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    public function review(string $type, int $id, string $decision, int $moderatorId): array|false
    {
        $table = $type === 'video' ? 'video_report' : 'comment_report';
        $targetColumn = $type === 'video' ? 'video_id' : 'comment_id';
        $targetTable = $type === 'video' ? 'video' : 'video_comment';
        return $this->db->transactional(function () use ($type, $table, $targetColumn, $targetTable, $id, $decision, $moderatorId): array|false {
            $targetId = $this->db->fetchOne("SELECT $targetColumn FROM $table WHERE id = ?", [$id]);
            $target = $targetId ? $this->lockContent($type, (int) $targetId) : false;
            $report = $this->db->fetchAssociative("SELECT $targetColumn AS target_id, status FROM $table WHERE id = ? FOR UPDATE", [$id]);
            if ($report === false || $report['status'] !== 'pending') return false;
            if ($decision === 'hide' && $target === false) return false;
            if ($decision === 'hide') {
                $this->db->executeStatement("UPDATE $targetTable SET moderated_at = COALESCE(moderated_at, CURRENT_TIMESTAMP AT TIME ZONE 'UTC') WHERE id = ?", [$report['target_id']]);
                $this->db->executeStatement("UPDATE $table SET status = 'hidden', reviewed_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC', reviewed_by = ? WHERE $targetColumn = ? AND status = 'pending'", [$moderatorId, $report['target_id']]);
                if ($target['moderated_at'] === null) return $target;
            } else {
                $this->db->executeStatement("UPDATE $table SET status = ?, reviewed_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC', reviewed_by = ? WHERE id = ?", [$decision === 'hide' ? 'hidden' : 'dismissed', $moderatorId, $id]);
            }
            return [];
        });
    }

    public function restore(string $type, int $id): array|false
    {
        $table = $type === 'video' ? 'video' : 'video_comment';
        $target = $this->lockContent($type, $id);
        if ($target === false || $target['moderated_at'] === null) return false;
        $this->db->executeStatement("UPDATE $table SET moderated_at = NULL WHERE id = ?", [$id]);
        return $target;
    }

    private function lockContent(string $type, int $id): array|false
    {
        $table = $type === 'video' ? 'video' : 'video_comment';
        $author = $type === 'video' ? 'owner_id' : 'author_id';
        $content = $type === 'video' ? 'title' : 'body';
        $target = $this->db->fetchAssociative("SELECT id, $author AS user_id, $content AS content, moderated_at FROM $table WHERE id = ? FOR UPDATE", [$id]);
        if ($target !== false) $target['type'] = $type;
        return $target;
    }
}
