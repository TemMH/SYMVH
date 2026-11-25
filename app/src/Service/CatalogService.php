<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\CatalogPageRepository;
use App\Repository\VideoRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class CatalogService
{
    public function __construct(
        private readonly CatalogPageRepository $pages,
        private readonly VideoRepository $videos,
        private readonly PublicVideoPresenter $presenter,
        #[Autowire(service: 'cache.catalog')] private readonly CacheInterface $cache,
        #[Autowire('%env(bool:CATALOG_CACHE_ENABLED)%')] private readonly bool $cacheEnabled = true,
    ) {}

    public function page(int $limit, ?int $before, ?string $category, ?int $authorId, bool $shorts = false): array
    {
        $ids = $this->pageIds($limit, $before, $category, $authorId, $shorts);
        $hasMore = count($ids) > $limit;
        if ($hasMore) array_pop($ids);
        // Cache contains only membership IDs. Visibility and display data remain current.
        $videos = $this->videos->findPublicByIds($ids);
        $items = [];
        foreach ($ids as $id) {
            $video = $videos[$id] ?? null;
            if ($video === null || ($shorts && !$video->showInShorts()) || ($category !== null && $video->getCategory() !== $category) || ($authorId !== null && $video->getOwner()->getId() !== $authorId)) continue;
            $items[] = $this->presenter->data($video);
        }
        return ['items' => $items, 'nextBefore' => $hasMore ? $ids[array_key_last($ids)] : null];
    }

    private function pageIds(int $limit, ?int $before, ?string $category, ?int $authorId, bool $shorts): array
    {
        if (!$this->cacheEnabled) {
            return $this->pages->ids($limit + 1, $before, $category, $authorId, $shorts);
        }

        $key = 'page_'.$this->pages->revision().'_'.hash('sha256', json_encode([$limit, $before, $category, $authorId, $shorts], JSON_THROW_ON_ERROR));
        return $this->cache->get($key, function (ItemInterface $item) use ($limit, $before, $category, $authorId, $shorts): array {
            $item->expiresAfter(60);
            return $this->pages->ids($limit + 1, $before, $category, $authorId, $shorts);
        });
    }
}
