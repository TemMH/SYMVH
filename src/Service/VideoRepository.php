<?php

declare(strict_types=1);


namespace App\Service;

use App\Entity\Video;

final class VideoRepository implements VideoRepositoryInterface
{

    public function find(int $id): ?Video
    {
        if($id !== 42){
            return null;
        }

        return new Video(
            42,
            'ddd'
        );
    }
}
