<?php

namespace App\Services\Video;

use Symfony\Component\Process\Process;

final class MediaBinaries
{
    public function ffmpeg(): string
    {
        return $this->resolve(config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg'), 'ffmpeg');
    }

    public function ffprobe(): string
    {
        return $this->resolve(config('laravel-ffmpeg.ffprobe.binaries', 'ffprobe'), 'ffprobe');
    }

    public function ffmpegVersion(): ?string
    {
        return $this->versionLine($this->ffmpeg());
    }

    public function ffprobeVersion(): ?string
    {
        return $this->versionLine($this->ffprobe());
    }

    public function ffmpegExists(): bool
    {
        return $this->exists($this->ffmpeg());
    }

    public function ffprobeExists(): bool
    {
        return $this->exists($this->ffprobe());
    }

    public function exists(string $binary): bool
    {
        if ($binary === '') {
            return false;
        }

        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();

        return $process->isSuccessful();
    }

    public function versionLine(string $binary): ?string
    {
        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();
        if (! $process->isSuccessful()) {
            return null;
        }

        $line = strtok($process->getOutput(), "\n");

        return $line !== false ? trim($line) : null;
    }

    private function resolve(mixed $configured, string $fallback): string
    {
        if (is_array($configured)) {
            return (string) ($configured[0] ?? $fallback);
        }

        $value = trim((string) $configured);

        return $value !== '' ? $value : $fallback;
    }
}
