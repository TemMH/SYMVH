<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class CatalogPageRepository
{
    public function __construct(private readonly Connection $db) {}

    public function revision(): string
    {
        return (string) $this->db->fetchOne('SELECT revision FROM catalog_cache_revision WHERE id = 1');
    }

    /** @return list<int> */
    public function ids(int $limit, ?int $before, ?string $category, ?int $authorId, bool $shorts = false): array
    {
        $sql = "SELECT id FROM video WHERE is_public = true AND status = 'ready' AND moderated_at IS NULL";
        $params = [];
        if ($shorts) { $sql .= ' AND show_in_shorts'; }
        if ($before !== null) { $sql .= ' AND id < :before'; $params['before'] = $before; }
        if ($category !== null) { $sql .= ' AND category = :category'; $params['category'] = $category; }
        if ($authorId !== null) { $sql .= ' AND owner_id = :author'; $params['author'] = $authorId; }
        return array_map(intval(...), $this->db->fetchFirstColumn($sql.' ORDER BY id DESC LIMIT '.(int) $limit, $params));
    }
}
