<?php

declare(strict_types=1);

namespace App\Enum;

enum ReportCategory: string
{
    case Spam = 'spam';
    case Harassment = 'harassment';
    case Violence = 'violence';
    case SexualContent = 'sexual_content';
    case Other = 'other';
    case ViolentScenes = 'violent_scenes';
    case Hate = 'hate';
    case DangerousActs = 'dangerous_acts';
    case SelfHarmEatingDisorders = 'self_harm_eating_disorders';
    case Misinformation = 'misinformation';
    case ChildAbuse = 'child_abuse';
    case Terrorism = 'terrorism';
    case IllegalContent = 'illegal_content';
}
