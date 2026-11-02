<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProfileController
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/avatars')] private readonly string $avatarDirectory) {}

    #[Route('/api/users/{id}/profile', name: 'api_public_profile', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function publicProfile(int $id, EntityManagerInterface $em): JsonResponse
    {
        $user = $em->getRepository(User::class)->find($id);
        return $user instanceof User ? new JsonResponse($this->profile($user)) : new JsonResponse(['error' => 'Profile not found'], 404);
    }

    #[Route('/api/me/profile', name: 'api_edit_profile', methods: ['PATCH'])]
    public function edit(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, EntityManagerInterface $em): JsonResponse
    {
        if ($user === null) { return new JsonResponse(['error' => 'Authentication required'], 401); }
        if (!$csrf->isTokenValid(new CsrfToken('profile', (string) $request->headers->get('X-CSRF-Token')))) { return new JsonResponse(['error' => 'Invalid CSRF token'], 403); }
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data) || !is_string($data['displayName'] ?? null) || (isset($data['bio']) && !is_string($data['bio']))) { return new JsonResponse(['error' => 'Invalid profile'], 422); }
        $name = trim($data['displayName']);
        $bio = $data['bio'] ?? null;
        if ($name === '' || mb_strlen($name) > 80 || ($bio !== null && mb_strlen($bio) > 2000)) { return new JsonResponse(['error' => 'Invalid profile'], 422); }
        $user->setProfile($name, $bio);
        $em->flush();
        return new JsonResponse($this->profile($user));
    }

    #[Route('/api/me/avatar', name: 'api_upload_avatar', methods: ['POST'])]
    public function upload(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, EntityManagerInterface $em): JsonResponse
    {
        if ($user === null) { return new JsonResponse(['error' => 'Authentication required'], 401); }
        if (!$csrf->isTokenValid(new CsrfToken('profile', (string) $request->headers->get('X-CSRF-Token')))) { return new JsonResponse(['error' => 'Invalid CSRF token'], 403); }
        $file = $request->files->get('avatar');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile || !$file->isValid() || $file->getSize() > 2 * 1024 * 1024) { return new JsonResponse(['error' => 'Invalid avatar'], 422); }
        $image = @getimagesize($file->getPathname());
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
        if ($image === false || !isset($extensions[$image[2]]) || $image[0] > 4096 || $image[1] > 4096) { return new JsonResponse(['error' => 'Invalid avatar'], 422); }
        if (!is_dir($this->avatarDirectory) && !mkdir($this->avatarDirectory, 0770, true) && !is_dir($this->avatarDirectory)) { throw new \RuntimeException('Cannot create avatar directory'); }
        $oldName = $user->getAvatarFilename();
        $name = bin2hex(random_bytes(16)).'.'.$extensions[$image[2]];
        $file->move($this->avatarDirectory, $name);
        $user->setAvatarFilename($name);
        $em->flush();
        if ($oldName !== null && preg_match('/\A[a-f0-9]{32}\.(jpg|png)\z/', $oldName)) { @unlink($this->avatarDirectory.'/'.$oldName); }
        return new JsonResponse($this->profile($user));
    }

    #[Route('/api/users/{id}/avatar', name: 'api_public_avatar', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function avatar(int $id, EntityManagerInterface $em): Response
    {
        $user = $em->getRepository(User::class)->find($id);
        $name = $user instanceof User ? $user->getAvatarFilename() : null;
        if ($name === null || !preg_match('/\A[a-f0-9]{32}\.(jpg|png)\z/', $name) || !is_file($this->avatarDirectory.'/'.$name)) { return new JsonResponse(['error' => 'Avatar not found'], 404); }
        return new BinaryFileResponse($this->avatarDirectory.'/'.$name, 200, ['Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function profile(User $user): array
    {
        return ['id' => $user->getId(), 'displayName' => $user->getDisplayName(), 'bio' => $user->getBio(), 'avatarUrl' => $user->getAvatarFilename() === null ? null : '/api/users/'.$user->getId().'/avatar'];
    }
}
