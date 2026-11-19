<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AuthorSubscriptionRepository;
use App\Repository\VideoRepository;
use App\Repository\VideoEngagementRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class StudioController
{
    public function __construct(
        private readonly VideoRepository $videos,
        private readonly AuthorSubscriptionRepository $subscriptions,
        private readonly VideoEngagementRepository $engagement,
    ) {}

    #[Route('/api/me/studio', name: 'api_my_studio', methods: ['GET'])]
    public function overview(#[CurrentUser] ?User $user): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }
        $id = $user->getId();
        if ($id === null) {
            throw new \LogicException('User must have an ID');
        }
        return new JsonResponse([
            'videoCount' => $this->videos->count(['owner' => $user]),
            'publishedCount' => $this->videos->countPublicByAuthor($user),
            'failedCount' => $this->videos->count(['owner' => $user, 'status' => 'failed']) + $this->videos->count(['owner' => $user, 'status' => 'invalid']),
            'subscriberCount' => $this->subscriptions->countSubscribers($id),
            'viewCount' => $this->engagement->authorViews($id),
        ]);
    }
}
