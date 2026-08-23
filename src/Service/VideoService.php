<?php

namespace App\Service;

use App\DTO\Video\CreateVideoDTO;
use App\Entity\Video;
use App\Repository\VideoRepositoryInterface;

final class VideoService
{
    public function __construct(
        private VideoRepositoryInterface $repository,
    ) {}

     public function getVideo(int $id): ?Video
        {
            return $this->repository->findById($id);
        }

    public function createVideo(CreateVideoDTO $request): Video
    {
        $video = new Video($request->title);

        $this->repository->save($video);

        return $video;
    }

}
