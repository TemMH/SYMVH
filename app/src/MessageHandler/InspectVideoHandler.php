<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Video;
use App\Message\InspectVideo;
use App\Service\VideoProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class InspectVideoHandler
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly VideoProcessor $processor, #[Autowire('%kernel.project_dir%/var/videos')] private readonly string $directory) {}

    public function __invoke(InspectVideo $message): void
    {
        $video = $this->em->find(Video::class, $message->videoId);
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
