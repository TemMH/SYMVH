<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuthorSubscription;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AuthorSubscription> */
final class AuthorSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthorSubscription::class);
    }

    public function subscribe(int $subscriberId, int $authorId): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO author_subscription (subscriber_id, author_id) VALUES (?, ?) ON CONFLICT (subscriber_id, author_id) DO NOTHING',
            [$subscriberId, $authorId],
        );
    }

    public function unsubscribe(int $subscriberId, int $authorId): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'DELETE FROM author_subscription WHERE subscriber_id = ? AND author_id = ?',
            [$subscriberId, $authorId],
        );
    }

    public function isSubscribed(int $subscriberId, int $authorId): bool
    {
        return $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM author_subscription WHERE subscriber_id = ? AND author_id = ?',
            [$subscriberId, $authorId],
        ) !== false;
    }

    public function countSubscribers(int $authorId): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM author_subscription WHERE author_id = ?',
            [$authorId],
        );
    }

    /** @return list<User> */
    public function findAuthors(User $subscriber, int $limit, ?int $before): array
    {
        $query = $this->createQueryBuilder('subscription')
            ->addSelect('author')
            ->join('subscription.author', 'author')
            ->where('subscription.subscriber = :subscriber')
            ->setParameter('subscriber', $subscriber)
            ->orderBy('author.id', 'DESC')
            ->setMaxResults($limit);
        if ($before !== null) {
            $query->andWhere('author.id < :before')->setParameter('before', $before);
        }
        /** @var list<AuthorSubscription> $subscriptions */
        $subscriptions = $query->getQuery()->getResult();
        return array_map(static fn (AuthorSubscription $subscription): User => $subscription->getAuthor(), $subscriptions);
    }
}
