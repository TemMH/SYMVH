<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\Entity\Video;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class VideoFormatTest extends TestCase
{
    #[TestWith([59.999, true])]
    #[TestWith([60.0, false])]
    #[TestWith([60.001, false])]
    public function testShortEligibilityUsesMeasuredDuration(float $seconds, bool $eligible): void
    {
        $video = new Video(new User('shorts@example.org', 'test'), 'Clip', str_repeat('a', 32).'.bin');
        $video->markReady($seconds);

        self::assertSame($eligible, $video->canShowInShorts());
        self::assertFalse($video->showInShorts(), 'The author has to opt into the Shorts feed.');

        if (!$eligible) {
            $this->expectException(\DomainException::class);
        }
        $video->publish(true);
        self::assertTrue($video->showInShorts());
    }
}
