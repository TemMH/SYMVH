<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AuthenticationController
{
    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(#[CurrentUser] ?User $user): JsonResponse
    {
        return $this->userResponse($user);
    }

    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return $this->userResponse(null);
        }

        return new JsonResponse([
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
            'csrfToken' => $csrf->getToken('logout')->getValue(),
            'profileCsrfToken' => $csrf->getToken('profile')->getValue(),
            'videoCsrfToken' => $csrf->getToken('video')->getValue(),
            'subscriptionCsrfToken' => $csrf->getToken('subscription')->getValue(),
            'moderationCsrfToken' => $csrf->getToken('moderation')->getValue(),
            'notificationCsrfToken' => $csrf->getToken('notification')->getValue(),
            'settingsCsrfToken' => $csrf->getToken('settings')->getValue(),
        ]);
    }

    #[Route('/api/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(Request $request, CsrfTokenManagerInterface $csrf, TokenStorageInterface $tokens): JsonResponse
    {
        if (!$csrf->isTokenValid(new CsrfToken('logout', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }

        $tokens->setToken(null);
        $request->getSession()->invalidate();
        return new JsonResponse(['status' => 'logged out']);
    }

    private function userResponse(?User $user): JsonResponse
    {
        return $user === null
            ? new JsonResponse(['error' => 'Authentication required'], 401)
            : new JsonResponse(['id' => $user->getId(), 'email' => $user->getEmail()]);
    }
}
