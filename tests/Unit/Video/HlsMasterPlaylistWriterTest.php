<?php

namespace Tests\Unit\Video;

use App\Services\Video\FfprobeVideoInspector;
use App\Services\Video\HlsFfmpegPlan;
use App\Services\Video\HlsMasterPlaylistWriter;
use Tests\TestCase;

class HlsMasterPlaylistWriterTest extends TestCase
{
    public function test_codecs_match_main_profile_levels(): void
    {
        $writer = new HlsMasterPlaylistWriter;
        $this->assertSame('avc1.4d401f,mp4a.40.2', $writer->codecs(480, 30, true));
        $this->assertSame('avc1.4d401f,mp4a.40.2', $writer->codecs(720, 30, true));
        $this->assertSame('avc1.4d4028,mp4a.40.2', $writer->codecs(1080, 30, true));
        $this->assertSame('avc1.4d4028', $writer->codecs(1080, 30, false));
    }

    public function test_writes_master_with_bandwidth_resolution_and_variant_uris(): void
    {
        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hls-master-'.bin2hex(random_bytes(4));
        mkdir($tmp.'/low', 0777, true);
        mkdir($tmp.'/high', 0777, true);
        file_put_contents($tmp.'/low/index.m3u8', "#EXTM3U\n");
        file_put_contents($tmp.'/high/index.m3u8', "#EXTM3U\n");

        $plan = new HlsFfmpegPlan(
            mode: 'sequential',
            arguments: [],
            steps: [],
            renditions: [
                'low' => [
                    'id' => 'low',
                    'label' => 'low',
                    'width' => 854,
                    'height' => 480,
                    'fps' => 30.0,
                    'video' => ['bitrate' => '600k', 'maxrate' => '650k'],
                    'audio' => ['codec' => 'aac', 'bitrate' => '64k'],
                ],
                'high' => [
                    'id' => 'high',
                    'label' => 'high',
                    'width' => 1920,
                    'height' => 1080,
                    'fps' => 30.0,
                    'video' => ['crf' => 21, 'maxrate' => '3500k'],
                    'audio' => ['codec' => 'aac', 'bitrate' => '96k'],
                ],
            ],
            outputFps: 30.0,
            hasAudio: true,
            filterComplex: '',
            varStreamMap: '',
        );

        $writer = new HlsMasterPlaylistWriter;
        $writer->write($tmp, $plan, app(FfprobeVideoInspector::class));
        $master = file_get_contents($tmp.'/master.m3u8');

        $this->assertStringContainsString('#EXTM3U', $master);
        $this->assertStringContainsString('RESOLUTION=854x480', $master);
        $this->assertStringContainsString('RESOLUTION=1920x1080', $master);
        $this->assertStringContainsString('BANDWIDTH=714000', $master);
        $this->assertStringContainsString('low/index.m3u8', $master);
        $this->assertStringContainsString('high/index.m3u8', $master);
        $this->assertStringContainsString('avc1.4d401f,mp4a.40.2', $master);
        $this->assertStringContainsString('avc1.4d4028,mp4a.40.2', $master);

        $writer->write($tmp, $plan, app(FfprobeVideoInspector::class), ['low']);
        $partial = file_get_contents($tmp.'/master.m3u8');
        $this->assertStringContainsString('low/index.m3u8', $partial);
        $this->assertStringContainsString('RESOLUTION=854x480', $partial);
        $this->assertStringNotContainsString('high/index.m3u8', $partial);
        $this->assertStringNotContainsString('1920x1080', $partial);

        foreach (['low', 'high'] as $id) {
            @unlink($tmp.'/'.$id.'/index.m3u8');
            @rmdir($tmp.'/'.$id);
        }
        @unlink($tmp.'/master.m3u8');
        @rmdir($tmp);
    }
}
