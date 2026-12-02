<?php

namespace Tests\Unit\Video;

use App\Services\Video\VideoProbe;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VideoProbeTest extends TestCase
{
    public function test_parses_1080p_with_audio(): void
    {
        $probe = VideoProbe::fromFfprobeJson($this->ffprobe(
            width: 1920,
            height: 1080,
            fps: '30/1',
            duration: '600.4',
            withAudio: true,
        ));

        $this->assertSame(1920, $probe->width);
        $this->assertSame(1080, $probe->height);
        $this->assertEqualsWithDelta(30.0, $probe->fps, 0.01);
        $this->assertEqualsWithDelta(600.4, $probe->duration, 0.01);
        $this->assertTrue($probe->hasAudio);
        $this->assertSame(2, $probe->audioChannels);
        $this->assertSame('h264', $probe->videoCodec);
    }

    public function test_parses_360p_without_audio(): void
    {
        $probe = VideoProbe::fromFfprobeJson($this->ffprobe(
            width: 640,
            height: 360,
            fps: '24/1',
            duration: '120',
            withAudio: false,
        ));

        $this->assertSame(360, $probe->height);
        $this->assertFalse($probe->hasAudio);
        $this->assertNull($probe->audioChannels);
        $this->assertEqualsWithDelta(24.0, $probe->fps, 0.01);
    }

    public function test_parses_fractional_60fps(): void
    {
        $probe = VideoProbe::fromFfprobeJson($this->ffprobe(
            width: 1920,
            height: 1080,
            fps: '60/1',
            duration: '10',
            withAudio: true,
            avgFrameRate: '60000/1001',
        ));

        $this->assertEqualsWithDelta(59.94, $probe->fps, 0.02);
    }

    public function test_rejects_file_with_no_video_stream(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VideoProbe::fromFfprobeJson([
            'streams' => [
                ['codec_type' => 'audio', 'codec_name' => 'aac', 'channels' => 2],
            ],
            'format' => ['duration' => '10'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ffprobe(
        int $width,
        int $height,
        string $fps,
        string $duration,
        bool $withAudio,
        ?string $avgFrameRate = null,
    ): array {
        $streams = [[
            'codec_type' => 'video',
            'codec_name' => 'h264',
            'width' => $width,
            'height' => $height,
            'r_frame_rate' => $fps,
            'avg_frame_rate' => $avgFrameRate ?? $fps,
            'bit_rate' => '5000000',
        ]];

        if ($withAudio) {
            $streams[] = [
                'codec_type' => 'audio',
                'codec_name' => 'aac',
                'channels' => 2,
            ];
        }

        return [
            'streams' => $streams,
            'format' => [
                'duration' => $duration,
                'bit_rate' => '5200000',
            ],
        ];
    }
}
