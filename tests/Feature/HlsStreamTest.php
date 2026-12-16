<?php

namespace Tests\Feature;

use App\Enums\HlsStatus;
use App\Http\Middleware\EnforceStudentDeviceLock;
use App\Session\ReadOnlySessionHandler;
use App\Models\Registration;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Models\VideoAccessLog;
use App\Support\StudentAccessError;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class HlsStreamTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('protected_videos');
        $this->withCredentials();
    }

    public function test_start_returns_hls_when_package_is_ready_otherwise_mp4(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();

        $mp4 = $this->placedVideo($s);
        $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $mp4))
            ->assertOk()
            ->assertJsonPath('kind', 'mp4')
            ->assertJsonPath('can_save', false)
            ->assertJsonPath('stream_url', fn ($url) => str_contains($url, '/stream?st='));

        $hls = $this->placedHlsVideo($s);
        $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $hls))
            ->assertOk()
            ->assertJsonPath('kind', 'hls')
            ->assertJsonPath('can_save', true)
            ->assertJsonPath('master_url', fn ($url) => str_contains($url, '/hls/master.m3u8?st='))
            ->assertJsonPath('variant_urls.low', fn ($url) => str_contains($url, '/hls/low/index.m3u8?st='))
            ->assertJsonPath('variant_urls.high', fn ($url) => str_contains($url, '/hls/high/index.m3u8?st='))
            ->assertJsonPath('stream_url', fn ($url) => str_contains($url, '/stream?st='));
    }

    public function test_a_pending_student_cannot_save_lectures_on_their_account(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        Registration::where('student_id', $student->id)->update(['status' => 'pending']);
        $hls = $this->placedHlsVideo($s);

        $this->asStudent($student, (string) Str::uuid())
            ->postJson(route('student.video.start', $hls))
            ->assertOk()
            ->assertJsonPath('kind', 'hls')
            ->assertJsonPath('can_save', false);
    }

    public function test_hls_segment_and_key_require_a_live_session(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', ['resource' => $resource, 'rendition' => 'low', 'segment' => 'seg_0000.ts']))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_CLOSED);

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.key', $resource).'?st=missing')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_CLOSED);
    }

    public function test_hls_rejects_expired_session_other_device_and_excluded_student(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();

        VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => 'expired-hls',
            'device_id' => $device,
            'expires_at' => now()->subMinute(),
        ]);

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.master', $resource).'?st=expired-hls')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_EXPIRED);

        VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => 'other-dev',
            'device_id' => 'device-a',
            'expires_at' => now()->addHour(),
        ]);

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.variant', ['resource' => $resource, 'rendition' => 'low']).'?st=other-dev')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::DEV_SESSION_MISMATCH);

        $this->exclude($resource, $s['subject']->id, [$student->id]);
        $this->asStudent($student, $device)
            ->get(route('student.video.hls.master', $resource).'?st=x')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_EXCLUDED);
    }

    public function test_invalid_rendition_or_segment_is_not_found(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        $this->asStudent($student, $device)
            ->get('/student/videos/'.$resource->getRouteKey().'/hls/ultra/index.m3u8?st='.$token)
            ->assertNotFound();

        $this->asStudent($student, $device)
            ->get('/student/videos/'.$resource->getRouteKey().'/hls/low/seg_abcd.ts?st='.$token)
            ->assertNotFound();

        $this->asStudent($student, $device)
            ->get('/student/videos/'.$resource->getRouteKey().'/hls/low/../keys/x.ts?st='.$token)
            ->assertNotFound();
    }

    public function test_playlists_are_rewritten_to_protected_urls_and_segments_are_served(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        $master = $this->asStudent($student, $device)
            ->get(route('student.video.hls.master', $resource).'?st='.$token)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->getContent();

        $this->assertStringContainsString('/hls/low/index.m3u8?st='.$token, $master);
        $this->assertStringContainsString('/hls/high/index.m3u8?st='.$token, $master);
        $this->assertStringStartsWith('http', explode("\n", $master)[2] ?? '');

        $variant = $this->asStudent($student, $device)
            ->get(route('student.video.hls.variant', ['resource' => $resource, 'rendition' => 'low']).'?st='.$token)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('/hls/key?st='.$token, $variant);
        $this->assertStringContainsString('/hls/low/seg_0000.ts?st='.$token, $variant);
        $this->assertStringNotContainsString('URI="key"', $variant);

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', [
                'resource' => $resource,
                'rendition' => 'low',
                'segment' => 'seg_0000.ts',
            ]).'?st='.$token)
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp2t');

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.key', $resource).'?st='.$token)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_heartbeat_is_tiny_and_extends_expiry_within_the_absolute_cap(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        $log = VideoAccessLog::where('session_token', $token)->first();
        $log->update(['expires_at' => now()->addMinutes(5)]);

        $this->asStudent($student, $device)
            ->postJson(route('student.video.heartbeat', $resource).'?st='.$token)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('hls_renditions', [])
            ->assertJsonMissingPath('session_token');

        $this->assertTrue($log->fresh()->expires_at->greaterThan(now()->addMinutes(10)));
    }

    public function test_start_uses_stored_duration_and_never_requires_a_probe(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $mp4 = $this->placedVideo($s);
        $mp4->forceFill([
            'duration_seconds' => null,
            'hls_status' => HlsStatus::Queued,
        ])->save();

        $expiresIn = (int) $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $mp4))
            ->assertOk()
            ->assertJsonPath('kind', 'mp4')
            ->assertJsonPath('adaptive_preparing', true)
            ->assertJsonMissingPath('master_url')
            ->json('expires_in');

        $this->assertGreaterThanOrEqual((4 * 60 * 60) - 5, $expiresIn);
        $this->assertLessThanOrEqual(4 * 60 * 60, $expiresIn);
    }

    public function test_start_exposes_only_live_renditions_when_480p_is_published(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $resource = $this->placedPartialHlsVideo($s);

        $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $resource))
            ->assertOk()
            ->assertJsonPath('kind', 'hls')
            ->assertJsonPath('hls_status', 'ready')
            ->assertJsonPath('adaptive_preparing', false)
            ->assertJsonPath('hls_renditions.0', 'low')
            ->assertJsonPath('variant_urls.low', fn ($url) => str_contains($url, '/hls/low/index.m3u8?st='))
            ->assertJsonMissingPath('variant_urls.high');

        $this->asStudent($student, $device)
            ->getJson(route('student.resources.resolve', $resource))
            ->assertOk()
            ->assertJsonPath('kind', 'hls')
            ->assertJsonPath('adaptive_preparing', false);
    }

    public function test_segments_use_accel_headers_but_aes_keys_stay_in_laravel(): void
    {
        config([
            'resource_library.video.accel' => 'nginx',
            'resource_library.video.accel_uri_prefix' => '/internal-protected-videos',
        ]);

        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        $segment = $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', [
                'resource' => $resource,
                'rendition' => 'low',
                'segment' => 'seg_0000.ts',
            ]).'?st='.$token)
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp2t');

        $accel = (string) $segment->headers->get('X-Accel-Redirect');
        $this->assertStringStartsWith('/internal-protected-videos/', $accel);
        $this->assertStringEndsWith('/low/seg_0000.ts', $accel);
        $this->assertNull($segment->headers->get('X-Sendfile'));

        $key = $this->asStudent($student, $device)
            ->get(route('student.video.hls.key', $resource).'?st='.$token)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame('sixteen-byte-key', $key->getContent());
        $this->assertNull($key->headers->get('X-Accel-Redirect'));
        $this->assertNull($key->headers->get('X-Sendfile'));

        config(['resource_library.video.accel' => 'apache']);

        $sendfile = $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', [
                'resource' => $resource,
                'rendition' => 'low',
                'segment' => 'seg_0000.ts',
            ]).'?st='.$token)
            ->assertOk();

        $this->assertNotEmpty($sendfile->headers->get('X-Sendfile'));
        $this->assertNull($sendfile->headers->get('X-Accel-Redirect'));

        $keyAgain = $this->asStudent($student, $device)
            ->get(route('student.video.hls.key', $resource).'?st='.$token)
            ->assertOk();
        $this->assertNull($keyAgain->headers->get('X-Sendfile'));
    }

    private function placedVideo(array $s): SubjectResource
    {
        $resource = $this->makeResource($s, $s['lesson1'], [], [
            'type' => 'video',
            'url' => 'resources/'.Str::uuid().'.mp4',
            'processing_status' => 'ready',
            'is_shared' => true,
        ]);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');

        return $resource;
    }

    public function test_repeated_segment_hits_reuse_short_lived_play_session_cache(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        $url = route('student.video.hls.segment', [
            'resource' => $resource,
            'rendition' => 'low',
            'segment' => 'seg_0000.ts',
        ]).'?st='.$token;

        $this->asStudent($student, $device)->get($url)->assertOk();
        // Second hit must still succeed via the 45s file-cache short-circuit
        // (no re-query of enrollment / session) so weak links are not PHP-bound.
        $this->asStudent($student, $device)->get($url)->assertOk();
    }

    public function test_saver_rendition_and_immutable_segment_cache_work_alongside_legacy_two_rendition_videos(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $resource = $this->placedHlsVideo($s);
        $uuid = pathinfo($resource->url, PATHINFO_FILENAME);
        $disk = Storage::disk('protected_videos');

        // Legacy 2-rendition video with pruned MP4 must still start cleanly (no false 410).
        $disk->delete($resource->url);
        $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $resource))
            ->assertOk()
            ->assertJsonPath('kind', 'hls')
            ->assertJsonPath('hls_renditions', ['low', 'high']);

        // Adding the weak-internet 360p saver rendition exposes and serves it with immutable cache.
        $disk->put("resources/{$uuid}/hls/saver/index.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-KEY:METHOD=AES-128,URI="key"',
            '#EXTINF:4.0,',
            'seg_0000.ts',
            '#EXT-X-ENDLIST',
        ]));
        $disk->put("resources/{$uuid}/hls/saver/seg_0000.ts", 'saver-ts-bytes');

        $token = $this->asStudent($student, $device)
            ->postJson(route('student.video.start', $resource))
            ->assertOk()
            ->assertJsonPath('hls_renditions', ['saver', 'low', 'high'])
            ->assertJsonPath('variant_urls.saver', fn ($url) => str_contains($url, '/hls/saver/index.m3u8?st='))
            ->json('session_token');

        $variant = $this->asStudent($student, $device)
            ->get(route('student.video.hls.variant', ['resource' => $resource, 'rendition' => 'saver']).'?st='.$token)
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('/hls/saver/seg_0000.ts?st='.$token, $variant);

        $res = $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', [
                'resource' => $resource,
                'rendition' => 'saver',
                'segment' => 'seg_0000.ts',
            ]).'?st='.$token)
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp2t');

        $this->assertStringContainsString('immutable', (string) $res->headers->get('Cache-Control'));
    }

    private function placedHlsVideo(array $s): SubjectResource
    {
        $resource = $this->placedVideo($s);
        $uuid = pathinfo($resource->url, PATHINFO_FILENAME);
        $disk = Storage::disk('protected_videos');
        $disk->put("resources/{$uuid}/hls/master.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-STREAM-INF:BANDWIDTH=600000',
            'low/index.m3u8',
            '#EXT-X-STREAM-INF:BANDWIDTH=3500000',
            'high/index.m3u8',
        ]));
        $disk->put("resources/{$uuid}/hls/low/index.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-KEY:METHOD=AES-128,URI="key"',
            '#EXTINF:4.0,',
            'seg_0000.ts',
            '#EXT-X-ENDLIST',
        ]));
        $disk->put("resources/{$uuid}/hls/high/index.m3u8", "#EXTM3U\n#EXT-X-ENDLIST\n");
        $disk->put("resources/{$uuid}/hls/low/seg_0000.ts", 'ts-bytes');
        $disk->put("keys/{$uuid}.key", 'sixteen-byte-key');

        $resource->forceFill([
            'hls_status' => HlsStatus::Ready,
            'hls_path' => "resources/{$uuid}/hls/master.m3u8",
            'encryption_key_path' => "keys/{$uuid}.key",
            'hls_ready_at' => now(),
        ])->save();

        return $resource->fresh();
    }

    private function placedPartialHlsVideo(array $s): SubjectResource
    {
        $resource = $this->placedHlsVideo($s);
        $uuid = pathinfo($resource->url, PATHINFO_FILENAME);
        $disk = Storage::disk('protected_videos');
        $disk->put("resources/{$uuid}/hls/master.m3u8", implode("\n", [
            '#EXTM3U',
            '#EXT-X-STREAM-INF:BANDWIDTH=600000',
            'low/index.m3u8',
        ]));
        $disk->delete("resources/{$uuid}/hls/high/index.m3u8");
        $resource->forceFill(['hls_progress' => 55])->save();

        return $resource->fresh();
    }

    public function test_segment_requests_do_not_rewrite_the_login_session(): void
    {
        $s = $this->scenario();
        $resource = $this->placedHlsVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();
        $token = $this->openSession($resource, $student, $device);

        ReadOnlySessionHandler::$skippedWrites = 0;

        $this->asStudent($student, $device)
            ->get(route('student.video.hls.segment', [
                'resource' => $resource,
                'rendition' => 'low',
                'segment' => 'seg_0000.ts',
            ]).'?st='.$token)
            ->assertOk();

        $this->assertGreaterThan(0, ReadOnlySessionHandler::$skippedWrites);

        ReadOnlySessionHandler::$skippedWrites = 0;

        $this->asStudent($student, $device)
            ->postJson(route('student.video.heartbeat', $resource).'?st='.$token)
            ->assertOk();

        $this->assertSame(0, ReadOnlySessionHandler::$skippedWrites);
    }

    private function verified(Student $student): Student
    {
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        return $student->fresh();
    }

    private function asStudent(Student $student, string $device)
    {
        return $this->withoutMiddleware(EnforceStudentDeviceLock::class)
            ->actingAs($student, 'student')
            ->withUnencryptedCookie(StudentDeviceLock::COOKIE, $device);
    }

    private function openSession(SubjectResource $resource, Student $student, string $device): string
    {
        $token = Str::random(48);
        VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => $token,
            'device_id' => $device,
            'expires_at' => now()->addHour(),
        ]);

        return $token;
    }
}
