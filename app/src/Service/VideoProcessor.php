<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Process\Process;

final class VideoProcessor
{
    public function inspect(string $path): ?int
    {
        $process = new Process(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $path]);
        $process->setTimeout(60);
        $process->run();
        $result = $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
        $duration = is_array($result) ? ($result['format']['duration'] ?? null) : null;
        $streams = is_array($result) && is_array($result['streams'] ?? null) ? $result['streams'] : [];
        $hasVideo = false;
        foreach ($streams as $stream) {
            if (is_array($stream) && ($stream['codec_type'] ?? null) === 'video') {
                $hasVideo = true;
                break;
            }
        }
        if (!$hasVideo || !is_numeric($duration) || (float) $duration <= 0 || (float) $duration > 900) {
            return null;
        }
        return (int) ceil((float) $duration);
    }

    public function transcode(string $path): void
    {
        $output = $path.'.mp4';
        $temporary = $output.'.'.bin2hex(random_bytes(8)).'.tmp.mp4';
        try {
            $process = new Process(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-i', $path, '-map', '0:v:0', '-map', '0:a:0?', '-c:v', 'libx264', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-movflags', '+faststart', '-threads', '2', '-f', 'mp4', $temporary]);
            $process->setTimeout(1800);
            $process->mustRun();
            if (!rename($temporary, $output)) {
                throw new \RuntimeException('Cannot store processed video');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function createThumbnail(string $path): void
    {
        $output = $path.'.jpg';
        $temporary = $output.'.'.bin2hex(random_bytes(8)).'.tmp.jpg';
        try {
            $process = new Process(['ffmpeg', '-nostdin', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-i', $path.'.mp4', '-frames:v', '1', '-vf', "scale=w='min(640,iw)':h=-2", '-q:v', '3', '-update', '1', $temporary]);
            $process->setTimeout(60);
            $process->mustRun();
            if (!rename($temporary, $output)) {
                throw new \RuntimeException('Cannot store video thumbnail');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
