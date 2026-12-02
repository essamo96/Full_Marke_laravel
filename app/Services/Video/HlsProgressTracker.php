<?php

namespace App\Services\Video;

/**
 * Reads FFmpeg `-progress pipe:1` and reports percent complete at most every
 * `step` percent (default 5), never 100 — the job writes 100 after verifying output.
 */
final class HlsProgressTracker
{
    private string $buffer = '';

    /** @var array<string, string> */
    private array $fields = [];

    private int $lastBucket = 0;

    public function __construct(
        private readonly float $durationSeconds,
        private readonly int $stepPercent,
        private readonly \Closure $onPercent,
    ) {}

    public function ingest(string $chunk): void
    {
        $this->buffer .= str_replace("\r\n", "\n", $chunk);
        $this->buffer = str_replace("\r", "\n", $this->buffer);

        while (($pos = strpos($this->buffer, "\n")) !== false) {
            $line = substr($this->buffer, 0, $pos);
            $this->buffer = substr($this->buffer, $pos + 1);
            $this->handleLine(trim($line));
        }
    }

    private function handleLine(string $line): void
    {
        if ($line === '' || ! str_contains($line, '=')) {
            return;
        }

        [$key, $value] = explode('=', $line, 2);

        if ($key === 'progress') {
            $this->flush();
            $this->fields = [];

            return;
        }

        $this->fields[$key] = $value;
    }

    private function flush(): void
    {
        if ($this->durationSeconds <= 0) {
            return;
        }

        $seconds = $this->outTimeSeconds();
        if ($seconds === null) {
            return;
        }

        $percent = (int) floor(($seconds / $this->durationSeconds) * 100);
        $percent = max(0, min(99, $percent));
        $bucket = intdiv($percent, $this->stepPercent) * $this->stepPercent;

        if ($bucket <= $this->lastBucket) {
            return;
        }

        $this->lastBucket = $bucket;
        ($this->onPercent)($bucket);
    }

    private function outTimeSeconds(): ?float
    {
        if (isset($this->fields['out_time_us']) && is_numeric($this->fields['out_time_us'])) {
            return ((float) $this->fields['out_time_us']) / 1_000_000;
        }

        if (isset($this->fields['out_time_ms']) && is_numeric($this->fields['out_time_ms'])) {
            return ((float) $this->fields['out_time_ms']) / 1_000;
        }

        if (! empty($this->fields['out_time']) && preg_match('/^(\d+):(\d+):(\d+(?:\.\d+)?)$/', $this->fields['out_time'], $m)) {
            return ((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (float) $m[3];
        }

        return null;
    }
}
