<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

final class VideoService
{
    public function __construct(
        private VideoRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}


    public function getMessage(): string
    {
        $this->logger->info('VideoService was called');
        return 'Video service work';
    }
}
