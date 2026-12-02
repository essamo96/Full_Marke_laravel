<?php

namespace App\Services\Video;

/**
 * FFmpeg work for one video: either sequential steps (shared hosting) or a
 * single dual-encode argv (VPS / VIDEO_TRANSCODE_MODE=single_pass).
 *
 * @phpstan-type RenditionMeta array{
 *     id: string,
 *     label: string,
 *     width: int,
 *     height: int,
 *     fps: float,
 *     video: array<string, int|float|string>,
 *     audio: array<string, int|string>|null
 * }
 */
final readonly class HlsFfmpegPlan
{
    /**
     * @param  list<string>  $arguments  combined argv for single_pass; empty in sequential
     * @param  list<HlsEncodeStep>  $steps
     * @param  array<string, RenditionMeta>  $renditions
     */
    public function __construct(
        public string $mode,
        public array $arguments,
        public array $steps,
        public array $renditions,
        public float $outputFps,
        public bool $hasAudio,
        public string $filterComplex,
        public string $varStreamMap,
    ) {}

    public function isSequential(): bool
    {
        return $this->mode === 'sequential';
    }
}
