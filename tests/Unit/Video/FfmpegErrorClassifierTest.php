<?php

namespace Tests\Unit\Video;

use App\Services\Video\FfmpegErrorClassifier;
use PHPUnit\Framework\TestCase;

class FfmpegErrorClassifierTest extends TestCase
{
    public function test_hostinger_second_encoder_open_is_a_resource_failure(): void
    {
        $stderr = <<<'ERR'
[vost#0:2/libx264 @ 0x7cf0d40] Error while opening encoder - maybe incorrect parameters such as bit_rate, rate, width or height.
[fc#0 @ 0x7cf0e00] Error sending frames to consumers: Generic error in an external library
[vost#0:2/libx264 @ 0x7cf0d40] Could not open encoder before EOF
[vost#0:2/libx264 @ 0x7cf0d40] Task finished with error code: -22 (Invalid argument)
ERR;

        $c = new FfmpegErrorClassifier;
        $this->assertSame(FfmpegErrorClassifier::RESOURCE, $c->classify($stderr, 187));
        $this->assertStringContainsString('opening encoder', $c->headline($stderr));
        $this->assertNotEmpty($c->x264Errors($stderr."\nx264 [error]: malloc of 0 bytes failed"));
    }

    public function test_filter_eval_is_a_command_failure(): void
    {
        $stderr = "[Parsed_scale_1] Error when evaluating the expression 'max(2\\,2*floor(min(ih\\,1080)/2))'\nError reinitializing filters!";
        $c = new FfmpegErrorClassifier;
        $this->assertSame(FfmpegErrorClassifier::COMMAND, $c->classify($stderr, 1));
        $this->assertFalse($c->isResource($stderr, 1));
    }

    public function test_killed_and_pthread_are_resource_failures(): void
    {
        $c = new FfmpegErrorClassifier;
        $this->assertSame(FfmpegErrorClassifier::RESOURCE, $c->classify("Killed", 137));
        $this->assertSame(FfmpegErrorClassifier::RESOURCE, $c->classify('x264 [error]: pthread_create failed', 1));
        $this->assertSame('x264 [error]: pthread_create failed', $c->headline("noise\nx264 [error]: pthread_create failed\nend"));
    }

    public function test_missing_file_is_a_command_failure(): void
    {
        $c = new FfmpegErrorClassifier;
        $this->assertSame(FfmpegErrorClassifier::COMMAND, $c->classify('No such file or directory', 1));
    }

    public function test_opening_input_files_is_a_command_failure(): void
    {
        $stderr = "Error opening input files: Invalid argument\n";
        $c = new FfmpegErrorClassifier;
        $this->assertSame(FfmpegErrorClassifier::COMMAND, $c->classify($stderr, 234));
        $this->assertFalse($c->isResource($stderr, 234));
    }
}
