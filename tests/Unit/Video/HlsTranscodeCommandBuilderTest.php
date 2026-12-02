<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsFfmpegPlan;
use App\Services\Video\HlsTranscodeCommandBuilder;
use App\Services\Video\VideoProbe;
use Tests\TestCase;

class HlsTranscodeCommandBuilderTest extends TestCase
{
    public function test_1080p_source_gets_480p_low_and_1080p_high(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 30));

        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(854, $plan->renditions['low']['width']);
        $this->assertSame(1920, $plan->renditions['high']['width']);
        $this->assertSame('v:0,a:0,name:low v:1,a:1,name:high', $plan->varStreamMap);
        $this->assertStringContainsString('split=2', $plan->filterComplex);
        $this->assertStringNotContainsString('fps=', $plan->filterComplex);

        $this->assertSame('600k', $this->valueAfter($plan->arguments, '-b:v:0'));
        $this->assertSame('650k', $this->valueAfter($plan->arguments, '-maxrate:v:0'));
        $this->assertSame('21', $this->valueAfter($plan->arguments, '-crf:v:1'));
        $this->assertSame('3500k', $this->valueAfter($plan->arguments, '-maxrate:v:1'));
        $this->assertSame('main', $this->valueAfter($plan->arguments, '-profile:v:0'));
        $this->assertSame('yuv420p', $this->valueAfter($plan->arguments, '-pix_fmt:v:0'));
        $this->assertSame('slow', $this->valueAfter($plan->arguments, '-preset:v:0'));
        $this->assertSame('expr:gte(t,n_forced*4)', $this->valueAfter($plan->arguments, '-force_key_frames:v:0'));
        $this->assertSame('expr:gte(t,n_forced*4)', $this->valueAfter($plan->arguments, '-force_key_frames:v:1'));
        $this->assertSame('0', $this->valueAfter($plan->arguments, '-sc_threshold:v:0'));
        $this->assertSame('4', $this->valueAfter($plan->arguments, '-hls_time'));
        $this->assertSame('vod', $this->valueAfter($plan->arguments, '-hls_playlist_type'));
        $this->assertSame('64k', $this->valueAfter($plan->arguments, '-b:a:0'));
        $this->assertSame('1', $this->valueAfter($plan->arguments, '-ac:a:0'));
        $this->assertSame('96k', $this->valueAfter($plan->arguments, '-b:a:1'));
        $this->assertSame('120', $this->valueAfter($plan->arguments, '-g:v:0'));
        $this->assertContains('-map', $plan->arguments);
        $this->assertContains('0:a:0', $plan->arguments);
    }

    public function test_720p_source_does_not_upscale_high(): void
    {
        $plan = $this->plan($this->probe(1280, 720, 30));

        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(720, $plan->renditions['high']['height']);
        $this->assertSame(1280, $plan->renditions['high']['width']);
    }

    public function test_360p_source_keeps_both_renditions_at_360_with_low_bitrate(): void
    {
        $plan = $this->plan($this->probe(640, 360, 24));

        $this->assertSame(360, $plan->renditions['low']['height']);
        $this->assertSame(360, $plan->renditions['high']['height']);
        $this->assertSame('600k', $this->valueAfter($plan->arguments, '-b:v:0'));
        $this->assertSame('21', $this->valueAfter($plan->arguments, '-crf:v:1'));
        $this->assertEqualsWithDelta(24.0, $plan->outputFps, 0.01);
        $this->assertSame('96', $this->valueAfter($plan->arguments, '-g:v:0'));
        $this->assertStringContainsString('min(ih\,360)', $plan->filterComplex);
        $this->assertStringNotContainsString('min(ih\,480)', $plan->filterComplex);
        $this->assertStringContainsString('scale=trunc(iw/2)*2:trunc(ih/2)*2', $plan->filterComplex);
        $this->assertStringContainsString('setsar=1', $plan->filterComplex);
        $this->assertStringContainsString('format=yuv420p', $plan->filterComplex);
        $this->assertStringNotContainsString("h='max", $plan->filterComplex);
    }

    public function test_odd_source_dimensions_become_even_for_libx264(): void
    {
        $plan = $this->plan($this->probe(1917, 1080, 30));

        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(1918, $plan->renditions['high']['width']);
        $this->assertSame(0, $plan->renditions['high']['width'] % 2);
        $this->assertSame(0, $plan->renditions['low']['width'] % 2);
        $this->assertSame(0, $plan->renditions['low']['height'] % 2);
        $this->assertStringContainsString('min(ih\,1080)', $plan->filterComplex);
        $this->assertStringContainsString('scale=trunc(iw/2)*2:trunc(ih/2)*2', $plan->filterComplex);
        $this->assertSame(2, substr_count($plan->filterComplex, 'format=yuv420p'));
        $this->assertSame(2, substr_count($plan->filterComplex, 'setsar=1'));
        $this->assertStringNotContainsString('force_divisible_by', $plan->filterComplex);
    }

    public function test_odd_height_is_floored_not_upscaled(): void
    {
        $plan = $this->plan($this->probe(1920, 1079, 30));

        $this->assertSame(1078, $plan->renditions['high']['height']);
        $this->assertSame(0, $plan->renditions['high']['width'] % 2);
        $this->assertStringContainsString('min(ih\,1078)', $plan->filterComplex);
    }

    public function test_portrait_source_is_capped_to_even_1080_tall(): void
    {
        $plan = $this->plan($this->probe(1080, 1920, 30));

        $this->assertSame(480, $plan->renditions['low']['height']);
        $this->assertSame(1080, $plan->renditions['high']['height']);
        $this->assertSame(270, $plan->renditions['low']['width']);
        $this->assertSame(608, $plan->renditions['high']['width']);
        $this->assertSame(0, $plan->renditions['low']['width'] % 2);
        $this->assertSame(0, $plan->renditions['high']['width'] % 2);
    }

    public function test_source_without_audio_omits_audio_maps(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 30, audio: false));

        $this->assertFalse($plan->hasAudio);
        $this->assertSame('v:0,name:low v:1,name:high', $plan->varStreamMap);
        $this->assertNotContains('0:a:0', $plan->arguments);
        $this->assertNull($plan->renditions['low']['audio']);
        $this->assertNull($plan->renditions['high']['audio']);
    }

    public function test_60fps_is_capped_to_30_in_both_renditions(): void
    {
        $plan = $this->plan($this->probe(1920, 1080, 60));

        $this->assertEqualsWithDelta(30.0, $plan->outputFps, 0.01);
        $this->assertStringContainsString('fps=30', $plan->filterComplex);
        $this->assertSame('120', $this->valueAfter($plan->arguments, '-g:v:1'));
    }

    public function test_encoder_flags_are_read_from_config_not_hardcoded(): void
    {
        $config = config('resource_library.video');
        $config['renditions']['low']['video_bitrate'] = '400k';
        $config['common']['preset'] = 'medium';
        $config['hls_time'] = 6;

        $plan = (new HlsTranscodeCommandBuilder($config))
            ->build($this->probe(1920, 1080), '/in.mp4', '/tmp/x', '/tmp/x/key.info');

        $this->assertSame('400k', $this->valueAfter($plan->arguments, '-b:v:0'));
        $this->assertSame('medium', $this->valueAfter($plan->arguments, '-preset:v:0'));
        $this->assertSame('6', $this->valueAfter($plan->arguments, '-hls_time'));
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

    private function valueAfter(array $args, string $flag): ?string
    {
        $i = array_search($flag, $args, true);

        return $i === false ? null : ($args[$i + 1] ?? null);
    }
}
