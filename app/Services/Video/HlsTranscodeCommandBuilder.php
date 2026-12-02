<?php

namespace App\Services\Video;

/**
 * Builds a single FFmpeg argv that encodes both HLS renditions in one process
 * (split + var_stream_map). Every encoder flag comes from config/resource_library.php
 * video.renditions / video.common — nothing is hardcoded here except filter graph syntax.
 */
final class HlsTranscodeCommandBuilder
{
    /** @var array<string, mixed> */
    private readonly array $config;

    /**
     * @param  array<string, mixed>|null  $config  config('resource_library.video')
     */
    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('resource_library.video');
    }

    public static function fromConfig(): self
    {
        return new self;
    }

    public function build(VideoProbe $probe, string $inputPath, string $tmpDir, string $keyInfoPath): HlsFfmpegPlan
    {
        $common = (array) ($this->config['common'] ?? []);
        $renditionCfg = (array) ($this->config['renditions'] ?? []);
        $hls = (array) ($this->config['hls'] ?? []);

        $maxFps = (float) ($common['max_fps'] ?? 30);
        $outputFps = min($probe->fps, $maxFps);
        if ($outputFps <= 0) {
            $outputFps = $maxFps;
        }

        $lowCfg = (array) ($renditionCfg['low'] ?? []);
        $highCfg = (array) ($renditionCfg['high'] ?? []);

        $lowHeight = $this->cappedEvenHeight($probe->height, (int) ($lowCfg['height'] ?? 480));
        $highHeight = $this->cappedEvenHeight($probe->height, (int) ($highCfg['height'] ?? 1080));

        $needFpsFilter = $probe->fps > $maxFps + 0.05;

        $lowFilter = $this->videoFilter($lowHeight, $needFpsFilter, $outputFps);
        $highFilter = $this->videoFilter($highHeight, $needFpsFilter, $outputFps);

        $filterComplex = '[0:v]split=2[v0][v1];[v0]'.$lowFilter.'[lowv];[v1]'.$highFilter.'[highv]';

        $segmentPattern = (string) ($hls['segment_pattern'] ?? 'seg_%04d.ts');
        $indexName = (string) ($hls['index_name'] ?? 'index.m3u8');
        $masterName = (string) ($hls['master_name'] ?? 'master.m3u8');
        $hlsTime = (string) ($this->config['hls_time'] ?? $common['hls_time'] ?? 4);
        $playlistType = (string) ($this->config['hls_playlist_type'] ?? $common['hls_playlist_type'] ?? 'vod');

        $tmp = $this->ffmpegPath($tmpDir);
        $input = $this->ffmpegPath($inputPath);
        $keyInfo = $this->ffmpegPath($keyInfoPath);

        $gop = max(1, (int) round($outputFps * (float) ($common['keyframe_seconds'] ?? 4)));
        $forceKeyFrames = (string) ($common['force_key_frames'] ?? 'expr:gte(t,n_forced*4)');
        $scThreshold = (string) ($common['sc_threshold'] ?? 0);

        $args = [
            '-hide_banner',
            '-y',
            '-i', $input,
            '-progress', 'pipe:1',
            '-nostats',
            '-filter_complex', $filterComplex,
        ];

        $threads = $common['threads'] ?? null;
        if (is_int($threads) && $threads > 0) {
            array_splice($args, 2, 0, ['-threads', (string) $threads]);
        }

        $muxQueue = $this->config['max_muxing_queue_size'] ?? null;
        if (is_int($muxQueue) && $muxQueue > 0) {
            $args[] = '-max_muxing_queue_size';
            $args[] = (string) $muxQueue;
        }

        $hasAudio = $probe->hasAudio;
        $varMap = $hasAudio
            ? 'v:0,a:0,name:low v:1,a:1,name:high'
            : 'v:0,name:low v:1,name:high';

        $this->appendVideoStream($args, 0, '[lowv]', $lowCfg, $common, $forceKeyFrames, $scThreshold, $gop, crf: false);
        if ($hasAudio) {
            $this->appendAudioStream($args, 0, $lowCfg, $probe);
        }

        $this->appendVideoStream($args, 1, '[highv]', $highCfg, $common, $forceKeyFrames, $scThreshold, $gop, crf: true);
        if ($hasAudio) {
            $this->appendAudioStream($args, 1, $highCfg, $probe);
        }

        $args = array_merge($args, [
            '-f', 'hls',
            '-hls_time', (string) $hlsTime,
            '-hls_playlist_type', $playlistType,
            '-hls_list_size', '0',
            '-hls_flags', 'independent_segments',
            '-hls_segment_filename', $tmp.'/%v/'.$segmentPattern,
            '-hls_key_info_file', $keyInfo,
            '-master_pl_name', $masterName,
            '-var_stream_map', $varMap,
            $tmp.'/%v/'.$indexName,
        ]);

        return new HlsFfmpegPlan(
            arguments: $args,
            renditions: [
                'low' => $this->renditionMeta('low', $lowCfg, $probe, $lowHeight, $outputFps, $hasAudio),
                'high' => $this->renditionMeta('high', $highCfg, $probe, $highHeight, $outputFps, $hasAudio),
            ],
            outputFps: $outputFps,
            hasAudio: $hasAudio,
            filterComplex: $filterComplex,
            varStreamMap: $varMap,
        );
    }

    /**
     * Never upscale; always even (libx264 + yuv420p require both axes divisible by 2).
     */
    public function cappedEvenHeight(int $sourceHeight, int $cap): int
    {
        $height = min($sourceHeight, max(2, $cap));

        return $this->even($height);
    }

    public function evenWidthForHeight(int $sourceWidth, int $sourceHeight, int $outHeight): int
    {
        if ($sourceHeight <= 0) {
            return max(2, (int) (2 * round($sourceWidth / 2)));
        }

        $width = $sourceWidth * ($outHeight / $sourceHeight);

        return max(2, (int) (2 * round($width / 2)));
    }

    /**
     * Cap height without upscaling, keep AR, force even W×H, square pixels, 8-bit 4:2:0.
     *
     * `scale=-2:H` is a no-op when the source is already H tall, so an odd
     * width (phone/screen recordings, anamorphic SAR) reaches libx264 and it
     * refuses to open: "incorrect parameters such as bit_rate, rate, width or height".
     * Named h then w (so `oh` is known), plus force_divisible_by=2, always evenifies.
     */
    private function videoFilter(int $height, bool $needFpsFilter, float $fps): string
    {
        $cap = max(2, $height);
        $scale = "scale=h='max(2\\,2*floor(min(ih\\,{$cap})/2))':w='max(2\\,2*round(iw*if(gt(sar\\,0)\\,sar\\,1)*oh/ih/2))':force_divisible_by=2,setsar=1,format=yuv420p";

        if ($needFpsFilter) {
            $fpsValue = rtrim(rtrim(sprintf('%.4f', $fps), '0'), '.');

            return 'fps='.$fpsValue.','.$scale;
        }

        return $scale;
    }

    private function even(int $value): int
    {
        return max(2, (int) (2 * intdiv($value, 2)));
    }

    /**
     * @param  array<string, mixed>  $rendition
     * @param  array<string, mixed>  $common
     * @param  list<string>  $args
     */
    private function appendVideoStream(
        array &$args,
        int $index,
        string $label,
        array $rendition,
        array $common,
        string $forceKeyFrames,
        string $scThreshold,
        int $gop,
        bool $crf,
    ): void {
        $args[] = '-map';
        $args[] = $label;

        $codec = (string) ($common['video_codec'] ?? 'libx264');
        $args[] = '-c:v:'.$index;
        $args[] = $codec;
        $args[] = '-profile:v:'.$index;
        $args[] = (string) ($common['profile'] ?? 'main');
        $args[] = '-pix_fmt:v:'.$index;
        $args[] = (string) ($common['pix_fmt'] ?? 'yuv420p');
        $args[] = '-preset:v:'.$index;
        $args[] = (string) ($common['preset'] ?? 'slow');

        if ($crf && isset($rendition['crf'])) {
            $args[] = '-crf:v:'.$index;
            $args[] = (string) $rendition['crf'];
        } elseif (isset($rendition['video_bitrate'])) {
            $args[] = '-b:v:'.$index;
            $args[] = (string) $rendition['video_bitrate'];
        }

        if (isset($rendition['maxrate'])) {
            $args[] = '-maxrate:v:'.$index;
            $args[] = (string) $rendition['maxrate'];
        }
        if (isset($rendition['bufsize'])) {
            $args[] = '-bufsize:v:'.$index;
            $args[] = (string) $rendition['bufsize'];
        }

        $args[] = '-force_key_frames:v:'.$index;
        $args[] = $forceKeyFrames;
        $args[] = '-sc_threshold:v:'.$index;
        $args[] = $scThreshold;
        $args[] = '-g:v:'.$index;
        $args[] = (string) $gop;
        $args[] = '-keyint_min:v:'.$index;
        $args[] = (string) $gop;
    }

    /**
     * @param  array<string, mixed>  $rendition
     * @param  list<string>  $args
     */
    private function appendAudioStream(array &$args, int $index, array $rendition, VideoProbe $probe): void
    {
        $args[] = '-map';
        $args[] = '0:a:0';
        $args[] = '-c:a:'.$index;
        $args[] = (string) ($this->config['common']['audio_codec'] ?? 'aac');
        $args[] = '-b:a:'.$index;
        $args[] = (string) ($rendition['audio_bitrate'] ?? '96k');

        if (isset($rendition['audio_channels']) && $rendition['audio_channels'] !== null) {
            $args[] = '-ac:a:'.$index;
            $args[] = (string) (int) $rendition['audio_channels'];
        } elseif ($probe->audioChannels) {
            $args[] = '-ac:a:'.$index;
            $args[] = (string) min(2, $probe->audioChannels);
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    private function renditionMeta(string $id, array $cfg, VideoProbe $probe, int $height, float $fps, bool $hasAudio): array
    {
        $video = [];
        if (isset($cfg['crf'])) {
            $video['crf'] = $cfg['crf'];
        }
        if (isset($cfg['video_bitrate'])) {
            $video['bitrate'] = $cfg['video_bitrate'];
        }
        if (isset($cfg['maxrate'])) {
            $video['maxrate'] = $cfg['maxrate'];
        }
        if (isset($cfg['bufsize'])) {
            $video['bufsize'] = $cfg['bufsize'];
        }

        $audio = null;
        if ($hasAudio) {
            $audio = [
                'codec' => (string) ($this->config['common']['audio_codec'] ?? 'aac'),
                'bitrate' => (string) ($cfg['audio_bitrate'] ?? '96k'),
            ];
            if (isset($cfg['audio_channels']) && $cfg['audio_channels'] !== null) {
                $audio['channels'] = (int) $cfg['audio_channels'];
            }
        }

        return [
            'id' => $id,
            'label' => (string) ($cfg['label'] ?? $id),
            'width' => $this->evenWidthForHeight($probe->width, $probe->height, $height),
            'height' => $height,
            'fps' => $fps,
            'video' => $video,
            'audio' => $audio,
        ];
    }

    private function ffmpegPath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
