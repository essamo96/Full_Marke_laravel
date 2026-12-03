<?php

namespace Tests\Feature\ResourceLibrary;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Services\ResourceLibrary\ContentManager;
use App\Services\ResourceLibrary\IncomingUploads;
use App\Services\ResourceLibrary\PlacementManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class HlsDispatchTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('protected_videos');
        config(['resource_library.video.enabled' => true]);
        Bus::fake();
    }

    public function test_uploading_a_video_keeps_processing_ready_and_queues_hls(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('incoming/clip.mp4', 'fake-video-bytes');

        $resource = $this->content()->createResource(
            $s['actorAdmin'],
            $s['subject'],
            [
                'title' => 'محاضرة',
                'type' => 'video',
                'uploaded_path' => 'incoming/clip.mp4',
                'original_filename' => 'clip.mp4',
            ],
            [$s['lesson1']],
        )->data['resource'];

        $this->assertSame('ready', $resource->processing_status);
        $this->assertSame(HlsStatus::Queued, $resource->hls_status);
        $this->assertSame(0, $resource->hls_progress);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $resource->id);
    }

    public function test_mp4_storage_mode_does_not_queue_hls(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('incoming/clip.mp4', 'fake-video-bytes');

        $resource = $this->content()->createResource(
            $s['actorAdmin'],
            $s['subject'],
            [
                'title' => 'محاضرة MP4',
                'type' => 'video',
                'uploaded_path' => 'incoming/clip.mp4',
                'original_filename' => 'clip.mp4',
                'storage_mode' => 'mp4',
            ],
            [$s['lesson1']],
        )->data['resource'];

        $this->assertSame('mp4', $resource->storage_mode);
        $this->assertSame('ready', $resource->processing_status);
        $this->assertNotSame(\App\Enums\HlsStatus::Queued, $resource->hls_status);
        Bus::assertNotDispatched(ProcessLessonVideo::class);
    }

    public function test_mp4_mode_rejects_oversize_files_before_ingest(): void
    {
        $s = $this->scenario();
        config([
            'telegram.chat_video_max_bytes' => 10,
            'resource_library.upload.max_mp4_video_bytes' => 10,
        ]);
        Storage::disk('protected_videos')->put('incoming/clip.mp4', 'sixteen-byte-file');

        try {
            $this->content()->createResource(
                $s['actorAdmin'],
                $s['subject'],
                [
                    'title' => 'ضخم',
                    'type' => 'video',
                    'uploaded_path' => 'incoming/clip.mp4',
                    'original_filename' => 'clip.mp4',
                    'storage_mode' => 'mp4',
                ],
                [$s['lesson1']],
            );
            $this->fail('oversized MP4 must be rejected before ingest');
        } catch (\App\Services\ResourceLibrary\LibraryException $e) {
            $this->assertSame('video_too_large', $e->errorCode);
        }

        Bus::assertNotDispatched(ProcessLessonVideo::class);
        Storage::disk('protected_videos')->assertExists('incoming/clip.mp4');
    }

    public function test_encrypted_mode_rejects_oversize_files_before_hls_queue(): void
    {
        $s = $this->scenario();
        config([
            'resource_library.upload.max_encrypted_video_bytes' => 10,
            'resource_library.upload.max_video_bytes' => 10,
        ]);
        Storage::disk('protected_videos')->put('incoming/clip.mp4', 'sixteen-byte-file');

        try {
            $this->content()->createResource(
                $s['actorAdmin'],
                $s['subject'],
                [
                    'title' => 'ضخم HLS',
                    'type' => 'video',
                    'uploaded_path' => 'incoming/clip.mp4',
                    'original_filename' => 'clip.mp4',
                    'storage_mode' => 'encrypted',
                ],
                [$s['lesson1']],
            );
            $this->fail('oversized encrypted video must be rejected before the HLS queue');
        } catch (\App\Services\ResourceLibrary\LibraryException $e) {
            $this->assertSame('video_too_large', $e->errorCode);
        }

        Bus::assertNotDispatched(ProcessLessonVideo::class);
        Storage::disk('protected_videos')->assertExists('incoming/clip.mp4');
    }

    public function test_an_external_video_link_is_not_transcoded(): void
    {
        $s = $this->scenario();

        $this->content()->createResource(
            $s['actorAdmin'],
            $s['subject'],
            ['title' => 'يوتيوب', 'type' => 'video', 'url' => 'https://youtu.be/abc123def45'],
            [$s['lesson1']],
        );

        Bus::assertNotDispatched(ProcessLessonVideo::class);
    }

    public function test_replacing_the_file_deletes_old_hls_and_requeues(): void
    {
        $s = $this->scenario();
        $uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
        $path = "resources/{$uuid}.mp4";
        $disk = Storage::disk('protected_videos');
        $disk->put($path, 'old-bytes');
        $disk->put("resources/{$uuid}/hls/master.m3u8", '#EXTM3U');
        $disk->put("resources/{$uuid}/hls/low/index.m3u8", '#EXTM3U');
        $disk->put("keys/{$uuid}.key", 'secret-key');
        $disk->put('incoming/new.mp4', 'new-bytes');

        $resource = $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => $path,
            'processing_status' => 'ready',
            'hls_status' => HlsStatus::Ready,
            'hls_path' => "resources/{$uuid}/hls/master.m3u8",
            'encryption_key_path' => "keys/{$uuid}.key",
            'hls_progress' => 100,
        ]);

        $this->content()->updateResource($s['actorAdmin'], $resource, [
            'title' => $resource->title,
            'uploaded_path' => 'incoming/new.mp4',
            'original_filename' => 'new.mp4',
        ]);

        $resource->refresh();
        $this->assertSame('ready', $resource->processing_status);
        $this->assertSame(HlsStatus::Queued, $resource->hls_status);
        $this->assertNull($resource->hls_path);
        $this->assertNull($resource->encryption_key_path);
        $disk->assertMissing("resources/{$uuid}/hls/master.m3u8");
        $disk->assertMissing("keys/{$uuid}.key");
        $this->assertNotSame($path, $resource->url);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $resource->id);
    }

    public function test_force_delete_removes_hls_package_and_key(): void
    {
        $s = $this->scenario();
        $uuid = 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
        $path = "resources/{$uuid}.mp4";
        $disk = Storage::disk('protected_videos');
        $disk->put($path, 'bytes');
        $disk->put("resources/{$uuid}/hls/master.m3u8", '#EXTM3U');
        $disk->put("keys/{$uuid}.key", 'secret-key');

        $resource = $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => $path,
            'hls_status' => HlsStatus::Ready,
            'hls_path' => "resources/{$uuid}/hls/master.m3u8",
            'encryption_key_path' => "keys/{$uuid}.key",
        ]);

        $this->content()->forceDeleteResource($s['actorAdmin'], $resource);

        $disk->assertMissing($path);
        $disk->assertMissing("resources/{$uuid}/hls/master.m3u8");
        $disk->assertMissing("keys/{$uuid}.key");
    }

    public function test_relinking_a_missing_video_requeues_hls(): void
    {
        $s = $this->scenario();
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/gone.mp4',
            'hls_status' => HlsStatus::Failed,
            'hls_error' => 'old',
        ]);
        Storage::disk('protected_videos')->put('incoming/found.mp4', 'video-bytes');
        app(IncomingUploads::class)->register('incoming/found.mp4', 'found.mp4', $s['actorAdmin']);

        app(IncomingUploads::class)->relink($s['actorAdmin'], $resource, 'incoming/found.mp4');

        $resource->refresh();
        $this->assertSame('ready', $resource->processing_status);
        $this->assertSame(HlsStatus::Queued, $resource->hls_status);
        $this->assertNull($resource->hls_error);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $resource->id);
    }

    public function test_prune_originals_skips_videos_stored_as_mp4(): void
    {
        $s = $this->scenario();
        $path = 'resources/keep-for-chat.mp4';
        Storage::disk('protected_videos')->put($path, 'keep-bytes');

        $resource = $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => $path,
            'storage_mode' => 'mp4',
            'hls_status' => HlsStatus::Ready,
            'hls_path' => 'resources/keep-for-chat/hls/master.m3u8',
        ]);

        $this->artisan('library:prune-originals', ['--id' => $resource->id])->assertSuccessful();

        Storage::disk('protected_videos')->assertExists($path);
    }

    public function test_creating_into_general_still_queues_hls(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('incoming/clip.mp4', 'bytes');

        $resource = $this->content()->createResource(
            $s['actorAdmin'],
            $s['subject'],
            ['title' => 'مرفق', 'type' => 'video', 'uploaded_path' => 'incoming/clip.mp4'],
            [PlacementManager::GENERAL],
        )->data['resource'];

        $this->assertSame(HlsStatus::Queued, $resource->hls_status);
        Bus::assertDispatched(ProcessLessonVideo::class);
    }

    private function content(): ContentManager
    {
        return app(ContentManager::class);
    }
}
