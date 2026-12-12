<?php

namespace App\Services\Video;

use InvalidArgumentException;

/**
 * Parsed ffprobe output for one uploaded video. The transcode job uses this to
 * pick output height (never upscale), fps (capped), and whether audio exists.
 */
final readonly class VideoProbe
{
    public function __construct(
        public int $width,
        public int $height,
        public float $fps,
        public float $duration,
        public ?string $videoCodec,
        public ?int $bitrate,
        public bool $hasAudio,
        public ?int $audioChannels = null,
        public ?string $audioCodec = null,
        public ?string $pixFmt = null,
        public ?string $profile = null,
        public ?int $level = null,
        public ?int $videoBitrate = null,
        public int $rotation = 0,
    ) {}

    /**
     * RFC 6381 codec string of the source H.264 stream ("avc1.64001f"), or null
     * when the profile or level is unknown.
     */
    public function avcCodecString(): ?string
    {
        if (strtolower((string) $this->videoCodec) !== 'h264' || $this->level === null || $this->level <= 0) {
            return null;
        }

        $prefix = match (strtolower((string) $this->profile)) {
            'constrained baseline' => '42e0',
            'baseline' => '4200',
            'main' => '4d40',
            'high' => '6400',
            default => null,
        };

        return $prefix === null ? null : sprintf('avc1.%s%02x', $prefix, $this->level);
    }

    /**
     * @param  array<string, mixed>  $json  ffprobe -print_format json -show_format -show_streams
     */
    public static function fromFfprobeJson(array $json): self
    {
        $video = null;
        $audio = null;

        foreach ($json['streams'] ?? [] as $stream) {
            $type = $stream['codec_type'] ?? null;
            if ($type === 'video' && $video === null) {
                $video = $stream;
            }
            if ($type === 'audio' && $audio === null) {
                $audio = $stream;
            }
        }

        if ($video === null) {
            throw new InvalidArgumentException('No video stream found in the source file.');
        }

        $width = (int) ($video['width'] ?? 0);
        $height = (int) ($video['height'] ?? 0);
        if ($width < 2 || $height < 2) {
            throw new InvalidArgumentException('Source video has an invalid resolution.');
        }

        $fps = self::parseFrameRate($video['avg_frame_rate'] ?? null)
            ?? self::parseFrameRate($video['r_frame_rate'] ?? null)
            ?? 30.0;

        $duration = self::parseDuration($json['format']['duration'] ?? null)
            ?? self::parseDuration($video['duration'] ?? null)
            ?? 0.0;

        $bitrate = isset($json['format']['bit_rate']) ? (int) $json['format']['bit_rate'] : null;
        if ($bitrate === null && isset($video['bit_rate'])) {
            $bitrate = (int) $video['bit_rate'];
        }

        return new self(
            width: $width,
            height: $height,
            fps: $fps,
            duration: $duration,
            videoCodec: isset($video['codec_name']) ? (string) $video['codec_name'] : null,
            bitrate: $bitrate,
            hasAudio: $audio !== null,
            audioChannels: isset($audio['channels']) ? (int) $audio['channels'] : null,
            audioCodec: isset($audio['codec_name']) ? (string) $audio['codec_name'] : null,
            pixFmt: isset($video['pix_fmt']) ? (string) $video['pix_fmt'] : null,
            profile: isset($video['profile']) ? (string) $video['profile'] : null,
            level: isset($video['level']) && (int) $video['level'] > 0 ? (int) $video['level'] : null,
            videoBitrate: isset($video['bit_rate']) && (int) $video['bit_rate'] > 0 ? (int) $video['bit_rate'] : null,
            rotation: self::parseRotation($video),
        );
    }

    /**
     * @param  array<string, mixed>  $video
     */
    public static function parseRotation(array $video): int
    {
        $raw = $video['tags']['rotate'] ?? null;
        foreach ((array) ($video['side_data_list'] ?? []) as $side) {
            if (is_array($side) && isset($side['rotation'])) {
                $raw = $side['rotation'];
            }
        }

        if ($raw === null || ! is_numeric($raw)) {
            return 0;
        }

        return ((int) round((float) $raw) % 360 + 360) % 360;
    }

    public static function parseFrameRate(?string $rate): ?float
    {
        if ($rate === null || $rate === '' || $rate === '0/0' || $rate === 'N/A') {
            return null;
        }

        if (preg_match('#^(\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$#', $rate, $m)) {
            $den = (float) $m[2];
            if ($den <= 0) {
                return null;
            }

            $value = (float) $m[1] / $den;

            return $value > 0 ? $value : null;
        }

        if (is_numeric($rate)) {
            $value = (float) $rate;

            return $value > 0 ? $value : null;
        }

        return null;
    }

    public static function parseDuration(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === 'N/A') {
            return null;
        }

        $duration = (float) $value;

        return $duration > 0 ? $duration : null;
    }
}
