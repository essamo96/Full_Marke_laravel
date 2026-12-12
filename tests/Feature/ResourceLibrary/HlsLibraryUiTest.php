<?php

namespace Tests\Feature\ResourceLibrary;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Models\SubjectResource;
use App\Services\ResourceLibrary\LibraryHealth;
use App\Services\ResourceLibrary\ResourceCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class HlsLibraryUiTest extends TestCase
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

    public function test_catalog_exposes_hls_fields_on_a_video_row(): void
    {
        $s = $this->scenario();
        $video = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/clip.mp4',
            'hls_status' => HlsStatus::Failed,
            'hls_progress' => 40,
            'hls_error' => 'ffmpeg exited 1',
        ]);

        $state = app(ResourceCatalog::class)->resourceState(
            $s['actorAdmin'],
            $video->fresh(['groupLinks', 'placements']),
            app(ResourceCatalog::class)->context($s['actorAdmin'], $s['subject']),
        );

        $this->assertSame('failed', $state['hls_status']);
        $this->assertSame(40, $state['hls_progress']);
        $this->assertSame('ffmpeg exited 1', $state['hls_error']);
        $this->assertFalse($state['has_hls']);
    }

    public function test_health_reports_missing_failed_and_orphaned_hls_packages(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('resources/plain.mp4', 'bytes');
        Storage::disk('protected_videos')->put('resources/broken.mp4', 'bytes');
        Storage::disk('protected_videos')->put('resources/ghost.mp4', 'bytes');

        $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/plain.mp4',
            'title' => 'بدون HLS',
            'hls_status' => HlsStatus::None,
        ]);
        $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/broken.mp4',
            'title' => 'فشل التحويل',
            'hls_status' => HlsStatus::Failed,
            'hls_error' => 'disk full',
        ]);
        $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/ghost.mp4',
            'title' => 'مجلد مفقود',
            'hls_status' => HlsStatus::Ready,
            'hls_path' => 'resources/ghost/hls/master.m3u8',
            'encryption_key_path' => 'keys/ghost.key',
        ]);

        $issues = collect(app(LibraryHealth::class)->scan($s['actorAdmin'], $s['subject'])['issues']);

        $this->assertSame('بدون HLS', $issues->firstWhere('code', 'hls_none')['items'][0]['label']);
        $this->assertSame('فشل التحويل', $issues->firstWhere('code', 'hls_failed')['items'][0]['label']);
        $this->assertSame('disk full', $issues->firstWhere('code', 'hls_failed')['items'][0]['detail']);
        $this->assertSame('مجلد مفقود', $issues->firstWhere('code', 'hls_missing')['items'][0]['label']);
    }

    public function test_admin_and_teacher_can_retry_failed_hls(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('resources/clip.mp4', 'bytes');
        $video = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/clip.mp4',
            'hls_status' => HlsStatus::Failed,
            'hls_error' => 'old',
        ]);

        $this->actingAs($s['teacher'], 'teacher')
            ->postJson(route('teacher.library.resources.hls.retry', ['key' => $video->getRouteKey()]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(HlsStatus::Queued, $video->fresh()->hls_status);
        $this->assertNull($video->fresh()->hls_error);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $video->id);
    }

    public function test_a_teacher_cannot_retry_a_colleagues_video(): void
    {
        $s = $this->scenario();
        $theirs = $this->makeResource($s, $s['lesson1'], [$s['groupC']], [
            'type' => 'video',
            'url' => 'resources/theirs.mp4',
            'hls_status' => HlsStatus::Failed,
        ]);

        $this->actingAs($s['teacher'], 'teacher')
            ->postJson(route('teacher.library.resources.hls.retry', ['key' => $theirs->getRouteKey()]))
            ->assertNotFound();

        Bus::assertNothingDispatched();
    }

    public function test_hls_progress_endpoint_returns_visible_videos_only(): void
    {
        $s = $this->scenario();
        $mine = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/mine.mp4',
            'hls_status' => HlsStatus::Processing,
            'hls_progress' => 45,
        ]);
        $theirs = $this->makeResource($s, $s['lesson1'], [$s['groupC']], [
            'type' => 'video',
            'url' => 'resources/theirs.mp4',
            'hls_status' => HlsStatus::Queued,
            'hls_progress' => 0,
        ]);

        $payload = $this->actingAs($s['teacher'], 'teacher')
            ->getJson(route('teacher.library.hls.progress', [
                'ids' => $mine->id.','.$theirs->id,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('items');

        $this->assertCount(1, $payload);
        $this->assertSame($mine->id, $payload[0]['id']);
        $this->assertSame('processing', $payload[0]['hls_status']);
        $this->assertSame(45, $payload[0]['hls_progress']);
    }

    public function test_preview_file_endpoint_still_serves_the_original_mp4(): void
    {
        $s = $this->scenario();
        Storage::disk('protected_videos')->put('resources/clip.mp4', 'mp4-bytes');
        $video = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/clip.mp4',
            'hls_status' => HlsStatus::Ready,
            'hls_path' => 'resources/clip/hls/master.m3u8',
            'original_filename' => 'clip.mp4',
        ]);

        foreach (['admin.resource-library.view', 'admin.subject_content.edit'] as $name) {
            $s['admin']->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'admin']));
        }

        $this->actingAs($s['admin'], 'admin')
            ->get(route('library.resources.file', ['key' => $video->getRouteKey()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_doctor_reports_the_video_section(): void
    {
        config(['resource_library.video.enabled' => false]);

        $code = Artisan::call('library:doctor');
        $output = Artisan::output();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Video / HLS', $output);
        $this->assertStringContainsString('disabled', $output);
        $this->assertStringContainsString('upload_max_filesize', $output);
        $this->assertStringContainsString('post_max_size', $output);
        $this->assertStringContainsString('max_execution_time', $output);
        $this->assertStringContainsString('hls_status', $output);
        $this->assertStringContainsString('none=', $output);
        $this->assertStringContainsString('queued=', $output);
        $this->assertStringContainsString('processing=', $output);
        $this->assertStringContainsString('ready=', $output);
        $this->assertStringContainsString('failed=', $output);
    }

    public function test_doctor_warns_loudly_when_video_queue_falls_back_to_short_retry_after(): void
    {
        config([
            'resource_library.video.enabled' => true,
            'resource_library.video.connection' => 'database',
        ]);

        $code = Artisan::call('library:doctor');
        $output = Artisan::output();

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString('VIDEO_QUEUE_CONNECTION is not database_videos', $output);
        $this->assertStringContainsString('retry_after (90s)', $output);
        $this->assertStringContainsString('marked failed/stalled', $output);
    }

    public function test_doctor_reports_queued_hls_when_no_videos_worker_is_listening(): void
    {
        $s = $this->scenario();
        $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/clip.mp4',
            'hls_status' => HlsStatus::Queued,
        ]);

        config([
            'resource_library.video.enabled' => true,
            'resource_library.video.connection' => 'database_videos',
        ]);

        Artisan::call('library:doctor');
        $output = Artisan::output();

        $this->assertStringContainsString('queued=', $output, $output);
        $this->assertStringContainsString('no worker is listening to the `videos` queue', $output, $output);
        $this->assertStringContainsString('queue:work database_videos --queue=videos --timeout=14500', $output, $output);
    }

    public function test_doctor_warns_when_app_url_is_http_and_rp_id_mismatches(): void
    {
        config([
            'resource_library.video.enabled' => false,
            'app.url' => 'http://wrong.example',
            'passkeys.relying_party_id' => 'academy.example.com',
        ]);

        $this->assertSame('http://wrong.example', (string) config('app.url'));
        $this->assertSame('academy.example.com', (string) config('passkeys.relying_party_id'));

        $code = Artisan::call('library:doctor');
        $output = Artisan::output();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('WebAuthn', $output, $output);
        $this->assertStringContainsString('wrong.example', $output, $output);
        $this->assertStringContainsString('APP_URL is not https', $output, $output);
        $this->assertStringContainsString('does not match rp_id', $output, $output);
    }

    public function test_admin_hls_preview_rewrites_playlists_and_keeps_keys_in_laravel(): void
    {
        config([
            'resource_library.video.accel' => 'nginx',
            'resource_library.video.accel_uri_prefix' => '/internal-protected-videos',
        ]);

        $s = $this->scenario();
        $video = $this->placedHlsVideo($s);
        $admin = $this->asAdmin($s);
        $key = $video->getRouteKey();

        $master = $admin->get(route('library.resources.hls.master', ['key' => $key]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')
            ->getContent();

        $this->assertStringContainsString('/hls/low/index.m3u8', $master);
        $this->assertStringNotContainsString('st=', $master);

        $variant = $admin->get(route('library.resources.hls.variant', ['key' => $key, 'rendition' => 'low']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('/hls/key', $variant);
        $this->assertStringContainsString('/hls/low/seg_0000.ts', $variant);

        $segment = $admin->get(route('library.resources.hls.segment', [
            'key' => $key,
            'rendition' => 'low',
            'segment' => 'seg_0000.ts',
        ]))->assertOk();

        $this->assertStringStartsWith('/internal-protected-videos/', (string) $segment->headers->get('X-Accel-Redirect'));
        $this->assertStringEndsWith('/low/seg_0000.ts', (string) $segment->headers->get('X-Accel-Redirect'));

        $keyResponse = $admin->get(route('library.resources.hls.key', ['key' => $key]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame('sixteen-byte-key', $keyResponse->getContent());
        $this->assertNull($keyResponse->headers->get('X-Accel-Redirect'));

        $mp4 = $admin->get(route('library.resources.file', ['key' => $key]))->assertOk();
        $this->assertStringStartsWith('/internal-protected-videos/', (string) $mp4->headers->get('X-Accel-Redirect'));
        $this->assertStringEndsWith('.mp4', (string) $mp4->headers->get('X-Accel-Redirect'));
    }

    public function test_teacher_cannot_preview_a_colleagues_hls_package(): void
    {
        $s = $this->scenario();
        $video = $this->placedHlsVideo($s);
        $video->forceFill(['is_shared' => false])->save();
        $video->groups()->sync([$s['groupA']->id]);

        $this->actingAs($s['colleague'], 'teacher')
            ->get(route('teacher.library.resources.hls.master', ['key' => $video->getRouteKey()]))
            ->assertNotFound();
    }

    public function test_catalog_marks_ready_videos_as_has_hls(): void
    {
        $s = $this->scenario();
        $video = $this->placedHlsVideo($s);

        $state = app(ResourceCatalog::class)->resourceState(
            $s['actorAdmin'],
            $video->fresh(['groupLinks', 'placements']),
            app(ResourceCatalog::class)->context($s['actorAdmin'], $s['subject']),
        );

        $this->assertTrue($state['has_hls']);
        $this->assertSame('ready', $state['hls_status']);
    }

    private function asAdmin(array $s)
    {
        foreach (['admin.resource-library.view', 'admin.subject_content.edit'] as $name) {
            $s['admin']->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'admin']));
        }

        return $this->actingAs($s['admin'], 'admin');
    }

    private function placedHlsVideo(array $s): SubjectResource
    {
        $path = 'resources/'.Str::uuid().'.mp4';
        Storage::disk('protected_videos')->put($path, 'mp4-bytes');
        $video = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => $path,
            'original_filename' => 'clip.mp4',
            'processing_status' => 'ready',
        ]);

        $uuid = pathinfo($path, PATHINFO_FILENAME);
        $disk = Storage::disk('protected_videos');
        $disk->put("resources/{$uuid}/hls/master.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-STREAM-INF:BANDWIDTH=600000',
            'low/index.m3u8',
        ]));
        $disk->put("resources/{$uuid}/hls/low/index.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-KEY:METHOD=AES-128,URI="key"',
            '#EXTINF:4.0,',
            'seg_0000.ts',
            '#EXT-X-ENDLIST',
        ]));
        $disk->put("resources/{$uuid}/hls/low/seg_0000.ts", 'ts-bytes');
        $disk->put("keys/{$uuid}.key", 'sixteen-byte-key');

        $video->forceFill([
            'hls_status' => HlsStatus::Ready,
            'hls_path' => "resources/{$uuid}/hls/master.m3u8",
            'encryption_key_path' => "keys/{$uuid}.key",
            'hls_ready_at' => now(),
        ])->save();

        return $video->fresh();
    }
}
