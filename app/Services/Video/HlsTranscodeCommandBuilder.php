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
        $layout = $this->layout($probe);

        $singlePass = $encoder['mode'] === 'single_pass'
            && count($layout) >= 2
            && ! in_array(true, array_column($layout, 'copy'), true);

        return $singlePass
            ? $this->buildSinglePass($probe, $inputPath, $tmpDir, $keyInfoPath, $encoder, $layout)
            : $this->buildSequential($probe, $inputPath, $tmpDir, $keyInfoPath, $encoder, $layout);
    }

    /**
     * Which renditions to produce, at what height, and whether the source video
     * can be copied into HLS as-is. A rendition no taller than one already kept
     * is dropped (a 360p source gets one rendition, not two identical ones).
     * Copied renditions come first: they finish in seconds and make the lesson
     * playable while the encoded ones run.
     *
     * @return array<string, array{height:int, copy:bool}>
     */
    public function layout(VideoProbe $probe): array
    {
        $ids = array_keys((array) ($this->config['renditions'] ?? ['low' => [], 'high' => []]));
        if ($ids === []) {
            $ids = ['low', 'high'];
        }

        $outputFps = $this->outputFps($probe);
        $kept = [];
        $tallest = 0;

        foreach ($ids as $id) {
            $cfg = (array) ($this->config['renditions'][$id] ?? []);
            $useCrf = array_key_exists('crf', $cfg);
            $height = $this->cappedEvenHeight($probe->height, (int) ($cfg['height'] ?? ($useCrf ? 1080 : 480)));
            if ($kept !== [] && $height <= $tallest) {
                continue;
            }

            $kept[$id] = ['height' => $height, 'copy' => $this->canCopy($probe, $cfg, $height, $outputFps)];
            $tallest = max($tallest, $height);
        }

        uasort($kept, fn (array $a, array $b) => (int) $b['copy'] <=> (int) $a['copy']);

        return $kept;
    }

    /**
     * The source stream already matches what this rendition would encode to:
     * H.264 8-bit 4:2:0, same height, no fps cap, no rotation, and a bitrate
     * within the rendition's ceiling.
     *
     * @param  array<string, mixed>  $cfg
     */
    public function canCopy(VideoProbe $probe, array $cfg, int $height, float $outputFps): bool
    {
        $copy = (array) ($this->config['copy'] ?? []);
        if (! ($copy['enabled'] ?? true)) {
            return false;
        }

        if (strtolower((string) $probe->videoCodec) !== 'h264'
            || ! in_array(strtolower((string) $probe->pixFmt), ['yuv420p', 'yuvj420p'], true)
            || $probe->avcCodecString() === null
            || $probe->rotation !== 0) {
            return false;
        }

        if ($height !== $probe->height || $probe->height % 2 !== 0 || $probe->width % 2 !== 0) {
            return false;
        }

        if ($probe->fps > $outputFps + 0.05) {
            return false;
        }

        $ceiling = $this->kToBits((string) ($cfg['maxrate'] ?? $cfg['video_bitrate'] ?? '0'));
        $bits = $probe->videoBitrate ?? ($probe->bitrate !== null ? $probe->bitrate - ($probe->hasAudio ? 128_000 : 0) : null);
        if ($ceiling <= 0 || $bits === null || $bits <= 0) {
            return false;
        }

        return $bits <= $ceiling * (float) ($copy['bitrate_tolerance'] ?? 1.3);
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
    /**
     * @param  array<string, mixed>  $encoder
     * @param  array<string, array{height:int, copy:bool}>  $layout
     */
    private function buildSequential(
        VideoProbe $probe,
        string $inputPath,
        string $tmpDir,
        string $keyInfoPath,
        array $encoder,
        array $layout,
    ): HlsFfmpegPlan {
        $outputFps = $this->outputFps($probe);
        $steps = [];
        $renditions = [];
        $filters = [];

        // a copy is a fraction of an encode's work: weight progress accordingly
        $weights = array_map(fn (array $l) => $l['copy'] ? 1 : 4, $layout);
        $totalWeight = max(1, array_sum($weights));
        $done = 0;
        $last = array_key_last($layout);

        foreach ($layout as $id => $plan) {
            $cfg = (array) ($this->config['renditions'][$id] ?? []);
            $useCrf = array_key_exists('crf', $cfg);
            $height = $plan['height'];
            $from = (int) floor(($done / $totalWeight) * 100);
            $done += $weights[$id];
            $to = $id === $last ? 100 : (int) floor(($done / $totalWeight) * 100);

            $args = $this->prefixArgs($inputPath, $probe, $encoder);

            if ($plan['copy']) {
                $meta = $this->copyMeta($id, $cfg, $probe, $outputFps);
                $filter = '';
                $args[] = '-map';
                $args[] = '0:v:0';
                $args[] = '-c:v:0';
                $args[] = 'copy';
            } else {
                $meta = $this->renditionMeta($id, $cfg, $probe, $height, $outputFps, $probe->hasAudio);
                $filter = $this->videoFilter($height, $probe, $outputFps);
                $args[] = '-filter_complex';
                $args[] = '[0:v]'.$filter.'[v]';
                $this->appendVideoStream($args, 0, '[v]', $cfg, $encoder, $outputFps, crf: $useCrf);
                $filters[] = $filter;
            }

            if ($probe->hasAudio) {
                $this->appendAudioStream($args, 0, $cfg, $probe, $this->audioInputIndex($inputPath));
            }
            $args = array_merge($args, $this->hlsArgs($tmpDir, $keyInfoPath, $id, variantPlaceholder: false));

            $steps[] = new HlsEncodeStep(
                id: $id,
                arguments: $args,
                filterComplex: $filter === '' ? '' : '[0:v]'.$filter.'[v]',
                meta: $meta,
                progressFrom: $from,
                progressTo: min(99, $to),
            );
            $renditions[$id] = $meta;
        }

        // master.m3u8 lists variants lowest first, whatever order they were produced in
        uasort($renditions, fn (array $a, array $b) => $a['height'] <=> $b['height']);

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
     * @param  array<string, array{height:int, copy:bool}>  $layout
     */
    private function buildSinglePass(
        VideoProbe $probe,
        string $inputPath,
        string $tmpDir,
        string $keyInfoPath,
        array $encoder,
        array $layout,
    ): HlsFfmpegPlan {
        $renditionCfg = (array) ($this->config['renditions'] ?? []);
        $outputFps = $this->outputFps($probe);
        $count = count($layout);

        $splitOutputs = [];
        $filterParts = [];
        $varMapParts = [];
        $orderedIds = array_keys($layout);

        foreach ($orderedIds as $i => $id) {
            $splitOutputs[] = "[v{$i}]";
            $height = $layout[$id]['height'];
            $filterParts[] = "[v{$i}]".$this->videoFilter($height, $probe, $outputFps)."[{$id}v]";
            $varMapParts[] = $probe->hasAudio ? "v:{$i},a:{$i},name:{$id}" : "v:{$i},name:{$id}";
        }

        $filterComplex = "[0:v]split={$count}".implode('', $splitOutputs).';'.implode(';', $filterParts);
        $varMap = implode(' ', $varMapParts);

        $args = $this->prefixArgs($inputPath, $probe, $encoder);
        $args[] = '-filter_complex';
        $args[] = $filterComplex;

        $audioIndex = $this->audioInputIndex($inputPath);
        $renditions = [];

        foreach ($orderedIds as $i => $id) {
            $cfg = (array) ($renditionCfg[$id] ?? []);
            $useCrf = array_key_exists('crf', $cfg);
            $height = $layout[$id]['height'];

            $this->appendVideoStream($args, $i, "[{$id}v]", $cfg, $encoder, $outputFps, crf: $useCrf);
            if ($probe->hasAudio) {
                $this->appendAudioStream($args, $i, $cfg, $probe, $audioIndex);
            }
            $renditions[$id] = $this->renditionMeta($id, $cfg, $probe, $height, $outputFps, $probe->hasAudio);
        }

        $args = array_merge($args, $this->hlsArgs($tmpDir, $keyInfoPath, '%v', variantPlaceholder: true, varMap: $varMap));

        $lastId = (string) array_key_last($renditions);
        $step = new HlsEncodeStep(
            id: 'all',
            arguments: $args,
            filterComplex: $filterComplex,
            meta: $renditions[$lastId],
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

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    private function copyMeta(string $id, array $cfg, VideoProbe $probe, float $fps): array
    {
        $meta = $this->renditionMeta($id, $cfg, $probe, $probe->height, $fps, $probe->hasAudio);
        $bits = $probe->videoBitrate ?? max(1, (int) $probe->bitrate - ($probe->hasAudio ? 128_000 : 0));
        $meta['width'] = $probe->width;
        $meta['video'] = [
            'copy' => 1,
            'bitrate' => (int) ceil($bits / 1000).'k',
            'maxrate' => (int) ceil($bits * 1.25 / 1000).'k',
        ];
        $meta['codecs'] = (string) $probe->avcCodecString();

        return $meta;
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

        return max(0, (int) $value);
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
