<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Video;
use Doctrine\ORM\EntityManagerInterface;

final class VideoPublicationService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly VideoStorage $storage) {}

    public function publish(Video $video): bool
    {
        if ($video->getStatus() !== 'ready' || $this->storage->playbackPath($video->getStoredFilename()) === null) {
            return false;
        }
        $video->publish();
        $this->em->flush();
        return true;
    }

    public function withdraw(Video $video): void
    {
        $video->withdraw();
        $this->em->flush();
    }
}
