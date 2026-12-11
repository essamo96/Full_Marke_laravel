<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsArtifactStore;
use App\Services\Video\HlsPaths;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HlsArtifactStoreTest extends TestCase
{
    public function test_publish_moves_tmp_to_hls_and_deletes_the_temp_folder(): void
    {
        Storage::fake('protected_videos');

        $paths = new HlsPaths('resources', [
            'directory' => 'hls',
            'keys_directory' => 'keys',
            'tmp_directory' => 'tmp',
            'master_name' => 'master.m3u8',
            'index_name' => 'index.m3u8',
            'segment_pattern' => 'seg_%04d.ts',
            'allowed_renditions' => ['low', 'high'],
        ]);
        $store = new HlsArtifactStore($paths);
        $uuid = '11111111-2222-3333-4444-555555555555';

        $tmp = $store->prepareTmp($uuid, ['low', 'high']);
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'master.m3u8', "#EXTM3U\n");
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'low'.DIRECTORY_SEPARATOR.'index.m3u8', "#EXTM3U\n");
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'high'.DIRECTORY_SEPARATOR.'index.m3u8', "#EXTM3U\n");
        $store->writeKey($uuid);

        $store->publish($uuid);

        $disk = Storage::disk('protected_videos');
        $this->assertTrue($disk->exists($paths->masterPath($uuid)));
        $this->assertTrue($disk->exists($paths->variantIndex($uuid, 'low')));
        $this->assertFalse($disk->exists($paths->tmpDir($uuid).'/master.m3u8'));
        $this->assertDirectoryDoesNotExist($store->absolute($paths->tmpDir($uuid)));
    }

    public function test_publish_live_copies_a_rendition_and_keeps_tmp_for_the_next_encode(): void
    {
        Storage::fake('protected_videos');

        $paths = new HlsPaths('resources', [
            'directory' => 'hls',
            'keys_directory' => 'keys',
            'tmp_directory' => 'tmp',
            'master_name' => 'master.m3u8',
            'index_name' => 'index.m3u8',
            'segment_pattern' => 'seg_%04d.ts',
            'allowed_renditions' => ['low', 'high'],
        ]);
        $store = new HlsArtifactStore($paths);
        $uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

        $tmp = $store->prepareTmp($uuid, ['low', 'high']);
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'master.m3u8', "#EXTM3U\nlow/index.m3u8\n");
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'low'.DIRECTORY_SEPARATOR.'index.m3u8', "#EXTM3U\n");
        file_put_contents($tmp.DIRECTORY_SEPARATOR.'low'.DIRECTORY_SEPARATOR.'seg_0000.ts', 'ts');
        $store->writeKey($uuid);

        $store->publishLive($uuid, ['low']);

        $disk = Storage::disk('protected_videos');
        $this->assertTrue($disk->exists($paths->masterPath($uuid)));
        $this->assertTrue($disk->exists($paths->variantIndex($uuid, 'low')));
        $this->assertSame(['low'], $store->publishedRenditions($uuid));
        $this->assertTrue($store->outputLooksPlayable($uuid, ['low']));
        $this->assertFalse($store->outputLooksComplete($uuid));
        $this->assertTrue(is_file($tmp.DIRECTORY_SEPARATOR.'low'.DIRECTORY_SEPARATOR.'index.m3u8'));
        $this->assertTrue(is_file($tmp.DIRECTORY_SEPARATOR.'master.m3u8'));
    }

    public function test_purge_tmp_is_safe_when_the_folder_is_already_gone(): void
    {
        Storage::fake('protected_videos');
        $store = new HlsArtifactStore(new HlsPaths('resources', [
            'directory' => 'hls',
            'keys_directory' => 'keys',
            'tmp_directory' => 'tmp',
            'master_name' => 'master.m3u8',
            'index_name' => 'index.m3u8',
            'allowed_renditions' => ['low', 'high'],
        ]));

        $store->purgeTmp('does-not-exist');

        $this->assertTrue(true);
    }
}
