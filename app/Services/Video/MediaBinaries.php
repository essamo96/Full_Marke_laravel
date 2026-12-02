<?php

namespace App\Services\Video;

use Symfony\Component\Process\Process;

final class MediaBinaries
{
    public function ffmpeg(): string
    {
        return $this->configuredPath('ffmpeg_path', 'FFMPEG_PATH');
    }

    public function ffprobe(): string
    {
        return $this->configuredPath('ffprobe_path', 'FFPROBE_PATH');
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

    public function assertAvailable(): void
    {
        foreach (['ffmpeg' => $this->ffmpeg(), 'ffprobe' => $this->ffprobe()] as $name => $path) {
            $env = $name === 'ffmpeg' ? 'FFMPEG_PATH' : 'FFPROBE_PATH';
            if ($path === '') {
                throw HlsTranscodeException::fatal(
                    "{$name} path is empty. Set {$env} in .env to the absolute binary path."
                );
            }
            if (! $this->exists($path)) {
                throw HlsTranscodeException::fatal(
                    "{$name} not found or not executable: {$path}. Set {$env} in .env."
                );
            }
        }
    }

    /**
     * @param  list<string>  $ffmpegArgs  argv after the binary
     * @return list<string>
     */
    public function processArgv(array $ffmpegArgs): array
    {
        $argv = array_merge([$this->ffmpeg()], $ffmpegArgs);
        $nice = (int) config('resource_library.video.encoder.nice', 10);
        if ($nice > 0 && $this->niceAvailable()) {
            return array_merge(['nice', '-n', (string) $nice], $argv);
        }

        return $argv;
    }

    public function exists(string $binary): bool
    {
        if ($binary === '') {
            return false;
        }

        if ($this->isAbsolute($binary)) {
            if (! is_file($binary)) {
                return false;
            }
            if (PHP_OS_FAMILY !== 'Windows' && ! is_executable($binary)) {
                return false;
            }
        }

        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();

        return $process->isSuccessful();
    }

    public function versionLine(string $binary): ?string
    {
        if ($binary === '') {
            return null;
        }

        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();
        if (! $process->isSuccessful()) {
            return null;
        }

        $line = strtok($process->getOutput(), "\n");

        return $line !== false ? trim($line) : null;
    }

    public function niceAvailable(): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return false;
        }

        foreach (['/usr/bin/nice', '/bin/nice'] as $path) {
            if (is_file($path) && is_executable($path)) {
                return true;
            }
        }

        $process = new Process(['nice', '-n', '0', 'true']);
        $process->setTimeout(5);
        $process->run();

        return $process->isSuccessful();
    }

    private function configuredPath(string $configKey, string $envName): string
    {
        $value = trim((string) config('resource_library.video.'.$configKey, ''));
        if ($value !== '') {
            return $value;
        }

        if (app()->runningUnitTests()) {
            return $envName === 'FFMPEG_PATH' ? 'ffmpeg' : 'ffprobe';
        }

        return '';
    }

    private function isAbsolute(string $path): bool
    {
        if (str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            return true;
        }

        return (bool) preg_match('#^[A-Za-z]:[\\\\/]#', $path);
    }
}
