<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class DemoMedia
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var')] private readonly string $storage,
        private readonly VideoProcessor $processor,
        private readonly Filesystem $files,
    ) {}

    /** @return array{filename: string, duration: float, bytes: int} */
    public function video(string $slug, string $gradient, string $colors): array
    {
        $filename = $this->name('video-'.$slug).'.bin';
        $base = $this->storage.'/videos/'.$filename;
        $video = $base.'.mp4';
        $thumbnail = $base.'.jpg';
        $source = 'gradients=s=960x540:r=24:d=12:seed=17:n=3:speed=0.023:type='.$gradient.':'.$colors;

        $this->generate($video, [
            '-f', 'lavfi', '-i', $source, '-vf', 'drawgrid=w=80:h=80:t=1:c=white@0.08',
            '-c:v', 'libx264', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-threads', '2',
            '-crf', '23', '-maxrate', '1600k', '-bufsize', '2000k', '-movflags', '+faststart',
        ]);
        $duration = $this->processor->inspect($video) ?? throw new \RuntimeException('Cannot inspect demo video '.$slug);
        if (!is_file($thumbnail)) {
            $this->processor->createThumbnail($base);
        }

        return ['filename' => $filename, 'duration' => $duration, 'bytes' => $this->size($video) + $this->size($thumbnail)];
    }

    /** @return array{avatar: string, cover: string, bytes: int} */
    public function profile(string $slug, string $videoFilename): array
    {
        $avatar = $this->name('avatar-'.$slug).'.jpg';
        $cover = $this->name('cover-'.$slug).'.jpg';
        $avatarPath = $this->storage.'/avatars/'.$avatar;
        $coverPath = $this->storage.'/avatars/'.$cover;
        $video = $this->storage.'/videos/'.$videoFilename.'.mp4';

        $this->generate($avatarPath, ['-ss', '5', '-i', $video, '-vf', 'crop=540:540,scale=256:256', '-frames:v', '1', '-q:v', '4', '-update', '1']);
        $this->generate($coverPath, ['-ss', '3', '-i', $video, '-vf', 'crop=960:280', '-frames:v', '1', '-q:v', '4', '-update', '1']);

        return ['avatar' => $avatar, 'cover' => $cover, 'bytes' => $this->size($avatarPath) + $this->size($coverPath)];
    }

    /** @param list<string> $arguments */
    private function generate(string $path, array $arguments): void
    {
        if (is_file($path)) {
            return;
        }
        $this->files->mkdir(dirname($path), 0770);
        $temporary = $path.'.'.bin2hex(random_bytes(8)).'.tmp.'.pathinfo($path, PATHINFO_EXTENSION);
        try {
            $process = new Process(['ffmpeg', '-nostdin', '-v', 'error', '-filter_threads', '2', ...$arguments, $temporary]);
            $process->mustRun();
            $this->files->rename($temporary, $path);
        } finally {
            $this->files->remove($temporary);
        }
    }

    private function name(string $key): string
    {
        return substr(hash('sha256', 'kpac-demo-v1:'.$key), 0, 32);
    }

    private function size(string $path): int
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            throw new \RuntimeException('Missing or empty demo file: '.$path);
        }

        return $size;
    }
}
