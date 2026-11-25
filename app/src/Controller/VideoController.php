<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\Video;
use App\Enum\VideoCategory;
use App\Repository\VideoRepository;
use App\Service\VideoService;
use App\Service\VideoStorage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class VideoController
{
    public function __construct(
        private readonly VideoService $videos,
        private readonly VideoRepository $repository,
        private readonly VideoStorage $storage,
    ) {}

    #[Route('/api/me/videos', name: 'api_my_videos', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        $params = $request->query->all();
        $limit = $params['limit'] ?? '12';
        $before = $params['before'] ?? null;
        if (!is_string($limit) || !ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 50
            || ($before !== null && (!is_string($before) || !ctype_digit($before) || (int) $before < 1 || (int) $before > 2147483647))) {
            return new JsonResponse(['error' => 'Invalid pagination'], 400);
        }
        $videos = $this->repository->findOwnedPage($user, (int) $limit + 1, $before === null ? null : (int) $before);
        $hasMore = count($videos) > (int) $limit;
        if ($hasMore) {
            array_pop($videos);
        }
        return new JsonResponse([
            'items' => array_map($this->data(...), $videos),
            'nextBefore' => $hasMore ? $videos[array_key_last($videos)]->getId() : null,
        ]);
    }

    #[Route('/api/videos', name: 'api_upload_video', methods: ['POST'])]
    public function upload(Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, #[Autowire('%env(bool:DEMO_MODE)%')] bool $demoMode): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if ($demoMode) {
            return new JsonResponse(['error' => 'Video uploads are disabled in this demo'], 403);
        }
        if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $title = $request->request->get('title');
        $file = $request->files->get('video');
        $values = $request->request->all();
        $description = $values['description'] ?? null;
        $category = $values['category'] ?? null;
        if (
            !is_string($title) || trim($title) === '' || mb_strlen(trim($title)) > 120
            || !$file instanceof UploadedFile || !$file->isValid()
            || $file->getSize() > 500 * 1024 * 1024
            || !in_array($file->getMimeType(), ['video/mp4', 'video/webm', 'video/x-matroska'], true)
            || ($description !== null && (!is_string($description) || mb_strlen($description) > 5000))
            || ($category !== null && (!is_string($category) || VideoCategory::tryFrom($category) === null))
        ) {
            return new JsonResponse(['error' => 'Invalid title or video file'], 422);
        }
        $video = $this->videos->upload($user, trim($title), $file, $description, $category);
        return new JsonResponse($this->data($video), 202);
    }

    #[Route('/api/videos/{id}', name: 'api_video_status', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function status(int $id, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        $video = $this->repository->findOwned($id, $user);
        if ($video === null) {
            return new JsonResponse(['error' => 'Video not found'], 404);
        }
        return new JsonResponse($this->data($video));
    }

    #[Route('/api/videos/{id}/play', name: 'api_video_play', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function play(int $id, #[CurrentUser] ?User $user): Response
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        $video = $this->repository->findOwned($id, $user);
        if ($video === null) {
            return new JsonResponse(['error' => 'Video not found'], 404);
        }
        if ($video->getStatus() !== 'ready') {
            return new JsonResponse(['error' => 'Video is not ready'], 409);
        }
        $path = $this->storage->playbackPath($video->getStoredFilename());
        if ($path === null) {
            return new JsonResponse(['error' => 'Video file not found'], 404);
        }
        return new BinaryFileResponse($path, 200, ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], false);
    }

    #[Route('/api/videos/{id}/retry', name: 'api_video_retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
        $video = $this->repository->findOwned($id, $user);
        if ($video === null) {
            return new JsonResponse(['error' => 'Video not found'], 404);
        }
        if (!in_array($video->getStatus(), ['invalid', 'failed', 'validated'], true)) {
            return new JsonResponse(['error' => 'Video cannot be retried'], 409);
        }
        $this->videos->retry($video);
        return new JsonResponse($this->data($video), 202);
    }

    private function data(Video $video): array
    {
        return ['id' => $video->getId(), 'title' => $video->getTitle(), 'description' => $video->getDescription(), 'category' => $video->getCategory(), 'status' => $video->getStatus(), 'durationSeconds' => $video->getDurationSeconds(), 'isPublic' => $video->isPublic(), 'showInShorts' => $video->showInShorts(), 'canShowInShorts' => $video->canShowInShorts()];
    }
}
