<?php

declare(strict_types=1);


namespace App\Repository;

use App\Entity\Video;

interface VideoRepositoryInterface
{
    public function findById(int $id): ?Video;

    public function save(Video $video): void;
}
