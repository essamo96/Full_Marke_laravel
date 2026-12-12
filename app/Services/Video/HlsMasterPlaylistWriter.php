<?php

namespace App\Services\Video;

/**
 * Writes master.m3u8 after sequential encodes (FFmpeg is not asked for a master).
 */
final class HlsMasterPlaylistWriter
{
    /**
     * @param  list<string>|null  $onlyIds  when set, only those renditions (already on disk) are listed
     */
    public function write(string $tmpDir, HlsFfmpegPlan $plan, FfprobeVideoInspector $probe, ?array $onlyIds = null): void
    {
        $lines = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-INDEPENDENT-SEGMENTS'];
        $renditions = $plan->renditions;
        if ($onlyIds !== null) {
            $want = array_fill_keys($onlyIds, true);
            $renditions = array_filter($renditions, fn ($id) => isset($want[$id]), ARRAY_FILTER_USE_KEY);
        }

        foreach ($renditions as $id => $meta) {
            $variantDir = $tmpDir.DIRECTORY_SEPARATOR.$id;
            $index = $variantDir.DIRECTORY_SEPARATOR.'index.m3u8';
            if (! is_file($index)) {
                throw HlsTranscodeException::fatal("Missing {$id}/index.m3u8 after sequential encode.");
            }

            $info = $this->streamInfo($variantDir, $meta, $probe, $plan->hasAudio);
            $attrs = [
                'BANDWIDTH='.$info['bandwidth'],
                'AVERAGE-BANDWIDTH='.$info['average'],
                'RESOLUTION='.$info['width'].'x'.$info['height'],
                'FRAME-RATE='.number_format($info['fps'], 3, '.', ''),
                'CODECS="'.$info['codecs'].'"',
            ];
            $lines[] = '#EXT-X-STREAM-INF:'.implode(',', $attrs);
            $lines[] = $id.'/index.m3u8';
        }

        file_put_contents($tmpDir.DIRECTORY_SEPARATOR.'master.m3u8', implode("\n", $lines)."\n");
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{bandwidth:int,average:int,width:int,height:int,fps:float,codecs:string}
     */
    public function streamInfo(string $variantDir, array $meta, FfprobeVideoInspector $probe, bool $hasAudio): array
    {
        $width = (int) ($meta['width'] ?? 0);
        $height = (int) ($meta['height'] ?? 0);
        $fps = (float) ($meta['fps'] ?? 30);
        $fromDisk = $this->probeFirstSegment($variantDir, $probe);
        if ($fromDisk !== null) {
            $width = $fromDisk['width'] > 0 ? $fromDisk['width'] : $width;
            $height = $fromDisk['height'] > 0 ? $fromDisk['height'] : $height;
            if ($fromDisk['fps'] > 0) {
                $fps = $fromDisk['fps'];
            }
        }

        $videoBits = $this->videoBits($meta);
        $audioBits = $hasAudio ? $this->audioBits($meta) : 0;
        $bandwidth = $videoBits + $audioBits;
        $average = (int) max(1, (int) round($bandwidth * 0.85));

        return [
            'bandwidth' => $bandwidth,
            'average' => $average,
            'width' => max(2, $width),
            'height' => max(2, $height),
            'fps' => $fps > 0 ? $fps : 30.0,
            'codecs' => ! empty($meta['codecs'])
                ? $meta['codecs'].($hasAudio ? ',mp4a.40.2' : '')
                : $this->codecs($height, $fps, $hasAudio),
        ];
    }

    /**
     * Main profile: 3.1 up to 720p@30, otherwise 4.0. AAC-LC when audio exists.
     */
    public function codecs(int $height, float $fps, bool $hasAudio): string
    {
        $level = ($height <= 720 && $fps <= 30.05) ? 0x1F : 0x28;
        $avc = sprintf('avc1.4d40%02x', $level);

        return $hasAudio ? $avc.',mp4a.40.2' : $avc;
    }

    /**
     * @return array{width:int,height:int,fps:float}|null
     */
    private function probeFirstSegment(string $variantDir, FfprobeVideoInspector $probe): ?array
    {
        $segments = glob($variantDir.DIRECTORY_SEPARATOR.'seg_*.ts') ?: [];
        sort($segments);
        $first = $segments[0] ?? null;
        if ($first === null || ! is_file($first)) {
            return null;
        }

        try {
            $info = $probe->inspect($first);

            return [
                'width' => $info->width,
                'height' => $info->height,
                'fps' => $info->fps,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function videoBits(array $meta): int
    {
        $video = (array) ($meta['video'] ?? []);
        foreach (['maxrate', 'bitrate'] as $key) {
            if (! empty($video[$key])) {
                return $this->kToBits((string) $video[$key]);
            }
        }

        return 1_000_000;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function audioBits(array $meta): int
    {
        $audio = $meta['audio'] ?? null;
        if (! is_array($audio) || empty($audio['bitrate'])) {
            return 0;
        }

        return $this->kToBits((string) $audio['bitrate']);
    }

    private function kToBits(string $value): int
    {
        $value = strtolower(trim($value));
        if (str_ends_with($value, 'k')) {
            return (int) round(((float) substr($value, 0, -1)) * 1000);
        }
        if (str_ends_with($value, 'm')) {
            return (int) round(((float) substr($value, 0, -1)) * 1_000_000);
        }

        return max(1, (int) $value);
    }
}
