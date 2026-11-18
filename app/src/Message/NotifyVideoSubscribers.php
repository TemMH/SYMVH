<?php

declare(strict_types=1);

namespace App\Message;

final readonly class NotifyVideoSubscribers
{
    public function __construct(public int $publicationId, public int $afterUserId = 0) {}
}
