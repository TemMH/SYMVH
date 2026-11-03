<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\AuthorSubscriptionRepository;

final class AuthorSubscriptionService
{
    public function __construct(private readonly AuthorSubscriptionRepository $subscriptions) {}

    public function subscribe(User $subscriber, User $author): bool
    {
        $subscriberId = $subscriber->getId();
        $authorId = $author->getId();
        if ($subscriberId === null || $authorId === null) {
            throw new \LogicException('Users must be saved before subscribing');
        }
        if ($subscriberId === $authorId) {
            return false;
        }
        $this->subscriptions->subscribe($subscriberId, $authorId);
        return true;
    }
}
