<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Video;
use App\Message\InspectVideo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

#[AsEventListener(event: WorkerMessageFailedEvent::class, priority: -200)]
final class VideoFailureListener
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if (!$message instanceof InspectVideo || $event->willRetry()) { return; }
        $video = $this->em->find(Video::class, $message->videoId);
        if ($video instanceof Video && in_array($video->getStatus(), ['queued', 'processing'], true)) {
            $video->markFailed();
            $this->em->flush();
        }
    }
}
