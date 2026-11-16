<?php
declare(strict_types=1);
namespace App\Service;
use App\Repository\SearchResultRepository;

final class SearchService
{
    public function __construct(private readonly ElasticsearchGateway $search, private readonly SearchResultRepository $results) {}
    public function search(string $query, string $kind, int $page): array
    {
        $hits = $this->search->search($query, $kind, $page);
        $ids = array_map(static fn (array $hit): int => (int) $hit['_source']['entity_id'], $hits);
        return ['items' => $this->results->hydrate($kind, $ids), 'hasMore' => count($hits) === 20 && $page < 500];
    }
}
