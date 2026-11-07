<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Entity\Video;
use App\Message\InspectVideo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\MessageBusInterface;

final class VideoService
{
    public function __construct(
        private readonly VideoStorage $storage,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $bus,
    ) {}

    public function upload(User $user, string $title, UploadedFile $file, ?string $description = null, ?string $category = null): Video
    {
        $filename = $this->storage->store($file);
        try {
            $video = new Video($user, $title, $filename, $description, $category);
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($video): void {
                $em->persist($video);
                $em->flush();
                $id = $video->getId();
                if ($id === null) { throw new \LogicException('Video has no ID'); }
                $this->bus->dispatch(new InspectVideo($id));
            });
            return $video;
        } catch (\Throwable $error) {
            $this->storage->removeOriginal($filename);
            throw $error;
        }
    }

    public function retry(Video $video): void
    {
        $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($video): void {
            $id = $video->getId();
            if ($id === null) { throw new \LogicException('Video has no ID'); }
            $video->markQueued();
            $em->flush();
            $this->bus->dispatch(new InspectVideo($id));
        });
    }

    public function updateDetails(Video $video, string $title, ?string $description, ?string $category): void
    {
        $video->updateDetails($title, $description, $category);
        $this->em->flush();
    }
}
