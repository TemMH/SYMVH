<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\Video;
use App\Enum\VideoCategory;
use App\Repository\VideoRepository;
use App\Service\VideoPublicationService;
use App\Service\VideoStorage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class VideoCatalogController
{
    public function __construct(
        private readonly VideoRepository $videos,
        private readonly VideoPublicationService $publication,
        private readonly VideoStorage $storage,
    ) {}

    #[Route('/api/catalog/videos', name: 'api_video_catalog', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $params = $request->query->all();
        $limitValue = $params['limit'] ?? '12';
        $beforeValue = $params['before'] ?? null;
        $category = $params['category'] ?? null;
        $author = $params['author'] ?? null;
        if (!is_string($limitValue) || !ctype_digit($limitValue) || (int) $limitValue < 1 || (int) $limitValue > 50
            || ($beforeValue !== null && (!is_string($beforeValue) || !ctype_digit($beforeValue) || (int) $beforeValue < 1))
            || ($category !== null && (!is_string($category) || VideoCategory::tryFrom($category) === null))
            || ($author !== null && (!is_string($author) || !ctype_digit($author) || (int) $author < 1 || (int) $author > 2147483647))) {
            return new JsonResponse(['error' => 'Invalid pagination'], 400);
        }
        $limit = (int) $limitValue;
        $videos = $this->videos->findPublicPage($limit + 1, $beforeValue === null ? null : (int) $beforeValue, $category, $author === null ? null : (int) $author);
        $hasMore = count($videos) > $limit;
        if ($hasMore) {
            array_pop($videos);
        }
        $nextBefore = $hasMore ? $videos[array_key_last($videos)]->getId() : null;
        return new JsonResponse(['items' => array_map($this->data(...), $videos), 'nextBefore' => $nextBefore]);
    }

    #[Route('/api/catalog/categories', name: 'api_video_categories', methods: ['GET'])]
    public function categories(): JsonResponse
    {
        return new JsonResponse(['items' => array_map(static fn (VideoCategory $category): string => $category->value, VideoCategory::cases())]);
    }

    #[Route('/api/catalog/videos/{id}', name: 'api_public_video', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $video = $this->videos->findPublic($id);
        return $video === null ? new JsonResponse(['error' => 'Video not found'], 404) : new JsonResponse($this->data($video));
    }

    #[Route('/api/catalog/videos/{id}/play', name: 'api_public_video_play', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function play(int $id): Response
    {
        $video = $this->videos->findPublic($id);
        $path = $video === null ? null : $this->storage->playbackPath($video->getStoredFilename());
        if ($path === null) {
            return new JsonResponse(['error' => 'Video not found'], 404);
        }
        return new BinaryFileResponse($path, 200, ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], false);
    }

    #[Route('/api/catalog/videos/{id}/thumbnail', name: 'api_public_video_thumbnail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function thumbnail(int $id): Response
    {
        $video = $this->videos->findPublic($id);
        $path = $video === null ? null : $this->storage->thumbnailPath($video->getStoredFilename());
        if ($path === null) {
            return new JsonResponse(['error' => 'Thumbnail not found'], 404);
        }
        return new BinaryFileResponse($path, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], false);
    }

    #[Route('/api/videos/{id}/publication', name: 'api_video_publication', requirements: ['id' => '\d+'], methods: ['POST', 'DELETE'])]
    public function publication(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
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
        if ($request->isMethod('DELETE')) {
            $this->publication->withdraw($video);
        } elseif (!$this->publication->publish($video)) {
            return new JsonResponse(['error' => 'Video is not ready'], 409);
        }
        return new JsonResponse(['id' => $video->getId(), 'isPublic' => $video->isPublic()]);
    }

    private function data(Video $video): array
    {
        $author = $video->getOwner();
        return [
            'id' => $video->getId(),
            'title' => $video->getTitle(),
            'description' => $video->getDescription(),
            'category' => $video->getCategory(),
            'durationSeconds' => $video->getDurationSeconds(),
            'viewCount' => $video->getViewCount(),
            'author' => ['id' => $author->getId(), 'displayName' => $author->getDisplayName()],
            'playUrl' => '/api/catalog/videos/'.$video->getId().'/play',
            'thumbnailUrl' => $this->storage->thumbnailPath($video->getStoredFilename()) === null ? null : '/api/catalog/videos/'.$video->getId().'/thumbnail',
        ];
    }
}
