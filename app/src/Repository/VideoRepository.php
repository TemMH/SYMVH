<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Video;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Video> */
final class VideoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Video::class);
    }

    public function findOwned(int $id, User $owner): ?Video
    {
        return $this->findOneBy(['id' => $id, 'owner' => $owner]);
    }

    public function findPublic(int $id): ?Video
    {
        return $this->findOneBy(['id' => $id, 'isPublic' => true, 'status' => 'ready']);
    }

    /** @return list<Video> */
    public function findPublicPage(int $limit, ?int $before, ?string $category = null): array
    {
        $query = $this->createQueryBuilder('video')
            ->addSelect('author')
            ->join('video.owner', 'author')
            ->where('video.isPublic = :public')
            ->andWhere('video.status = :status')
            ->setParameter('public', true)
            ->setParameter('status', 'ready')
            ->orderBy('video.id', 'DESC')
            ->setMaxResults($limit);

        if ($before !== null) {
            $query->andWhere('video.id < :before')->setParameter('before', $before);
        }

        if ($category !== null) {
            $query->andWhere('video.category = :category')->setParameter('category', $category);
        }

        return $query->getQuery()->getResult();
    }
}
