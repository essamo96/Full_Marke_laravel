<?php

namespace App\Services\Video;

use Symfony\Component\Process\Process;

final class FfprobeVideoInspector
{
    public function __construct(private readonly MediaBinaries $binaries) {}

    public function inspect(string $absolutePath): VideoProbe
    {
        $process = new Process([
            $this->binaries->ffprobe(),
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
        return $this->binaries->ffprobeExists();
    }

    public function versionLine(): ?string
    {
        return $this->binaries->ffprobeVersion();
    }

    public function binary(): string
    {
        return $this->binaries->ffprobe();
    }
}
