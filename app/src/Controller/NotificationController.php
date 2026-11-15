<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class NotificationController
{
    public function __construct(private readonly NotificationRepository $notifications) {}

    #[Route('/api/me/notifications', name: 'api_notifications', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        $params = $request->query->all();
        $before = $params['before'] ?? null;
        if ($before !== null && (!is_string($before) || !ctype_digit($before) || (int) $before < 1 || (int) $before > 2147483647)) return new JsonResponse(['error' => 'Invalid pagination'], 400);
        $items = $this->notifications->page($user->getId(), $before === null ? null : (int) $before);
        $hasMore = count($items) > 20;
        if ($hasMore) array_pop($items);
        return new JsonResponse(['items' => $items, 'nextBefore' => $hasMore ? $items[array_key_last($items)]['id'] : null, 'unreadCount' => $this->notifications->unreadCount($user->getId())], headers: ['Cache-Control' => 'private, no-store']);
    }

    #[Route('/api/me/notifications/{id}/read', name: 'api_read_notification', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function read(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        if (!$csrf->isTokenValid(new CsrfToken('notification', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        if (!$this->notifications->markRead($user->getId(), $id)) return new JsonResponse(['error' => 'Notification not found'], 404);
        return new JsonResponse(['status' => 'read']);
    }
}
