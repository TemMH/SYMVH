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
        return $this->findOneBy(['id' => $id, 'isPublic' => true, 'status' => 'ready', 'moderatedAt' => null]);
    }

    /** @param list<int> $ids
     *  @return array<int, Video>
     */
    public function findPublicByIds(array $ids): array
    {
        if ($ids === []) return [];
        $videos = $this->createQueryBuilder('video')->addSelect('author')->join('video.owner', 'author')
            ->where('video.id IN (:ids)')->andWhere('video.isPublic = true')->andWhere("video.status = 'ready'")
            ->andWhere('video.moderatedAt IS NULL')->setParameter('ids', $ids)->getQuery()->getResult();
        $result = [];
        foreach ($videos as $video) $result[$video->getId()] = $video;
        return $result;
    }

    public function countPublicByAuthor(User $author): int
    {
        return $this->count(['owner' => $author, 'isPublic' => true, 'status' => 'ready', 'moderatedAt' => null]);
    }

    /** @return list<Video> */
    public function findOwnedPage(User $owner, int $limit, ?int $before): array
    {
        $query = $this->createQueryBuilder('video')
            ->where('video.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('video.id', 'DESC')
            ->setMaxResults($limit);
        if ($before !== null) {
            $query->andWhere('video.id < :before')->setParameter('before', $before);
        }
        return $query->getQuery()->getResult();
    }

    /** @return list<Video> */
    public function findPublicPage(int $limit, ?int $before, ?string $category = null, ?int $authorId = null): array
    {
        $query = $this->createQueryBuilder('video')
            ->addSelect('author')
            ->join('video.owner', 'author')
            ->where('video.isPublic = :public')
            ->andWhere('video.status = :status')
            ->andWhere('video.moderatedAt IS NULL')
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

        if ($authorId !== null) {
            $query->andWhere('author.id = :authorId')->setParameter('authorId', $authorId);
        }

        return $query->getQuery()->getResult();
    }
}
