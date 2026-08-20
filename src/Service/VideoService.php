<?php

namespace App\Service;

use App\Entity\Video;
use Psr\Log\LoggerInterface;

final class VideoService
{
    public function __construct(
        private VideoRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}


//    public function getMessage(): string
//    {
//        $this->logger->info('VideoService was called');
//        return 'Video service work';
//    }

    public function find(int $id): ?Video
    {

        $this->logger->info('Finding video', ['id' => $id]);

        return $this->repository->find($id);

    }
}
