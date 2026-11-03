<?php

declare(strict_types=1);

namespace App\Enum;

enum VideoCategory: string
{
    case Sport = 'sport';
    case Games = 'games';
    case Economy = 'economy';
    case Transport = 'transport';
}
