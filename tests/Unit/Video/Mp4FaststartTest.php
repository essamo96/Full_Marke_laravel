<?php

namespace Tests\Unit\Video;

use App\Services\Video\MediaBinaries;
use App\Services\Video\Mp4Faststart;
use PHPUnit\Framework\TestCase;

class Mp4FaststartTest extends TestCase
{
    public function test_moov_before_mdat_does_not_need_rewrite(): void
    {
        $path = $this->writeBoxes([
            $this->box('ftyp', 'isom'),
            $this->box('moov', 'x'),
            $this->box('mdat', str_repeat('v', 32)),
        ]);

        try {
            $this->assertFalse($this->service()->needsRewrite($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_mdat_before_moov_needs_rewrite(): void
    {
        $path = $this->writeBoxes([
            $this->box('ftyp', 'isom'),
            $this->box('mdat', str_repeat('v', 32)),
            $this->box('moov', 'x'),
        ]);

        try {
            $this->assertTrue($this->service()->needsRewrite($path));
        } finally {
            @unlink($path);
        }
    }

    private function service(): Mp4Faststart
    {
        return new Mp4Faststart(new MediaBinaries);
    }

    /**
     * @param  list<string>  $boxes
     */
    private function writeBoxes(array $boxes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($path, implode('', $boxes));

        return $path;
    }

    private function box(string $type, string $payload): string
    {
        $size = 8 + strlen($payload);

        return pack('N', $size).$type.$payload;
    }
}
