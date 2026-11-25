<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\VideoEngagementRepository;
use App\Repository\VideoRepository;
use App\Service\VideoViewChallenge;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class VideoEngagementController
{
    public function __construct(private readonly VideoRepository $videos, private readonly VideoEngagementRepository $engagement, private readonly VideoViewChallenge $challenges) {}

    #[Route('/api/catalog/videos/{id}/views/start', name: 'api_video_view_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function startView(int $id, Request $request, #[CurrentUser] ?User $user, RateLimiterFactoryInterface $videoViewIpLimiter, RateLimiterFactoryInterface $videoViewIdentityLimiter): JsonResponse
    {
        if ($this->videos->findPublic($id) === null) return new JsonResponse(['error' => 'Video not found'], 404);
        $session = $request->getSession();
        $viewer = $this->challenges->identity($session, $user);
        $limitResponse = $this->checkViewLimits($request, $viewer, $videoViewIpLimiter, $videoViewIdentityLimiter);
        if ($limitResponse !== null) return $limitResponse;
        return new JsonResponse(['token' => $this->challenges->start($session, $id, $viewer)], 201);
    }

    #[Route('/api/catalog/videos/{id}/views', name: 'api_video_view', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function view(int $id, Request $request, #[CurrentUser] ?User $user, RateLimiterFactoryInterface $videoViewIpLimiter, RateLimiterFactoryInterface $videoViewIdentityLimiter): JsonResponse
    {
        $video = $this->videos->findPublic($id);
        if ($video === null) return new JsonResponse(['error' => 'Video not found'], 404);
        $session = $request->getSession();
        $viewer = $this->challenges->identity($session, $user);
        $limitResponse = $this->checkViewLimits($request, $viewer, $videoViewIpLimiter, $videoViewIdentityLimiter);
        if ($limitResponse !== null) return $limitResponse;
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data) || !is_string($data['token'] ?? null)) return new JsonResponse(['error' => 'Invalid view token'], 400);
        $duration = $video->getDurationSeconds();
        $minimum = $duration !== null && $duration > 0 && $duration < 10 ? $duration * 0.9 : 10.0;
        $result = $this->challenges->confirm($session, $id, $viewer, $data['token'], $minimum);
        if ($result === 'early') return new JsonResponse(['error' => 'View is not ready'], 425);
        if ($result !== 'ok') return new JsonResponse(['error' => 'Invalid or expired view token'], 400);
        $this->engagement->recordView($id, $viewer);
        return new JsonResponse(['views' => $this->engagement->viewCount($id)]);
    }

    #[Route('/api/catalog/videos/{id}/likes', name: 'api_video_likes', requirements: ['id' => '\d+'], methods: ['GET', 'PUT', 'DELETE'])]
    public function likes(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($this->videos->findPublic($id) === null) return new JsonResponse(['error' => 'Video not found'], 404);
        if (!$request->isMethod('GET')) {
            if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
            if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
            $userId = $user->getId();
            if ($userId === null) throw new \LogicException('User must have an ID');
            $this->engagement->setLike($id, $userId, $request->isMethod('PUT'));
        }
        return new JsonResponse($this->engagement->likes($id, $user?->getId()));
    }

    #[Route('/api/catalog/videos/{id}/comments', name: 'api_video_comments', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function comments(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, RateLimiterFactoryInterface $videoCommentAccountLimiter, RateLimiterFactoryInterface $videoCommentIpLimiter): JsonResponse
    {
        if ($this->videos->findPublic($id) === null) return new JsonResponse(['error' => 'Video not found'], 404);
        if ($request->isMethod('POST')) {
            if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
            if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
            try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
            if (!is_array($data) || !is_string($data['body'] ?? null) || trim($data['body']) === '' || mb_strlen(trim($data['body'])) > 2000) return new JsonResponse(['error' => 'Invalid comment'], 422);
            $userId = $user->getId();
            if ($userId === null) throw new \LogicException('User must have an ID');
            $limit = $videoCommentIpLimiter->create($request->getClientIp() ?? 'unknown')->consume();
            if ($limit->isAccepted()) $limit = $videoCommentAccountLimiter->create((string) $userId)->consume();
            if (!$limit->isAccepted()) {
                $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
                return new JsonResponse(['error' => 'Too many comments'], 429, ['Retry-After' => (string) $retryAfter]);
            }
            $row = $this->engagement->addComment($id, $userId, trim($data['body']));
            $row['display_name'] = $user->getDisplayName();
            return new JsonResponse(['created' => true, 'comment' => self::presentComment($row)], 201);
        }
        $query = $request->query->all();
        $sort = $query['sort'] ?? 'newest';
        if ($sort !== 'newest' && $sort !== 'oldest') return new JsonResponse(['error' => 'Invalid comment sort'], 400);
        $oldestFirst = $sort === 'oldest';
        $cursor = $query[$oldestFirst ? 'after' : 'before'] ?? null;
        if (isset($query[$oldestFirst ? 'before' : 'after']) || ($cursor !== null && (!is_string($cursor) || !ctype_digit($cursor) || (int) $cursor < 1 || (int) $cursor > 2147483647))) return new JsonResponse(['error' => 'Invalid pagination'], 400);
        $rows = $this->engagement->comments($id, 21, $cursor === null ? null : (int) $cursor, $oldestFirst);
        $hasMore = count($rows) > 20;
        if ($hasMore) array_pop($rows);
        $items = array_map(self::presentComment(...), $rows);
        $nextCursor = $oldestFirst ? 'nextAfter' : 'nextBefore';
        return new JsonResponse(['items' => $items, $nextCursor => $hasMore ? $items[array_key_last($items)]['id'] : null]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, body: string, createdAt: string, author: array{id: int, displayName: ?string}}
     */
    private static function presentComment(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'body' => (string) $row['body'],
            'createdAt' => str_replace(' ', 'T', (string) $row['created_at']).'Z',
            'author' => ['id' => (int) $row['author_id'], 'displayName' => $row['display_name'] === null ? null : (string) $row['display_name']],
        ];
    }

    #[Route('/api/catalog/videos/{id}/comments/{commentId}', name: 'api_video_delete_comment', requirements: ['id' => '\d+', 'commentId' => '\d+'], methods: ['DELETE'])]
    public function deleteComment(int $id, int $commentId, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        $video = $this->videos->findPublic($id);
        if ($video === null) return new JsonResponse(['error' => 'Video not found'], 404);
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        $userId = $user->getId();
        if ($userId === null) throw new \LogicException('User must have an ID');
        if (!$this->engagement->deleteComment($id, $commentId, $userId, $video->getOwner()->getId() === $userId)) return new JsonResponse(['error' => 'Comment not found'], 404);
        return new JsonResponse(['deleted' => true]);
    }

    private function checkViewLimits(Request $request, string $viewer, RateLimiterFactoryInterface $ipLimiter, RateLimiterFactoryInterface $identityLimiter): ?JsonResponse
    {
        $limit = $ipLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if ($limit->isAccepted()) $limit = $identityLimiter->create($viewer)->consume();
        if ($limit->isAccepted()) return null;
        $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
        return new JsonResponse(['error' => 'Too many requests'], 429, ['Retry-After' => (string) $retryAfter]);
    }
}
