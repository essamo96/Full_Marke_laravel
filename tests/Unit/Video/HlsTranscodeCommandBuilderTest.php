<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsFfmpegPlan;
use App\Services\Video\HlsTranscodeCommandBuilder;
use App\Services\Video\VideoProbe;
use Tests\TestCase;

class HlsTranscodeCommandBuilderTest extends TestCase
{
    public function test_sequential_1080p_uses_one_encoder_per_process_with_thread_caps(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 30));

        $this->assertTrue($plan->isSequential());
        $this->assertCount(3, $plan->steps);
        $this->assertSame(360, $plan->renditions['saver']['height']);
        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(640, $plan->renditions['saver']['width']);
        $this->assertSame(854, $plan->renditions['low']['width']);
        $this->assertSame(1920, $plan->renditions['high']['width']);
        $this->assertSame('', $plan->varStreamMap);
        $this->assertStringNotContainsString('split=', $plan->steps[0]->filterComplex);

        $saver = $plan->steps[0]->arguments;
        $low = $plan->steps[1]->arguments;
        $high = $plan->steps[2]->arguments;

        $this->assertSame('saver', $plan->steps[0]->id);
        $this->assertSame('low', $plan->steps[1]->id);
        $this->assertSame('high', $plan->steps[2]->id);
        $this->assertSame('280k', $this->valueAfter($saver, '-b:v:0'));
        $this->assertSame('320k', $this->valueAfter($saver, '-maxrate:v:0'));
        $this->assertSame('48k', $this->valueAfter($saver, '-b:a:0'));
        $this->assertSame('1', $this->valueAfter($saver, '-ac:a:0'));
        $this->assertSame('600k', $this->valueAfter($low, '-b:v:0'));
        $this->assertSame('650k', $this->valueAfter($low, '-maxrate:v:0'));
        $this->assertSame('1300k', $this->valueAfter($low, '-bufsize:v:0'));
        $this->assertNull($this->valueAfter($low, '-crf:v:0'));
        $this->assertSame('21', $this->valueAfter($high, '-crf:v:0'));
        $this->assertSame('3500k', $this->valueAfter($high, '-maxrate:v:0'));
        $this->assertSame('7000k', $this->valueAfter($high, '-bufsize:v:0'));
        $this->assertNull($this->valueAfter($high, '-b:v:0'));
        $this->assertSame('2', $this->valueAfter($low, '-threads:v:0'));
        $this->assertSame('2', $this->valueAfter($high, '-threads:v:0'));
        $this->assertSame('1', $this->valueAfter($low, '-filter_threads'));
        $this->assertStringContainsString('threads=2:lookahead-threads=1:rc-lookahead=20', (string) $this->valueAfter($low, '-x264-params:v:0'));
        $this->assertSame(config('resource_library.video.encoder.preset'), $this->valueAfter($low, '-preset:v:0'));
        $this->assertSame('main', $this->valueAfter($low, '-profile:v:0'));
        $this->assertSame('yuv420p', $this->valueAfter($low, '-pix_fmt:v:0'));
        $this->assertSame('30', $this->valueAfter($low, '-r:v:0'));
        $this->assertSame('64k', $this->valueAfter($low, '-b:a:0'));
        $this->assertSame('1', $this->valueAfter($low, '-ac:a:0'));
        $this->assertSame('96k', $this->valueAfter($high, '-b:a:0'));
        $this->assertContains('0:a:0', $low);
        $this->assertContains('0:a:0', $high);
        $this->assertNull($this->valueAfter($low, '-crf:v:1'));
        $this->assertNull($this->valueAfter($high, '-crf:v:1'));
    }

    public function test_single_pass_keeps_indexed_v0_v1_v2_flags(): void
    {
        $config = config('resource_library.video');
        $config['encoder']['mode'] = 'single_pass';
        $plan = (new HlsTranscodeCommandBuilder($config))
            ->build($this->probe(1920, 1080), '/in.mp4', '/tmp/x', '/tmp/x/key.info');

        $this->assertFalse($plan->isSequential());
        $this->assertStringContainsString('split=3', $plan->filterComplex);
        $this->assertSame('v:0,a:0,name:saver v:1,a:1,name:low v:2,a:2,name:high', $plan->varStreamMap);
        $this->assertSame('280k', $this->valueAfter($plan->arguments, '-b:v:0'));
        $this->assertSame('600k', $this->valueAfter($plan->arguments, '-b:v:1'));
        $this->assertSame('21', $this->valueAfter($plan->arguments, '-crf:v:2'));
        $this->assertSame('2', $this->valueAfter($plan->arguments, '-threads:v:0'));
        $this->assertSame('2', $this->valueAfter($plan->arguments, '-threads:v:1'));
        $this->assertSame('2', $this->valueAfter($plan->arguments, '-threads:v:2'));
        $this->assertSame('48k', $this->valueAfter($plan->arguments, '-b:a:0'));
        $this->assertSame('64k', $this->valueAfter($plan->arguments, '-b:a:1'));
        $this->assertSame('96k', $this->valueAfter($plan->arguments, '-b:a:2'));
    }

    public function test_720p_source_does_not_upscale_high(): void
    {
        $plan = $this->plan($this->probe(1280, 720, 30));

        $this->assertSame(360, $plan->renditions['saver']['height']);
        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(720, $plan->renditions['high']['height']);
        $this->assertSame(1280, $plan->renditions['high']['width']);
    }

    public function test_360p_source_gets_a_single_rendition_instead_of_duplicate_ones(): void
    {
        $plan = $this->plan($this->probe(640, 360, 24));

        $this->assertSame(['saver'], array_keys($plan->renditions));
        $this->assertCount(1, $plan->steps);
        $this->assertSame(360, $plan->renditions['saver']['height']);
        $this->assertSame('280k', $this->valueAfter($plan->steps[0]->arguments, '-b:v:0'));
        $this->assertEqualsWithDelta(24.0, $plan->outputFps, 0.01);
        $this->assertSame('96', $this->valueAfter($plan->steps[0]->arguments, '-g:v:0'));
        $this->assertStringContainsString('min(ih\,360)', $plan->steps[0]->filterComplex);
        $this->assertStringNotContainsString('min(ih\,480)', $plan->steps[0]->filterComplex);
    }

    public function test_480p_source_drops_the_duplicate_high_rendition(): void
    {
        $plan = $this->plan($this->probe(854, 480, 30));

        $this->assertSame(['saver', 'low'], array_keys($plan->renditions));
        $this->assertCount(2, $plan->steps);
    }

    public function test_single_pass_falls_back_to_sequential_when_only_one_rendition_remains(): void
    {
        $config = config('resource_library.video');
        $config['encoder']['mode'] = 'single_pass';
        $plan = (new HlsTranscodeCommandBuilder($config))
            ->build($this->probe(640, 360), '/in.mp4', '/tmp/x', '/tmp/x/key.info');

        $this->assertTrue($plan->isSequential());
        $this->assertSame(['saver'], array_keys($plan->renditions));
    }

    public function test_web_friendly_720p_h264_is_copied_first_and_saver_then_low_are_encoded_after(): void
    {
        $plan = $this->plan($this->webProbe(1280, 720, videoBitrate: 1_800_000));

        $this->assertSame(['high', 'saver', 'low'], array_map(fn ($s) => $s->id, $plan->steps));
        $copy = $plan->steps[0]->arguments;
        $this->assertSame('copy', $this->valueAfter($copy, '-c:v:0'));
        $this->assertSame('0:v:0', $this->valueAfter($copy, '-map'));
        $this->assertNull($this->valueAfter($copy, '-filter_complex'));
        $this->assertNull($this->valueAfter($copy, '-crf:v:0'));
        $this->assertSame('aac', $this->valueAfter($copy, '-c:a:0'));
        $this->assertContains('-hls_key_info_file', $copy);
        $this->assertSame('', $plan->steps[0]->filterComplex);

        $saver = $plan->steps[1]->arguments;
        $this->assertSame('libx264', $this->valueAfter($saver, '-c:v:0'));
        $this->assertStringContainsString('min(ih\,360)', $plan->steps[1]->filterComplex);

        $low = $plan->steps[2]->arguments;
        $this->assertSame('libx264', $this->valueAfter($low, '-c:v:0'));
        $this->assertStringContainsString('min(ih\,480)', $plan->steps[2]->filterComplex);

        $this->assertSame(['saver', 'low', 'high'], array_keys($plan->renditions));
        $this->assertSame(720, $plan->renditions['high']['height']);
        $this->assertSame('avc1.64001f', $plan->renditions['high']['codecs']);
        $this->assertSame('1800k', $plan->renditions['high']['video']['bitrate']);
        $this->assertLessThan($plan->steps[1]->progressFrom + 1, $plan->steps[0]->progressTo);
    }

    public function test_low_bitrate_360p_h264_is_copied_without_any_encode(): void
    {
        $plan = $this->plan($this->webProbe(640, 360, videoBitrate: 300_000));

        $this->assertCount(1, $plan->steps);
        $this->assertSame('saver', $plan->steps[0]->id);
        $this->assertSame('copy', $this->valueAfter($plan->steps[0]->arguments, '-c:v:0'));
        $this->assertSame('48k', $this->valueAfter($plan->steps[0]->arguments, '-b:a:0'));
    }

    public function test_copy_is_refused_for_high_bitrate_rotation_10bit_or_60fps_sources(): void
    {
        $builder = new HlsTranscodeCommandBuilder;

        $this->assertFalse($builder->layout($this->webProbe(1920, 1080, videoBitrate: 17_000_000))['high']['copy']);
        $this->assertFalse($builder->layout($this->webProbe(1280, 720, rotation: 90))['high']['copy']);
        $this->assertFalse($builder->layout($this->webProbe(1280, 720, pixFmt: 'yuv420p10le'))['high']['copy']);
        $this->assertFalse($builder->layout($this->webProbe(1280, 720, fps: 60))['high']['copy']);
        $this->assertFalse($builder->layout($this->probe(1280, 720))['high']['copy']);

        $config = config('resource_library.video');
        $config['copy']['enabled'] = false;
        $this->assertFalse((new HlsTranscodeCommandBuilder($config))->layout($this->webProbe(1280, 720))['high']['copy']);
    }

    public function test_probe_reads_profile_level_pix_fmt_and_rotation_from_ffprobe_json(): void
    {
        $probe = VideoProbe::fromFfprobeJson([
            'format' => ['duration' => '12.5', 'bit_rate' => '1900000'],
            'streams' => [
                [
                    'codec_type' => 'video', 'codec_name' => 'h264', 'width' => 1280, 'height' => 720,
                    'avg_frame_rate' => '30/1', 'pix_fmt' => 'yuv420p', 'profile' => 'Main', 'level' => 31,
                    'bit_rate' => '1750000', 'side_data_list' => [['rotation' => -90]],
                ],
                ['codec_type' => 'audio', 'codec_name' => 'aac', 'channels' => 2],
            ],
        ]);

        $this->assertSame('yuv420p', $probe->pixFmt);
        $this->assertSame(1_750_000, $probe->videoBitrate);
        $this->assertSame(270, $probe->rotation);
        $this->assertSame('avc1.4d401f', $probe->avcCodecString());
    }

    public function test_odd_source_dimensions_become_even_for_libx264(): void
    {
        $plan = $this->plan($this->probe(1917, 1080, 30));

        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(1918, $plan->renditions['high']['width']);
        $this->assertSame(0, $plan->renditions['high']['width'] % 2);
        $this->assertStringContainsString('min(ih\,1080)', $plan->steps[2]->filterComplex);
        $this->assertStringContainsString('scale=trunc(iw/2)*2:trunc(ih/2)*2', $plan->steps[2]->filterComplex);
    }

    public function test_odd_height_is_floored_not_upscaled(): void
    {
        $plan = $this->plan($this->probe(1920, 1079, 30));

        $this->assertSame(1078, $plan->renditions['high']['height']);
        $this->assertStringContainsString('min(ih\,1078)', $plan->steps[2]->filterComplex);
    }

    public function test_portrait_source_is_capped_to_even_1080_tall(): void
    {
        $plan = $this->plan($this->probe(1080, 1920, 30));

        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(270, $plan->renditions['low']['width']);
        $this->assertSame(608, $plan->renditions['high']['width']);
    }

    public function test_source_without_audio_omits_audio_maps(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 30, audio: false));

        $this->assertFalse($plan->hasAudio);
        $this->assertNotContains('0:a:0', $plan->steps[0]->arguments);
        $this->assertNotContains('0:a:0', $plan->steps[1]->arguments);
        $this->assertNull($plan->renditions['low']['audio']);
    }

    public function test_60fps_is_capped_to_30_in_both_renditions(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 60));

        $this->assertEqualsWithDelta(30.0, $plan->outputFps, 0.01);
        $this->assertStringContainsString('fps=30', $plan->steps[0]->filterComplex);
        $this->assertSame('30', $this->valueAfter($plan->steps[1]->arguments, '-r:v:0'));
        $this->assertSame('120', $this->valueAfter($plan->steps[1]->arguments, '-g:v:0'));
    }

    public function test_mux_queue_is_an_output_option_not_before_input(): void
    {
        $low = $this->plan($this->probe(1920, 1080))->steps[0]->arguments;
        $inputAt = array_search('-i', $low, true);
        $muxAt = array_search('-max_muxing_queue_size', $low, true);

        $this->assertNotFalse($inputAt);
        $this->assertNotFalse($muxAt);
        $this->assertGreaterThan($inputAt, $muxAt);
        $this->assertSame('2048', $this->valueAfter($low, '-max_muxing_queue_size'));
    }

    public function test_lavfi_probe_uses_t_and_short_filter_names(): void
    {
        $plan = (new HlsTranscodeCommandBuilder)
            ->buildLavfiTest('/tmp/x', '/tmp/x/key.info', 2);
        $args = $plan->steps[0]->arguments;

        $this->assertSame('lavfi', $this->valueAfter($args, '-f'));
        $this->assertContains('testsrc2=s=1280x720:r=30', $args);
        $this->assertContains('sine=f=1000', $args);
        $this->assertNotFalse(array_search('-t', $args, true));
        $this->assertSame('2', $this->valueAfter($args, '-t'));
        foreach ($args as $arg) {
            $this->assertStringNotContainsString('duration=', (string) $arg);
        }
        $inputAt = array_search('-i', $args, true);
        $muxAt = array_search('-max_muxing_queue_size', $args, true);
        $this->assertGreaterThan($inputAt, $muxAt);
    }

    public function test_encoder_override_lowers_threads_for_resource_retry(): void
    {
        $plan = (new HlsTranscodeCommandBuilder)
            ->build($this->probe(1920, 1080), '/in.mp4', '/tmp/x', '/tmp/x/key.info', [
                'threads' => 1,
                'preset' => 'veryfast',
                'rc_lookahead' => 10,
            ]);

        $this->assertSame('1', $this->valueAfter($plan->steps[0]->arguments, '-threads:v:0'));
        $this->assertSame('veryfast', $this->valueAfter($plan->steps[0]->arguments, '-preset:v:0'));
        $this->assertStringContainsString('rc-lookahead=10', (string) $this->valueAfter($plan->steps[0]->arguments, '-x264-params:v:0'));
    }

    private function plan(VideoProbe $probe): HlsFfmpegPlan
    {
        return (new HlsTranscodeCommandBuilder)
            ->build($probe, '/videos/in.mp4', '/tmp/uuid', '/tmp/uuid/key.info');
    }

    private function probe(int $width, int $height, float $fps = 30.0, bool $audio = true): VideoProbe
    {
        return new VideoProbe(
            width: $width,
            height: $height,
            fps: $fps,
            duration: 600.0,
            videoCodec: 'h264',
            bitrate: 5_000_000,
            hasAudio: $audio,
            audioChannels: $audio ? 2 : null,
            audioCodec: $audio ? 'aac' : null,
        );
    }

    private function webProbe(
        int $width,
        int $height,
        float $fps = 30.0,
        int $videoBitrate = 1_800_000,
        string $pixFmt = 'yuv420p',
        int $rotation = 0,
    ): VideoProbe {
        return new VideoProbe(
            width: $width,
            height: $height,
            fps: $fps,
            duration: 600.0,
            videoCodec: 'h264',
            bitrate: $videoBitrate + 96_000,
            hasAudio: true,
            audioChannels: 2,
            audioCodec: 'aac',
            pixFmt: $pixFmt,
            profile: 'High',
            level: 31,
            videoBitrate: $videoBitrate,
            rotation: $rotation,
        );
    }

    private function valueAfter(array $args, string $flag): ?string
    {
        $i = array_search($flag, $args, true);

        return $i === false ? null : ($args[$i + 1] ?? null);
    }
}
