<?php

namespace App\Services\Video;

/**
 * One FFmpeg process: a single HLS rendition (sequential mode) or the whole
 * dual-encode (single_pass stores that argv on HlsFfmpegPlan::arguments).
 *
 * @phpstan-import-type RenditionMeta from HlsFfmpegPlan
 */
final readonly class HlsEncodeStep
{
    /**
     * @param  list<string>  $arguments  argv after the ffmpeg binary
     * @param  RenditionMeta  $meta
     */
    public function __construct(
        public string $id,
        public array $arguments,
        public string $filterComplex,
        public array $meta,
        public int $progressFrom,
        public int $progressTo,
    ) {}
}
