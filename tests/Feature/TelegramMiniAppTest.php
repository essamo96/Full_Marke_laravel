<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\TelegramAccount;
use App\Services\Telegram\TelegramAccess;
use App\Services\Telegram\TelegramKeyboard;
use App\Services\Telegram\TelegramSignedToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class TelegramMiniAppTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.bot_token' => '123:test-token',
            'telegram.webhook_secret' => 'hook-secret',
        ]);
        Storage::fake('protected_videos');
    }

    public function test_unsigned_player_url_is_rejected(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);

        $this->get(route('telegram.player', [
            'resource' => $resource,
            't' => 'invalid-token',
        ]))->assertForbidden();

        $this->get(route('telegram.watch', ['code' => str_repeat('ab', 16)]))->assertForbidden();
    }

    public function test_signed_player_url_requires_a_linked_paid_student(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $resource = $this->placedVideo($s);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->signedUrl($student, 1001, $resource, true);

        $html = $this->get($this->relativeUrl($url))
            ->assertOk()
            ->assertSee($resource->title, false)
            ->assertSee('mountSecureMediaPlayer', false)
            ->assertDontSee((string) $resource->url, false)
            ->getContent();

        $this->assertStringContainsString('/telegram/watch/', $url);
        $this->assertStringContainsString('t=', $html);
        $this->assertStringContainsString('telegram/videos/', $html);

        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->postJson(route('telegram.video.start', ['resource' => $resource, 't' => $code]))
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_signed_url_for_another_student_is_rejected(): void
    {
        $s = $this->scenario();
        $owner = $this->verified($s['students']['A']);
        $other = $this->verified($s['students']['B']);
        $resource = $this->placedVideo($s);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $owner->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->signedUrl($other, 1001, $resource, true);

        $this->get($this->relativeUrl($url))->assertForbidden();
    }

    public function test_protected_attachment_is_served_without_exposing_storage_path(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'document',
            'url' => 'resources/notes-secret.pdf',
            'original_filename' => 'notes.pdf',
            'processing_status' => 'ready',
        ]);
        Storage::disk('protected_videos')->put($resource->url, '%PDF-1.4 test');

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $page = app(TelegramKeyboard::class)->signedUrl($student, 1001, $resource, false);
        $this->get($this->relativeUrl($page))
            ->assertOk()
            ->assertDontSee('resources/notes-secret.pdf', false);

        $this->get(route('telegram.file', $resource))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('%PDF-1.4 test', false);
    }

    public function test_bandwidth_probe_requires_mini_app_session(): void
    {
        $this->get(route('telegram.probe'))->assertForbidden();
    }

    public function test_external_browser_url_requires_student_login_and_rejects_other_students(): void
    {
        $s = $this->scenario();
        $owner = $this->verified($s['students']['A']);
        $other = $this->verified($s['students']['B']);
        $resource = $this->placedVideo($s);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');
        $owner->forceFill(['device_lock' => false])->save();
        $other->forceFill(['device_lock' => false])->save();

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $owner->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->browserUrl($owner, 1001, $resource);

        $this->get($this->relativeUrl($url))
            ->assertRedirect(route('student.login'));

        $this->actingAs($other, 'student')->get($this->relativeUrl($url))->assertForbidden();

        $this->actingAs($owner, 'student')
            ->get($this->relativeUrl($url))
            ->assertOk()
            ->assertSee($resource->title, false)
            ->assertSee('mountSecureMediaPlayer', false)
            ->assertDontSee((string) $resource->url, false);
    }

    public function test_mini_app_token_cannot_open_the_browser_route(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $resource = $this->placedVideo($s);
        $student->forceFill(['device_lock' => false])->save();

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $miniToken = app(TelegramSignedToken::class)->mint((int) $student->id, 1001, $resource, 'player');

        $this->actingAs($student, 'student')
            ->get(route('telegram.browser', ['resource' => $resource, 't' => $miniToken]))
            ->assertForbidden();
    }

    public function test_paid_access_helper_rejects_pending_fees(): void
    {
        $student = Student::factory()->create(['status' => 1, 'email_verified_at' => now()]);
        \App\Models\Registration::factory()->create([
            'student_id' => $student->id,
            'status' => 'pending',
        ]);

        $this->assertFalse(app(TelegramAccess::class)->hasPaidAccess($student));
    }

    private function placedVideo(array $s): \App\Models\SubjectResource
    {
        return $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/lesson.mp4',
            'processing_status' => 'ready',
            'is_shared' => false,
        ]);
    }

    private function verified(Student $student): Student
    {
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        return $student->fresh();
    }

    private function relativeUrl(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['path'] ?? '/').(empty($parts['query']) ? '' : '?'.$parts['query']);
    }
}
