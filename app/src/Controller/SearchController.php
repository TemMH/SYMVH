<?php
declare(strict_types=1);
namespace App\Controller;
use App\Service\SearchService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController
{
    #[Route('/api/search', name: 'api_search', methods: ['GET'])]
    public function __invoke(Request $request, SearchService $search, LoggerInterface $logger): JsonResponse
    {
        $params = $request->query->all();
        $q = $params['q'] ?? '';
        $kind = $params['type'] ?? 'video';
        $page = $params['page'] ?? '1';
        if (!is_string($q) || mb_strlen(trim($q)) < 3 || mb_strlen($q) > 200 || !in_array($kind, ['video', 'creator'], true) || !is_string($page) || !ctype_digit($page) || (int) $page < 1 || (int) $page > 500) return new JsonResponse(['error' => 'Invalid search parameters'], 400);
        try { return new JsonResponse($search->search(trim($q), $kind, (int) $page), headers: ['Cache-Control' => 'no-store']); }
        catch (\Elastic\Elasticsearch\Exception\ElasticsearchException|\Elastic\Transport\Exception\TransportException|\Psr\Http\Client\ClientExceptionInterface $error) {
            $logger->error('Search unavailable', ['exception' => $error]);
            return new JsonResponse(['error' => 'Search is temporarily unavailable'], 503, ['Retry-After' => '5']);
        }
    }
}
