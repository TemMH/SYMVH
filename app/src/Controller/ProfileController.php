<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Repository\AuthorSubscriptionRepository;
use App\Repository\VideoRepository;
use App\Service\AvatarStorage;
use App\Service\ProfileService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProfileController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly ProfileService $profiles,
        private readonly AvatarStorage $avatars,
        private readonly AuthorSubscriptionRepository $subscriptions,
        private readonly VideoRepository $videos,
        #[Autowire('%env(bool:DEMO_MODE)%')] private readonly bool $demoMode,
    ) {}

    #[Route('/api/users/{id}/profile', name: 'api_public_profile', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function publicProfile(int $id): JsonResponse
    {
        $user = $this->users->find($id);
        return $user instanceof User ? new JsonResponse($this->profile($user)) : new JsonResponse(['error' => 'Profile not found'], 404);
    }

    #[Route('/api/me/profile', name: 'api_edit_profile', methods: ['PATCH'])]
    public function edit(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if (!$csrf->isTokenValid(new CsrfToken('profile', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }
        if (!is_array($data) || !is_string($data['displayName'] ?? null) || (isset($data['bio']) && !is_string($data['bio']))) {
            return new JsonResponse(['error' => 'Invalid profile'], 422);
        }
        $name = trim($data['displayName']);
        $bio = $data['bio'] ?? null;
        if ($name === '' || mb_strlen($name) > 80 || ($bio !== null && mb_strlen($bio) > 2000)) {
            return new JsonResponse(['error' => 'Invalid profile'], 422);
        }
        $this->profiles->update($user, $name, $bio);
        return new JsonResponse($this->profile($user));
    }

    #[Route('/api/me/avatar', name: 'api_upload_avatar', methods: ['POST'])]
    public function upload(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if ($this->demoMode) {
            return new JsonResponse(['error' => 'Profile image uploads are disabled in the public demo'], 403);
        }
        if (!$csrf->isTokenValid(new CsrfToken('profile', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $file = $request->files->get('avatar');
        if (!$file instanceof UploadedFile || !$this->profiles->updateAvatar($user, $file)) {
            return new JsonResponse(['error' => 'Invalid avatar'], 422);
        }
        return new JsonResponse($this->profile($user));
    }

    #[Route('/api/me/cover', name: 'api_upload_cover', methods: ['POST'])]
    public function uploadCover(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if ($this->demoMode) {
            return new JsonResponse(['error' => 'Profile image uploads are disabled in the public demo'], 403);
        }
        if (!$csrf->isTokenValid(new CsrfToken('profile', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $file = $request->files->get('cover');
        if (!$file instanceof UploadedFile || !$this->profiles->updateCover($user, $file)) {
            return new JsonResponse(['error' => 'Invalid cover'], 422);
        }
        return new JsonResponse($this->profile($user));
    }

    #[Route('/api/users/{id}/cover', name: 'api_public_cover', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function cover(int $id): Response
    {
        $user = $this->users->find($id);
        $name = $user instanceof User ? $user->getCoverFilename() : null;
        $path = $this->avatars->path($name);
        if ($path === null || $name === null) {
            return new JsonResponse(['error' => 'Cover not found'], 404);
        }
        return new BinaryFileResponse($path, 200, ['Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    #[Route('/api/users/{id}/avatar', name: 'api_public_avatar', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function avatar(int $id): Response
    {
        $user = $this->users->find($id);
        $name = $user instanceof User ? $user->getAvatarFilename() : null;
        $path = $this->avatars->path($name);
        if ($path === null || $name === null) {
            return new JsonResponse(['error' => 'Avatar not found'], 404);
        }
        return new BinaryFileResponse($path, 200, ['Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function profile(User $user): array
    {
        $id = $user->getId();
        if ($id === null) {
            throw new \LogicException('User must have an ID');
        }
        return ['id' => $id, 'displayName' => $user->getDisplayName(), 'bio' => $user->getBio(), 'avatarUrl' => $user->getAvatarFilename() === null ? null : '/api/users/'.$id.'/avatar', 'coverUrl' => $user->getCoverFilename() === null ? null : '/api/users/'.$id.'/cover', 'subscriberCount' => $this->subscriptions->countSubscribers($id), 'videoCount' => $this->videos->countPublicByAuthor($user)];
    }
}
