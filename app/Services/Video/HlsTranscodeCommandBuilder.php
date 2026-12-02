<?php

namespace App\Services\Video;

/**
 * Builds FFmpeg argv for HLS. Default mode is sequential (one process per
 * rendition) so shared hosts can open a single libx264 encoder at a time.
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

    /**
     * @param  array<string, mixed>|null  $encoderOverride  threads/preset/rc_lookahead for a lighter retry
     */
    public function build(
        VideoProbe $probe,
        string $inputPath,
        string $tmpDir,
        string $keyInfoPath,
        ?array $encoderOverride = null,
    ): HlsFfmpegPlan {
        $encoder = $this->encoder($encoderOverride);

        return $encoder['mode'] === 'single_pass'
            ? $this->buildSinglePass($probe, $inputPath, $tmpDir, $keyInfoPath, $encoder)
            : $this->buildSequential($probe, $inputPath, $tmpDir, $keyInfoPath, $encoder);
    }

    /**
     * @param  array<string, mixed>|null  $encoderOverride
     */
    public function buildLavfiTest(string $tmpDir, string $keyInfoPath, int $seconds = 2, ?array $encoderOverride = null): HlsFfmpegPlan
    {
        $probe = new VideoProbe(
            width: 1280,
            height: 720,
            fps: 30.0,
            duration: (float) $seconds,
            videoCodec: 'h264',
            bitrate: 1_000_000,
            hasAudio: true,
            audioChannels: 2,
            audioCodec: 'aac',
        );

        return $this->build($probe, 'lavfi:'.$seconds, $tmpDir, $keyInfoPath, $encoderOverride);
    }

    /**
     * @param  array<string, mixed>  $encoder
     */
    private function buildSequential(
        VideoProbe $probe,
        string $inputPath,
        string $tmpDir,
        string $keyInfoPath,
        array $encoder,
    ): HlsFfmpegPlan {
        $ids = array_keys((array) ($this->config['renditions'] ?? ['low' => [], 'high' => []]));
        if ($ids === []) {
            $ids = ['low', 'high'];
        }

        $outputFps = $this->outputFps($probe);
        $steps = [];
        $renditions = [];
        $filters = [];
        $count = count($ids);

        foreach (array_values($ids) as $i => $id) {
            $cfg = (array) (($this->config['renditions'][$id] ?? []));
            $useCrf = array_key_exists('crf', $cfg);
            $height = $this->cappedEvenHeight($probe->height, (int) ($cfg['height'] ?? ($useCrf ? 1080 : 480)));
            $filter = $this->videoFilter($height, $probe, $outputFps);
            $meta = $this->renditionMeta($id, $cfg, $probe, $height, $outputFps, $probe->hasAudio);
            $from = (int) floor(($i / $count) * 100);
            $to = (int) floor((($i + 1) / $count) * 100);
            if ($i === $count - 1) {
                $to = 100;
            }

            $args = $this->prefixArgs($inputPath, $probe, $encoder);
            $args[] = '-filter_complex';
            $args[] = '[0:v]'.$filter.'[v]';
            $this->appendVideoStream($args, 0, '[v]', $cfg, $encoder, $outputFps, crf: $useCrf);
            if ($probe->hasAudio) {
                $this->appendAudioStream($args, 0, $cfg, $probe, $this->audioInputIndex($inputPath));
            }
            $args = array_merge($args, $this->hlsArgs($tmpDir, $keyInfoPath, $id, variantPlaceholder: false));

            $steps[] = new HlsEncodeStep(
                id: $id,
                arguments: $args,
                filterComplex: '[0:v]'.$filter.'[v]',
                meta: $meta,
                progressFrom: $from,
                progressTo: min(99, $to),
            );
            $renditions[$id] = $meta;
            $filters[] = $filter;
        }

        return new HlsFfmpegPlan(
            mode: 'sequential',
            arguments: $steps[0]->arguments ?? [],
            steps: $steps,
            renditions: $renditions,
            outputFps: $outputFps,
            hasAudio: $probe->hasAudio,
            filterComplex: implode(' ; ', $filters),
            varStreamMap: '',
        );
    }

    /**
     * @param  array<string, mixed>  $encoder
     */
    private function buildSinglePass(
        VideoProbe $probe,
        string $inputPath,
        string $tmpDir,
        string $keyInfoPath,
        array $encoder,
    ): HlsFfmpegPlan {
        $renditionCfg = (array) ($this->config['renditions'] ?? []);
        $lowCfg = (array) ($renditionCfg['low'] ?? []);
        $highCfg = (array) ($renditionCfg['high'] ?? []);
        $outputFps = $this->outputFps($probe);

        $lowHeight = $this->cappedEvenHeight($probe->height, (int) ($lowCfg['height'] ?? 480));
        $highHeight = $this->cappedEvenHeight($probe->height, (int) ($highCfg['height'] ?? 1080));
        $lowFilter = $this->videoFilter($lowHeight, $probe, $outputFps);
        $highFilter = $this->videoFilter($highHeight, $probe, $outputFps);
        $filterComplex = '[0:v]split=2[v0][v1];[v0]'.$lowFilter.'[lowv];[v1]'.$highFilter.'[highv]';

        $args = $this->prefixArgs($inputPath, $probe, $encoder);
        $args[] = '-filter_complex';
        $args[] = $filterComplex;

        $varMap = $probe->hasAudio
            ? 'v:0,a:0,name:low v:1,a:1,name:high'
            : 'v:0,name:low v:1,name:high';
        $audioIndex = $this->audioInputIndex($inputPath);

        $this->appendVideoStream($args, 0, '[lowv]', $lowCfg, $encoder, $outputFps, crf: false);
        if ($probe->hasAudio) {
            $this->appendAudioStream($args, 0, $lowCfg, $probe, $audioIndex);
        }
        $this->appendVideoStream($args, 1, '[highv]', $highCfg, $encoder, $outputFps, crf: true);
        if ($probe->hasAudio) {
            $this->appendAudioStream($args, 1, $highCfg, $probe, $audioIndex);
        }

        $args = array_merge($args, $this->hlsArgs($tmpDir, $keyInfoPath, '%v', variantPlaceholder: true, varMap: $varMap));

        $renditions = [
            'low' => $this->renditionMeta('low', $lowCfg, $probe, $lowHeight, $outputFps, $probe->hasAudio),
            'high' => $this->renditionMeta('high', $highCfg, $probe, $highHeight, $outputFps, $probe->hasAudio),
        ];

        $step = new HlsEncodeStep(
            id: 'both',
            arguments: $args,
            filterComplex: $filterComplex,
            meta: $renditions['high'],
            progressFrom: 0,
            progressTo: 99,
        );

        return new HlsFfmpegPlan(
            mode: 'single_pass',
            arguments: $args,
            steps: [$step],
            renditions: $renditions,
            outputFps: $outputFps,
            hasAudio: $probe->hasAudio,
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
     * @param  array<string, mixed>|null  $override
     * @return array{threads:int,filter_threads:int,rc_lookahead:int,preset:string,mode:string,nice:int}
     */
    public function encoder(?array $override = null): array
    {
        $raw = (array) ($this->config['encoder'] ?? []);
        $common = (array) ($this->config['common'] ?? []);
        $merged = array_merge($raw, $override ?? []);

        $mode = (string) ($merged['mode'] ?? 'sequential');
        if (! in_array($mode, ['sequential', 'single_pass'], true)) {
            $mode = 'sequential';
        }

        return [
            'threads' => max(1, (int) ($merged['threads'] ?? 2)),
            'filter_threads' => max(1, (int) ($merged['filter_threads'] ?? 1)),
            'rc_lookahead' => max(0, (int) ($merged['rc_lookahead'] ?? 20)),
            'preset' => (string) ($merged['preset'] ?? $common['preset'] ?? 'medium'),
            'mode' => $mode,
            'nice' => (int) ($merged['nice'] ?? 10),
        ];
    }

    private function outputFps(VideoProbe $probe): float
    {
        $maxFps = (float) (($this->config['common']['max_fps'] ?? 30));
        $fps = min($probe->fps, $maxFps);

        return $fps > 0 ? $fps : $maxFps;
    }

    private function videoFilter(int $height, VideoProbe $probe, float $outputFps): string
    {
        $cap = max(2, $height);
        $maxFps = (float) (($this->config['common']['max_fps'] ?? 30));
        $needFps = $probe->fps > $maxFps + 0.05;
        $scale = "scale=-2:min(ih\\,{$cap}),scale=trunc(iw/2)*2:trunc(ih/2)*2,setsar=1,format=yuv420p";

        if ($needFps) {
            $fpsValue = $this->fpsLiteral($outputFps);

            return 'fps='.$fpsValue.','.$scale;
        }

        return $scale;
    }

    /**
     * @param  array<string, mixed>  $encoder
     * @return list<string>
     */
    private function prefixArgs(string $inputPath, VideoProbe $probe, array $encoder): array
    {
        $filterThreads = (string) $encoder['filter_threads'];
        $args = [
            '-hide_banner',
            '-y',
            '-filter_threads', $filterThreads,
            '-filter_complex_threads', $filterThreads,
        ];

        $args = array_merge($args, $this->inputArgs($inputPath, $probe));
        $args[] = '-progress';
        $args[] = 'pipe:1';
        $args[] = '-nostats';

        // Output option — before -i FFmpeg 7 treats it as an input option and
        // fails with "Error opening input files: Invalid argument" (exit 234).
        $muxQueue = $this->config['max_muxing_queue_size'] ?? null;
        if (is_int($muxQueue) && $muxQueue > 0) {
            $args[] = '-max_muxing_queue_size';
            $args[] = (string) $muxQueue;
        }

        return $args;
    }

    /**
     * @return list<string>
     */
    private function inputArgs(string $inputPath, VideoProbe $probe): array
    {
        if (str_starts_with($inputPath, 'lavfi:')) {
            $seconds = max(1, (int) substr($inputPath, 6) ?: (int) $probe->duration);

            return [
                '-f', 'lavfi', '-t', (string) $seconds, '-i', 'testsrc2=s=1280x720:r=30',
                '-f', 'lavfi', '-t', (string) $seconds, '-i', 'sine=f=1000',
            ];
        }

        return ['-i', $this->ffmpegPath($inputPath)];
    }

    private function audioInputIndex(string $inputPath): int
    {
        return str_starts_with($inputPath, 'lavfi:') ? 1 : 0;
    }

    /**
     * @param  array<string, mixed>  $rendition
     * @param  array<string, mixed>  $encoder
     * @param  list<string>  $args
     */
    private function appendVideoStream(
        array &$args,
        int $index,
        string $label,
        array $rendition,
        array $encoder,
        float $outputFps,
        bool $crf,
    ): void {
        $common = (array) ($this->config['common'] ?? []);
        $gop = max(1, (int) round($outputFps * (float) ($common['keyframe_seconds'] ?? 4)));
        $forceKeyFrames = (string) ($common['force_key_frames'] ?? 'expr:gte(t,n_forced*4)');
        $scThreshold = (string) ($common['sc_threshold'] ?? 0);
        $threads = (string) $encoder['threads'];
        $x264 = 'threads='.$threads.':lookahead-threads=1:rc-lookahead='.$encoder['rc_lookahead'].':scenecut=0';

        $args[] = '-map';
        $args[] = $label;
        $args[] = '-c:v:'.$index;
        $args[] = (string) ($common['video_codec'] ?? 'libx264');
        $args[] = '-profile:v:'.$index;
        $args[] = (string) ($common['profile'] ?? 'main');
        $args[] = '-pix_fmt:v:'.$index;
        $args[] = (string) ($common['pix_fmt'] ?? 'yuv420p');
        $args[] = '-preset:v:'.$index;
        $args[] = (string) $encoder['preset'];
        $args[] = '-threads:v:'.$index;
        $args[] = $threads;
        $args[] = '-x264-params:v:'.$index;
        $args[] = $x264;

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

        $args[] = '-r:v:'.$index;
        $args[] = $this->fpsLiteral($outputFps);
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
    private function appendAudioStream(array &$args, int $index, array $rendition, VideoProbe $probe, int $inputIndex): void
    {
        $args[] = '-map';
        $args[] = $inputIndex.':a:0';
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
     * @return list<string>
     */
    private function hlsArgs(string $tmpDir, string $keyInfoPath, string $variant, bool $variantPlaceholder, string $varMap = ''): array
    {
        $hls = (array) ($this->config['hls'] ?? []);
        $common = (array) ($this->config['common'] ?? []);
        $tmp = $this->ffmpegPath($tmpDir);
        $segment = (string) ($hls['segment_pattern'] ?? 'seg_%04d.ts');
        $index = (string) ($hls['index_name'] ?? 'index.m3u8');
        $master = (string) ($hls['master_name'] ?? 'master.m3u8');
        $hlsTime = (string) ($this->config['hls_time'] ?? $common['hls_time'] ?? 4);
        $playlistType = (string) ($this->config['hls_playlist_type'] ?? $common['hls_playlist_type'] ?? 'vod');
        $folder = $variantPlaceholder ? '%v' : $variant;

        $args = [
            '-f', 'hls',
            '-hls_time', $hlsTime,
            '-hls_playlist_type', $playlistType,
            '-hls_list_size', '0',
            '-hls_flags', 'independent_segments',
            '-hls_segment_filename', $tmp.'/'.$folder.'/'.$segment,
            '-hls_key_info_file', $this->ffmpegPath($keyInfoPath),
        ];

        if ($variantPlaceholder) {
            $args[] = '-master_pl_name';
            $args[] = $master;
            $args[] = '-var_stream_map';
            $args[] = $varMap;
        }

        $args[] = $tmp.'/'.$folder.'/'.$index;

        return $args;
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

    private function even(int $value): int
    {
        return max(2, (int) (2 * intdiv($value, 2)));
    }

    private function fpsLiteral(float $fps): string
    {
        return rtrim(rtrim(sprintf('%.4f', $fps), '0'), '.');
    }

    private function ffmpegPath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
