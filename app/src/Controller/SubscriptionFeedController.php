<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\SubscriptionFeedRepository;
use App\Repository\VideoRepository;
use App\Service\PublicVideoPresenter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SubscriptionFeedController
{
    public function __construct(private readonly SubscriptionFeedRepository $feed, private readonly VideoRepository $videos, private readonly PublicVideoPresenter $presenter) {}

    #[Route('/api/me/feed', name: 'api_subscription_feed', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        $params = $request->query->all();
        $limit = $params['limit'] ?? '12';
        $before = $params['before'] ?? null;
        if (!is_string($limit) || !ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 50
            || ($before !== null && (!is_string($before) || !ctype_digit($before) || (int) $before < 1 || (int) $before > 2147483647))) {
            return new JsonResponse(['error' => 'Invalid pagination'], 400);
        }
        $rows = $this->feed->page($user->getId(), (int) $limit + 1, $before === null ? null : (int) $before);
        $hasMore = count($rows) > (int) $limit;
        if ($hasMore) array_pop($rows);
        $videos = $this->videos->findPublicByIds(array_map(static fn (array $row): int => (int) $row['video_id'], $rows));
        $items = [];
        foreach ($rows as $row) {
            $video = $videos[(int) $row['video_id']] ?? null;
            if ($video !== null) $items[] = $this->presenter->data($video);
        }
        return new JsonResponse(['items' => $items, 'nextBefore' => $hasMore ? (int) $rows[array_key_last($rows)]['cursor'] : null], headers: ['Cache-Control' => 'private, no-store']);
    }
}
