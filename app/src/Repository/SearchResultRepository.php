<?php
declare(strict_types=1);
namespace App\Repository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final class SearchResultRepository
{
    public function __construct(private readonly Connection $db) {}

    /** @return list<int> */
    public function matchingIds(string $query, string $kind, int $page): array
    {
        $pattern = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $sql = $kind === 'video'
            ? "SELECT id FROM video WHERE title ILIKE ? ESCAPE '!' AND is_public = true AND status = 'ready' AND moderated_at IS NULL"
            : "SELECT id FROM app_user WHERE display_name ILIKE ? ESCAPE '!'";

        return array_map('intval', $this->db->fetchFirstColumn(
            $sql.' ORDER BY id DESC LIMIT 21 OFFSET ?',
            [$pattern, ($page - 1) * 20],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    public function hydrate(string $kind, array $ids): array
    {
        if ($ids === []) return [];
        $sql = $kind === 'video'
            ? "SELECT v.id, v.title, v.duration_seconds, u.id AS author_id, u.display_name FROM video v JOIN app_user u ON u.id = v.owner_id WHERE v.id IN (?) AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL"
            : 'SELECT id, display_name FROM app_user WHERE id IN (?) AND display_name IS NOT NULL';
        $rows = $this->db->fetchAllAssociative($sql, [$ids], [ArrayParameterType::INTEGER]);
        $byId = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $byId[$id] = $kind === 'video'
                ? ['id' => $id, 'title' => $row['title'], 'durationSeconds' => $row['duration_seconds'], 'thumbnailUrl' => '/api/catalog/videos/'.$id.'/thumbnail', 'author' => ['id' => (int) $row['author_id'], 'displayName' => $row['display_name']]]
                : ['id' => $id, 'displayName' => $row['display_name']];
        }
        $results = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) $results[] = $byId[$id];
        }
        return $results;
    }
}
