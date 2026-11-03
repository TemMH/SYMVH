<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AvatarStorage
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/avatars')] private readonly string $directory,
        private readonly LoggerInterface $logger,
    ) {}

    public function store(UploadedFile $file): ?string
    {
        if (!$file->isValid() || $file->getSize() > 2 * 1024 * 1024) {
            return null;
        }
        $image = @getimagesize($file->getPathname());
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
        if ($image === false || !isset($extensions[$image[2]]) || $image[0] > 4096 || $image[1] > 4096) {
            return null;
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Cannot create avatar directory');
        }
        $filename = bin2hex(random_bytes(16)).'.'.$extensions[$image[2]];
        $file->move($this->directory, $filename);
        return $filename;
    }

    public function path(?string $filename): ?string
    {
        if ($filename === null || !preg_match('/\A[a-f0-9]{32}\.(jpg|png)\z/', $filename)) {
            return null;
        }
        $path = $this->directory.'/'.$filename;
        return is_file($path) ? $path : null;
    }

    public function remove(?string $filename): void
    {
        $path = $this->path($filename);
        if ($path === null) {
            return;
        }
        try {
            if (!unlink($path)) {
                $this->logger->warning('Could not remove an old avatar', ['filename' => $filename]);
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Could not remove an old avatar', ['filename' => $filename, 'exception' => $error]);
        }
    }
}
