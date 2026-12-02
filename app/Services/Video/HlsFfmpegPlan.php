<?php

namespace App\Services\Video;

/**
 * One FFmpeg invocation that writes both HLS renditions (split + var_stream_map).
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
     * @param  list<string>  $arguments  argv after the ffmpeg binary
     * @param  array<string, RenditionMeta>  $renditions
     */
    public function __construct(
        public array $arguments,
        public array $renditions,
        public float $outputFps,
        public bool $hasAudio,
        public string $filterComplex,
        public string $varStreamMap,
    ) {}
}
