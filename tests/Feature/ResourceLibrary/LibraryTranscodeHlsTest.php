<?php

namespace Tests\Feature\ResourceLibrary;

use App\Enums\HlsStatus;
use App\Jobs\ProcessLessonVideo;
use App\Models\Subject;
use App\Models\SubjectResource;
use App\Models\VideoAccessLog;
use App\Services\Video\HlsTranscodeDispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class LibraryTranscodeHlsTest extends TestCase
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

    public function test_command_requires_a_selector(): void
    {
        $this->artisan('library:transcode-hls')->assertFailed();
    }

    public function test_sync_requires_an_id(): void
    {
        $this->artisan('library:transcode-hls', ['--all' => true, '--sync' => true])->assertFailed();
    }

    public function test_dry_run_lists_videos_without_hls_and_skips_ready(): void
    {
        $s = $this->scenario();
        $pending = $this->video($s, 'resources/pending.mp4', ['title' => 'بانتظار', 'size_bytes' => 1000]);
        $this->video($s, 'resources/ready.mp4', [
            'title' => 'جاهز',
            'hls_status' => HlsStatus::Ready,
            'hls_path' => 'resources/ready/hls/master.m3u8',
            'size_bytes' => 2000,
        ]);

        $this->artisan('library:transcode-hls', ['--all' => true, '--dry-run' => true])
            ->assertSuccessful()
            ->expectsOutputToContain("would queue #{$pending->id}")
            ->expectsOutputToContain('1 queued')
            ->expectsOutputToContain('expected space');

        Bus::assertNothingDispatched();
        $this->assertSame(HlsStatus::None, $pending->fresh()->hls_status);
    }

    public function test_queues_most_watched_then_newest_and_honours_limit(): void
    {
        $s = $this->scenario();
        $older = $this->video($s, 'resources/older.mp4', ['title' => 'أقدم']);
        $watched = $this->video($s, 'resources/watched.mp4', ['title' => 'مشاهد']);
        $this->video($s, 'resources/newest.mp4', ['title' => 'أحدث']);

        foreach (range(1, 3) as $i) {
            VideoAccessLog::create([
                'subject_resource_id' => $watched->id,
                'student_id' => $s['students']['A']->id,
                'session_token' => 'watch-'.$i,
            ]);
        }

        $this->artisan('library:transcode-hls', ['--all' => true, '--limit' => 1])
            ->assertSuccessful()
            ->expectsOutputToContain("queued #{$watched->id}");

        Bus::assertDispatched(ProcessLessonVideo::class, 1);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $watched->id);
        $this->assertSame(HlsStatus::Queued, $watched->fresh()->hls_status);
        $this->assertSame(HlsStatus::None, $older->fresh()->hls_status);
    }

    public function test_force_requeues_a_ready_video(): void
    {
        $s = $this->scenario();
        $ready = $this->video($s, 'resources/ready.mp4', [
            'hls_status' => HlsStatus::Ready,
            'hls_path' => 'resources/ready/hls/master.m3u8',
        ]);

        $this->artisan('library:transcode-hls', ['--id' => $ready->id])->assertSuccessful();
        Bus::assertNothingDispatched();

        $this->artisan('library:transcode-hls', ['--id' => $ready->id, '--force' => true])
            ->assertSuccessful()
            ->expectsOutputToContain("queued #{$ready->id}");

        $this->assertSame(HlsStatus::Queued, $ready->fresh()->hls_status);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $ready->id);
    }

    public function test_subject_filter_skips_other_subjects_and_external_links(): void
    {
        $s = $this->scenario();
        $mine = $this->video($s, 'resources/mine.mp4', ['title' => 'مادتي']);
        $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => 'https://youtu.be/abc123def45',
            'title' => 'يوتيوب',
        ]);

        Storage::disk('protected_videos')->put('resources/other.mp4', 'bytes');
        $other = SubjectResource::factory()->create([
            'subject_id' => Subject::factory(),
            'type' => 'video',
            'url' => 'resources/other.mp4',
            'hls_status' => HlsStatus::None,
            'size_bytes' => 5,
        ]);

        $this->artisan('library:transcode-hls', ['--subject' => $s['subject']->id])
            ->assertSuccessful()
            ->expectsOutputToContain("queued #{$mine->id}");

        Bus::assertDispatched(ProcessLessonVideo::class, 1);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $mine->id);
        $this->assertSame(HlsStatus::None, $other->fresh()->hls_status);
    }

    public function test_missing_files_are_skipped(): void
    {
        $s = $this->scenario();
        $missing = $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => 'resources/gone.mp4',
            'title' => 'مفقود',
            'hls_status' => HlsStatus::None,
        ]);

        $this->artisan('library:transcode-hls', ['--id' => $missing->id])
            ->assertSuccessful()
            ->expectsOutputToContain('file missing');

        Bus::assertNothingDispatched();
    }

    public function test_dispatcher_ignores_withcount_alias_when_marking_queued(): void
    {
        $s = $this->scenario();
        $resource = $this->video($s, 'resources/alias.mp4', ['title' => 'عداد']);

        $hydrated = SubjectResource::query()
            ->whereKey($resource->id)
            ->withCount(['accessLogs as views_count'])
            ->first();
        $hydrated->setAttribute('views_count', 99);

        $this->assertTrue(app(HlsTranscodeDispatcher::class)->queue($hydrated));
        $this->assertSame(HlsStatus::Queued, $resource->fresh()->hls_status);
        $this->assertSame(0, $resource->fresh()->hls_progress);
        $this->assertNull($resource->fresh()->hls_error);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $resource->id);
    }

    public function test_command_continues_when_one_resource_fails_to_queue(): void
    {
        $s = $this->scenario();
        $first = $this->video($s, 'resources/first.mp4', ['title' => 'أول']);
        $second = $this->video($s, 'resources/second.mp4', ['title' => 'ثان']);

        $real = app(HlsTranscodeDispatcher::class);
        $this->mock(HlsTranscodeDispatcher::class, function ($mock) use ($real, $first) {
            $mock->shouldReceive('enabled')->andReturn(true);
            $mock->shouldReceive('queue')->andReturnUsing(function ($resource, $force = false) use ($real, $first) {
                if ($resource->id === $first->id) {
                    return false;
                }

                return $real->queue($resource, $force);
            });
        });

        $this->artisan('library:transcode-hls', ['--all' => true])
            ->assertFailed()
            ->expectsOutputToContain("fail #{$first->id}")
            ->expectsOutputToContain("queued #{$second->id}");

        $this->assertSame(HlsStatus::None, $first->fresh()->hls_status);
        $this->assertSame(HlsStatus::Queued, $second->fresh()->hls_status);
        Bus::assertDispatched(ProcessLessonVideo::class, 1);
        Bus::assertDispatched(ProcessLessonVideo::class, fn (ProcessLessonVideo $job) => $job->resourceId === $second->id);
    }

    private function video(array $s, string $path, array $attributes = []): SubjectResource
    {
        Storage::disk('protected_videos')->put($path, str_repeat('v', 32));

        return $this->makeResource($s, $s['lesson1'], [], array_merge([
            'type' => 'video',
            'url' => $path,
            'hls_status' => HlsStatus::None,
            'size_bytes' => 32,
        ], $attributes));
    }
}
