<?php

namespace App\Services\Video;

use Symfony\Component\Process\Process;

final class FfprobeVideoInspector
{
    public function inspect(string $absolutePath): VideoProbe
    {
        $binary = $this->binary();
        $process = new Process([
            $binary,
            '-v', 'error',
            '-print_format', 'json',
            '-show_format',
            '-show_streams',
            $absolutePath,
        ]);
        $process->setTimeout((int) config('resource_library.video.ffprobe_timeout', 60));
        $process->run();

        if (! $process->isSuccessful()) {
            throw HlsTranscodeException::fatal(
                'ffprobe failed: '.trim($process->getErrorOutput() ?: $process->getOutput())
            );
        }

        $json = json_decode($process->getOutput(), true);
        if (! is_array($json)) {
            throw HlsTranscodeException::fatal('ffprobe returned invalid JSON.');
        }

        try {
            return VideoProbe::fromFfprobeJson($json);
        } catch (\InvalidArgumentException $e) {
            throw HlsTranscodeException::fatal($e->getMessage());
        }
    }

    public function binaryExists(): bool
    {
        $binary = $this->binary();
        if ($binary === '') {
            return false;
        }

        $process = new Process([$binary, '-version']);
        $process->setTimeout(10);
        $process->run();

        return $process->isSuccessful();
    }

    public function versionLine(): ?string
    {
        $process = new Process([$this->binary(), '-version']);
        $process->setTimeout(10);
        $process->run();
        if (! $process->isSuccessful()) {
            return null;
        }

        $line = strtok($process->getOutput(), "\n");

        return $line !== false ? trim($line) : null;
    }

    public function binary(): string
    {
        $configured = config('laravel-ffmpeg.ffprobe.binaries', 'ffprobe');

        return is_array($configured) ? (string) ($configured[0] ?? 'ffprobe') : (string) $configured;
    }
}
