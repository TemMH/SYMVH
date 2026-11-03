<?php

declare(strict_types=1);

namespace App\Message;

final readonly class InspectVideo
{
    public function __construct(public int $videoId) {}
}
