<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\VideoCategory;
use App\Repository\VideoRepository;
use App\Service\VideoService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class VideoDetailsController
{
    public function __construct(private readonly VideoRepository $videos, private readonly VideoService $service) {}

    #[Route('/api/videos/{id}', name: 'api_video_update_details', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function update(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $video = $this->videos->findOwned($id, $user);
        if ($video === null) {
            return new JsonResponse(['error' => 'Video not found'], 404);
        }
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }
        if (!is_array($data) || !is_string($data['title'] ?? null)
            || !array_key_exists('description', $data) || ($data['description'] !== null && !is_string($data['description']))
            || !array_key_exists('category', $data) || ($data['category'] !== null && !is_string($data['category']))) {
            return new JsonResponse(['error' => 'Invalid video details'], 422);
        }
        $title = trim($data['title']);
        $description = $data['description'];
        $category = $data['category'];
        if ($title === '' || mb_strlen($title) > 120
            || ($description !== null && mb_strlen($description) > 5000)
            || ($category !== null && VideoCategory::tryFrom($category) === null)) {
            return new JsonResponse(['error' => 'Invalid video details'], 422);
        }
        $this->service->updateDetails($video, $title, $description, $category);
        return new JsonResponse([
            'id' => $video->getId(), 'title' => $video->getTitle(), 'description' => $video->getDescription(),
            'category' => $video->getCategory(), 'status' => $video->getStatus(), 'isPublic' => $video->isPublic(),
        ]);
    }
}
