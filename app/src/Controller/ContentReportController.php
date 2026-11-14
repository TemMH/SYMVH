<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\ReportCategory;
use App\Repository\ContentReportRepository;
use App\Repository\VideoRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ContentReportController
{
    public function __construct(private readonly VideoRepository $videos, private readonly ContentReportRepository $reports) {}

    #[Route('/api/catalog/videos/{id}/reports', name: 'api_video_report', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function video(int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, RateLimiterFactoryInterface $contentReportAccountLimiter): JsonResponse
    {
        return $this->submit($id, null, $request, $user, $csrf, $contentReportAccountLimiter);
    }

    #[Route('/api/catalog/videos/{id}/comments/{commentId}/reports', name: 'api_comment_report', requirements: ['id' => '\d+', 'commentId' => '\d+'], methods: ['POST'])]
    public function comment(int $id, int $commentId, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf, RateLimiterFactoryInterface $contentReportAccountLimiter): JsonResponse
    {
        return $this->submit($id, $commentId, $request, $user, $csrf, $contentReportAccountLimiter);
    }

    private function submit(int $id, ?int $commentId, Request $request, ?User $user, CsrfTokenManagerInterface $csrf, RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        if (!$csrf->isTokenValid(new CsrfToken('video', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        $video = $this->videos->findPublic($id);
        if ($video === null) return new JsonResponse(['error' => 'Video not found'], 404);
        $authorId = $commentId === null ? $video->getOwner()->getId() : $this->reports->commentAuthor($id, $commentId);
        if ($authorId === null) return new JsonResponse(['error' => 'Content not found'], 404);
        $reporterId = $user->getId();
        if ($reporterId === null) throw new \LogicException('User must have an ID');
        if ($reporterId === $authorId) return new JsonResponse(['error' => 'Cannot report your own content'], 422);
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data)) return new JsonResponse(['error' => 'Invalid report'], 422);
        $reason = $data['reason'] ?? '';
        $category = $data['category'] ?? 'other';
        if (!is_string($reason) || mb_strlen(trim($reason)) > 500 || (!array_key_exists('category', $data) && trim($reason) === '')
            || !is_string($category) || ReportCategory::tryFrom($category) === null) {
            return new JsonResponse(['error' => 'Invalid report details'], 422);
        }
        $limit = $limiter->create((string) $reporterId)->consume();
        if (!$limit->isAccepted()) return new JsonResponse(['error' => 'Too many reports'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        $created = $commentId === null
            ? $this->reports->reportVideo($id, $reporterId, $category, trim($reason))
            : $this->reports->reportComment($id, $commentId, $reporterId, $category, trim($reason));
        return $created ? new JsonResponse(['created' => true], 201) : new JsonResponse(['error' => 'Already reported or unavailable'], 409);
    }
}
