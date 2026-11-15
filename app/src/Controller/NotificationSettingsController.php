<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\NotificationPreferenceRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class NotificationSettingsController
{
    public function __construct(private readonly NotificationPreferenceRepository $preferences) {}

    #[Route('/api/me/settings/notifications', name: 'api_notification_settings', methods: ['GET', 'PATCH'])]
    public function settings(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        if ($request->isMethod('PATCH')) {
            if (!$csrf->isTokenValid(new CsrfToken('settings', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
            try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
            if (!is_array($data) || !is_bool($data['emailEnabled'] ?? null) || !is_bool($data['inAppEnabled'] ?? null)) return new JsonResponse(['error' => 'Both preferences must be booleans'], 422);
            $this->preferences->save($user->getId(), $data['emailEnabled'], $data['inAppEnabled']);
        }
        return new JsonResponse($this->preferences->get($user->getId()), headers: ['Cache-Control' => 'private, no-store']);
    }
}
