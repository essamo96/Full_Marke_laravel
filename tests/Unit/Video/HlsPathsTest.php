<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsPaths;
use PHPUnit\Framework\TestCase;

class HlsPathsTest extends TestCase
{
    public function test_layout_uses_file_uuid_not_numeric_id(): void
    {
        $paths = new HlsPaths('resources', [
            'directory' => 'hls',
            'keys_directory' => 'keys',
            'tmp_directory' => 'tmp',
            'master_name' => 'master.m3u8',
            'index_name' => 'index.m3u8',
            'segment_pattern' => 'seg_%04d.ts',
            'allowed_renditions' => ['low', 'high'],
        ]);

        $uuid = $paths->uuidFromUrl('resources/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.mp4');

        $this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $uuid);
        $this->assertSame('tmp/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $paths->tmpDir($uuid));
        $this->assertSame('resources/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee/hls', $paths->hlsDir($uuid));
        $this->assertSame('resources/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee/hls/master.m3u8', $paths->masterPath($uuid));
        $this->assertSame('keys/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.key', $paths->keyPath($uuid));
        $this->assertSame(
            'resources/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee/hls/low/index.m3u8',
            $paths->variantIndex($uuid, 'low')
        );
    }
}
