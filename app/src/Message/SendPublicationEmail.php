<?php

declare(strict_types=1);

namespace App\Message;

final readonly class SendPublicationEmail
{
    public function __construct(public int $notificationId) {}
}
