<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Video;
use App\Message\InspectVideo;
use App\Repository\VideoProcessingLock;
use App\Service\VideoProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

#[AsMessageHandler]
final class InspectVideoHandler
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly VideoProcessor $processor, private readonly VideoProcessingLock $lock, #[Autowire('%kernel.project_dir%/var/videos')] private readonly string $directory) {}

    public function __invoke(InspectVideo $message): void
    {
        if (!$this->lock->acquire($message->videoId)) throw new RecoverableMessageHandlingException('Video is already being processed', retryDelay: 30000);
        try { $this->process($message); }
        finally { $this->lock->release($message->videoId); }
    }

    private function process(InspectVideo $message): void
    {
        $video = $this->em->find(Video::class, $message->videoId);
        if ($video instanceof Video) $this->em->refresh($video);
        if (!$video instanceof Video || !in_array($video->getStatus(), ['queued', 'processing'], true)) { return; }
        $path = $this->directory.'/'.$video->getStoredFilename();
        if (!is_file($path)) { throw new \RuntimeException('Video file is unavailable'); }
        $duration = $this->processor->inspect($path);
        if ($duration === null) {
            $video->markInvalid();
            $this->em->flush();
            return;
        }

        $video->markProcessing();
        $this->em->flush();
        $this->processor->transcode($path);
        $this->processor->createThumbnail($path);
        $video->markReady($duration);
        $this->em->flush();
    }
}
