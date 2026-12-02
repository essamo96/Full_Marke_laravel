<?php

namespace App\Services\Video;

/**
 * Classifies FFmpeg stderr so the job can retry resource exhaustion once
 * (lighter threads) and fail immediately on filter/path mistakes.
 */
final class FfmpegErrorClassifier
{
    public const RESOURCE = 'resource';

    public const COMMAND = 'command';

    public const UNKNOWN = 'unknown';

    public function classify(string $stderr, ?int $exitCode = null): string
    {
        if ($this->isResource($stderr, $exitCode)) {
            return self::RESOURCE;
        }

        if ($this->isCommand($stderr)) {
            return self::COMMAND;
        }

        return self::UNKNOWN;
    }

    /**
     * @return list<string>
     */
    public function x264Errors(string $stderr): array
    {
        $hits = [];
        foreach ($this->lines($stderr) as $line) {
            if (preg_match('/x264\s*\[error\]|\[error\]|malloc|pthread|Resource temporarily unavailable|Killed/i', $line)) {
                $hits[] = $line;
            }
        }

        return $hits;
    }

    public function headline(string $stderr): string
    {
        $x264 = $this->x264Errors($stderr);
        if ($x264 !== []) {
            return mb_substr($x264[0], 0, 500);
        }

        foreach ($this->lines($stderr) as $line) {
            if (preg_match('/error while opening encoder|generic error in an external library|error when evaluating|error reinitializing|no such file|no such filter|unrecognized option|invalid argument|could not open encoder|failed to inject frame/i', $line)) {
                return mb_substr($line, 0, 500);
            }
        }

        $trim = trim($stderr);

        return $trim === '' ? 'FFmpeg failed with no stderr.' : mb_substr($trim, -500);
    }

    public function isResource(string $stderr, ?int $exitCode = null): bool
    {
        if (in_array($exitCode, [9, 137, 143, 187], true)) {
            return true;
        }

        if (preg_match('/malloc|pthread_create|Resource temporarily unavailable|\bKilled\b|signal 9/i', $stderr)) {
            return true;
        }

        return (bool) preg_match('/generic error in an external library/i', $stderr)
            && (bool) preg_match('/opening encoder|could not open encoder/i', $stderr);
    }

    public function isCommand(string $stderr): bool
    {
        if ($this->isResource($stderr, null)) {
            return false;
        }

        return (bool) preg_match(
            '/error when evaluating|error evaluating|error initializing complex filters|error reinitializing filters|no such filter|no such file or directory|unrecognized option|undefined constant|failed to configure output pad|error opening input files/i',
            $stderr
        );
    }

    /**
     * @return list<string>
     */
    private function lines(string $stderr): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $stderr) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out[] = $line;
            }
        }

        return $out;
    }
}
