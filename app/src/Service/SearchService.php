<?php
declare(strict_types=1);
namespace App\Service;
use App\Repository\SearchResultRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

final class SearchService
{
    /** @param \Closure(): ElasticsearchGateway $search */
    public function __construct(
        #[AutowireServiceClosure(ElasticsearchGateway::class)] private readonly \Closure $search,
        private readonly SearchResultRepository $results,
        #[Autowire('%env(bool:DEMO_MODE)%')] private readonly bool $demoMode = false,
    ) {}

    public function search(string $query, string $kind, int $page): array
    {
        if ($this->demoMode) {
            $ids = $this->results->matchingIds($query, $kind, $page);

            return ['items' => $this->results->hydrate($kind, array_slice($ids, 0, 20)), 'hasMore' => count($ids) > 20 && $page < 500];
        }

        $hits = ($this->search)()->search($query, $kind, $page);
        $ids = array_map(static fn (array $hit): int => (int) $hit['_source']['entity_id'], $hits);
        return ['items' => $this->results->hydrate($kind, $ids), 'hasMore' => count($hits) === 20 && $page < 500];
    }
}
