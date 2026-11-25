<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Video;
use App\Message\NotifyVideoSubscribers;
use App\Repository\VideoPublicationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class VideoPublicationService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly VideoStorage $storage, private readonly MessageBusInterface $bus, private readonly VideoPublicationRepository $publications) {}

    public function publish(Video $video, ?bool $showInShorts = null): bool
    {
        return $this->em->getConnection()->transactional(function () use ($video, $showInShorts): bool {
            $this->publications->lockVideo($video->getId());
            $this->em->refresh($video);
            if ($video->getStatus() !== 'ready' || $this->storage->playbackPath($video->getStoredFilename()) === null) return false;
            $video->publish($showInShorts);
            $this->em->flush();
            $publicationId = $this->publications->recordFirst($video->getId());
            if ($publicationId !== null) $this->bus->dispatch(new NotifyVideoSubscribers($publicationId));
            return true;
        });
    }

    public function withdraw(Video $video): void
    {
        $video->withdraw();
        $this->em->flush();
    }
}
