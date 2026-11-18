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

    /** @return array{subscribed: bool, followsYou: bool, friends: bool} */
    public function relationship(int $subscriberId, int $authorId): array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT EXISTS(SELECT 1 FROM author_subscription WHERE subscriber_id = :subscriber AND author_id = :author) AS subscribed, EXISTS(SELECT 1 FROM author_subscription WHERE subscriber_id = :author AND author_id = :subscriber) AS follows_you',
            ['subscriber' => $subscriberId, 'author' => $authorId],
        );
        return ['subscribed' => (bool) $row['subscribed'], 'followsYou' => (bool) $row['follows_you'], 'friends' => (bool) $row['subscribed'] && (bool) $row['follows_you']];
    }

    public function countSubscribers(int $authorId): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM author_subscription WHERE author_id = ?',
            [$authorId],
        );
    }

    /** @return list<User> */
    public function findAuthors(User $subscriber, int $limit, ?int $before, bool $friendsOnly = false): array
    {
        $query = $this->createQueryBuilder('subscription')
            ->addSelect('author')
            ->join('subscription.author', 'author')
            ->where('subscription.subscriber = :subscriber')
            ->setParameter('subscriber', $subscriber)
            ->orderBy('author.id', 'DESC')
            ->setMaxResults($limit);
        if ($friendsOnly) {
            $query->andWhere('EXISTS (SELECT reciprocal FROM App\Entity\AuthorSubscription reciprocal WHERE reciprocal.subscriber = author AND reciprocal.author = :subscriber)');
        }
        if ($before !== null) {
            $query->andWhere('author.id < :before')->setParameter('before', $before);
        }
        /** @var list<AuthorSubscription> $subscriptions */
        $subscriptions = $query->getQuery()->getResult();
        return array_map(static fn (AuthorSubscription $subscription): User => $subscription->getAuthor(), $subscriptions);
    }
}
