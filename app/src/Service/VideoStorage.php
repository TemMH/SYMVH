<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class VideoStorage
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/videos')] private readonly string $directory) {}

    public function store(UploadedFile $file): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create video directory');
        }

        $filename = bin2hex(random_bytes(16)).'.bin';
        $file->move($this->directory, $filename);
        return $filename;
    }

    public function removeOriginal(string $filename): void
    {
        @unlink($this->directory.'/'.$filename);
    }

    public function playbackPath(string $filename): ?string
    {
        if (!preg_match('/\A[a-f0-9]{32}\.bin\z/', $filename)) {
            return null;
        }

        $path = $this->directory.'/'.$filename.'.mp4';
        return is_file($path) ? $path : null;
    }

    public function thumbnailPath(string $filename): ?string
    {
        if (!preg_match('/\A[a-f0-9]{32}\.bin\z/', $filename)) {
            return null;
        }
        $path = $this->directory.'/'.$filename.'.jpg';
        return is_file($path) ? $path : null;
    }
}
