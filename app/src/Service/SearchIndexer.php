<?php
declare(strict_types=1);
namespace App\Service;
use Doctrine\DBAL\Connection;

final class SearchIndexer
{
    public function __construct(private readonly Connection $db, private readonly ElasticsearchGateway $search) {}
    public function runOne(): bool
    {
        return $this->db->transactional(function (): bool {
            $job = $this->db->fetchAssociative('SELECT kind, entity_id FROM search_outbox ORDER BY kind, entity_id LIMIT 1 FOR UPDATE SKIP LOCKED');
            if ($job === false) return false;
            $kind = $job['kind'];
            $id = (int) $job['entity_id'];
            $row = $kind === 'video'
                ? $this->db->fetchAssociative("SELECT v.title, COALESCE(v.description, '') AS description, COALESCE(u.display_name, '') AS author FROM video v JOIN app_user u ON u.id = v.owner_id WHERE v.id = ? AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL", [$id])
                : $this->db->fetchAssociative("SELECT display_name AS title, '' AS description, '' AS author FROM app_user WHERE id = ? AND display_name IS NOT NULL", [$id]);
            $this->search->write($kind, $id, $row === false ? null : $row + ['kind' => $kind, 'entity_id' => $id]);
            $this->db->delete('search_outbox', ['kind' => $kind, 'entity_id' => $id]);
            return true;
        });
    }
    public function enqueueAll(): void
    {
        $this->db->executeStatement("INSERT INTO search_outbox SELECT 'video', id FROM video ON CONFLICT (kind, entity_id) DO UPDATE SET entity_id = EXCLUDED.entity_id");
        $this->db->executeStatement("INSERT INTO search_outbox SELECT 'creator', id FROM app_user ON CONFLICT (kind, entity_id) DO UPDATE SET entity_id = EXCLUDED.entity_id");
    }
}
