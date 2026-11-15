<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\ModerationRepository;
use App\Service\ModerationService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ModerationController
{
    public function __construct(private readonly ModerationRepository $reports, private readonly ModerationService $moderation) {}

    #[Route('/api/moderation/reports', name: 'api_moderation_reports', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        if ($error = $this->accessError($user)) return $error;
        $status = $request->query->get('status', 'pending');
        if (!in_array($status, ['pending', 'hidden', 'dismissed'], true)) return new JsonResponse(['error' => 'Invalid status'], 400);
        $page = $request->query->get('page', '1');
        if (!ctype_digit($page) || (int) $page < 1 || (int) $page > 100000) return new JsonResponse(['error' => 'Invalid page'], 400);
        $sort = $request->query->get('sort', 'recent');
        if (!in_array($sort, ['recent', 'count'], true)) return new JsonResponse(['error' => 'Invalid sort'], 400);
        $items = $this->reports->reports($status, (int) $page, $sort);
        $hasMore = count($items) > 50;
        if ($hasMore) array_pop($items);
        return new JsonResponse(['items' => $items, 'hasMore' => $hasMore]);
    }

    #[Route('/api/moderation/reports/{type}/{id}', name: 'api_moderation_review', requirements: ['type' => 'video|comment', 'id' => '\d+'], methods: ['POST'])]
    public function review(string $type, int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($error = $this->accessError($user)) return $error;
        if (!$csrf->isTokenValid(new CsrfToken('moderation', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data) || !in_array($data['decision'] ?? null, ['hide', 'dismiss'], true)) return new JsonResponse(['error' => 'Invalid decision'], 422);
        $explanation = $data['explanation'] ?? null;
        if ($explanation !== null && (!is_string($explanation) || mb_strlen($explanation) > 1000)) return new JsonResponse(['error' => 'Invalid explanation'], 422);
        $explanation = is_string($explanation) && trim($explanation) !== '' ? trim($explanation) : null;
        if (!$this->moderation->review($type, $id, $data['decision'], $user->getId(), $explanation)) return new JsonResponse(['error' => 'Report not found or already reviewed'], 409);
        return new JsonResponse(['status' => 'reviewed']);
    }

    #[Route('/api/moderation/content/{type}/{id}/restore', name: 'api_moderation_restore', requirements: ['type' => 'video|comment', 'id' => '\d+'], methods: ['POST'])]
    public function restore(string $type, int $id, Request $request, #[CurrentUser] ?User $user, CsrfTokenManagerInterface $csrf): JsonResponse
    {
        if ($error = $this->accessError($user)) return $error;
        if (!$csrf->isTokenValid(new CsrfToken('moderation', (string) $request->headers->get('X-CSRF-Token')))) return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
        if (!$this->moderation->restore($type, $id, $user->getId())) return new JsonResponse(['error' => 'Hidden content not found'], 404);
        return new JsonResponse(['status' => 'restored']);
    }

    private function accessError(?User $user): ?JsonResponse
    {
        if ($user === null) return new JsonResponse(['error' => 'Authentication required'], 401);
        if (!in_array('ROLE_MODERATOR', $user->getRoles(), true)) return new JsonResponse(['error' => 'Moderator access required'], 403);
        return null;
    }
}
