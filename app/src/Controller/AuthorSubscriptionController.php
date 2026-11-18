<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AuthorSubscriptionRepository;
use App\Repository\UserRepository;
use App\Service\AuthorSubscriptionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthorSubscriptionController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuthorSubscriptionRepository $subscriptions,
        private readonly AuthorSubscriptionService $service,
    ) {}

    #[Route('/api/users/{id}/subscription', name: 'api_author_subscription', requirements: ['id' => '\d+'], methods: ['GET', 'PUT', 'DELETE'])]
    public function subscription(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if (!$request->isMethod('GET') && !$csrf->isTokenValid(new CsrfToken('subscription', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $author = $id <= 2147483647 ? $this->users->find($id) : null;
        if (!$author instanceof User) {
            return new JsonResponse(['error' => 'User not found'], 404);
        }
        $subscriberId = $user->getId();
        $authorId = $author->getId();
        if ($subscriberId === null || $authorId === null) {
            throw new \LogicException('Users must have IDs');
        }
        if ($request->isMethod('PUT')) {
            if (!$this->service->subscribe($user, $author)) {
                return new JsonResponse(['error' => 'Cannot subscribe to yourself'], 422);
            }
        }
        if ($request->isMethod('DELETE')) {
            $this->subscriptions->unsubscribe($subscriberId, $authorId);
        }
        return new JsonResponse($this->subscriptions->relationship($subscriberId, $authorId), headers: ['Cache-Control' => 'private, no-store']);
    }

    #[Route('/api/me/subscriptions', name: 'api_my_subscriptions', methods: ['GET'])]
    #[Route('/api/me/friends', name: 'api_my_friends', defaults: ['friendsOnly' => true], methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] ?User $user, bool $friendsOnly = false): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        $params = $request->query->all();
        $limitValue = $params['limit'] ?? '20';
        $beforeValue = $params['before'] ?? null;
        if (!is_string($limitValue) || !ctype_digit($limitValue) || (int) $limitValue < 1 || (int) $limitValue > 50
            || ($beforeValue !== null && (!is_string($beforeValue) || !ctype_digit($beforeValue) || (int) $beforeValue < 1 || (int) $beforeValue > 2147483647))) {
            return new JsonResponse(['error' => 'Invalid pagination'], 400);
        }
        $limit = (int) $limitValue;
        $authors = $this->subscriptions->findAuthors($user, $limit + 1, $beforeValue === null ? null : (int) $beforeValue, $friendsOnly);
        $hasMore = count($authors) > $limit;
        if ($hasMore) {
            array_pop($authors);
        }
        $nextBefore = $hasMore ? $authors[array_key_last($authors)]->getId() : null;
        $items = array_map(static fn (User $author): array => [
            'id' => $author->getId(),
            'displayName' => $author->getDisplayName(),
            'avatarUrl' => $author->getAvatarFilename() === null ? null : '/api/users/'.$author->getId().'/avatar',
        ], $authors);
        return new JsonResponse(['items' => $items, 'nextBefore' => $nextBefore], headers: ['Cache-Control' => 'private, no-store']);
    }
}
