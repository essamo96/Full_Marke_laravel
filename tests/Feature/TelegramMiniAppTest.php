<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentDeviceEvent;
use App\Models\TelegramAccount;
use App\Services\Telegram\TelegramAccess;
use App\Services\Telegram\TelegramKeyboard;
use App\Services\Telegram\TelegramSignedToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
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
        $this->assertStringContainsString('telegram/videos/', $this->unescaped($html));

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
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_homework_pdf_opens_in_the_external_browser_after_login(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $student->forceFill(['device_lock' => false])->save();
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'document',
            'url' => 'resources/hw.pdf',
            'original_filename' => 'واجب.pdf',
            'processing_status' => 'ready',
        ]);
        Storage::disk('protected_videos')->put($resource->url, '%PDF-1.4 homework');

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->browserUrl($student, 1001, $resource);
        $html = $this->actingAs($student, 'student')
            ->get($this->relativeUrl($url))
            ->assertOk()
            ->assertSee($resource->title, false)
            ->assertDontSee('resources/hw.pdf', false)
            ->getContent();

        $this->assertStringContainsString('telegram/web-file/', $this->unescaped($html));
        $this->assertStringContainsString('bindTelegramDevice', $html);

        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->get(route('telegram.web-file', $resource).'?t='.$code)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_external_link_opens_in_the_private_browser_player(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $student->forceFill(['device_lock' => false])->save();
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'link',
            'url' => 'https://zoom.us/j/123456789',
            'processing_status' => 'ready',
        ]);

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->browserUrl($student, 1001, $resource);
        $this->actingAs($student, 'student')
            ->get($this->relativeUrl($url))
            ->assertOk()
            ->assertSee('mountSecureMediaPlayer', false)
            ->assertSee('zoom.us', false)
            ->assertSee('123456789', false)
            ->assertSee('browser', false)
            ->assertDontSee('telegram/web-file/', false);
    }

    public function test_external_homework_link_opens_in_the_mini_app_player(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'link',
            'url' => 'https://docs.google.com/document/d/abc123xyz/edit',
            'processing_status' => 'ready',
        ]);

        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->signedUrl($student, 1001, $resource, true);
        $this->assertStringContainsString('/telegram/watch/', $url);

        $this->get($this->relativeUrl($url))
            ->assertOk()
            ->assertSee('mountSecureMediaPlayer', false)
            ->assertSee('docs.google.com', false);
    }

    public function test_second_device_fingerprint_is_rejected_with_device_mismatch(): void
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
        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->get($this->relativeUrl($url))->assertOk();

        $first = str_repeat('a', 32);
        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $first], [
            'X-Device-ID' => $first,
        ])->assertOk()->assertJsonPath('success', true);

        $second = str_repeat('b', 32);
        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $second], [
            'X-Device-ID' => $second,
        ])->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'DEVICE_MISMATCH')
            ->assertJsonPath('message', 'هذا الحساب مرتبط بجهاز آخر.');

        $this->assertDatabaseHas('device_login_attempts', [
            'student_id' => $student->id,
            'reason' => 'DEVICE_MISMATCH',
        ]);
    }

    public function test_three_distinct_mismatch_devices_in_a_day_block_the_account(): void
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
        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->get($this->relativeUrl($url))->assertOk();

        $first = str_repeat('a', 32);
        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $first], [
            'X-Device-ID' => $first,
        ])->assertOk();

        foreach (['b', 'c', 'd'] as $ch) {
            $id = str_repeat($ch, 32);
            $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $id], [
                'X-Device-ID' => $id,
            ])->assertForbidden()->assertJsonPath('error_code', 'DEVICE_MISMATCH');
        }

        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $first], [
            'X-Device-ID' => $first,
        ])->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_BLOCKED');

        $this->assertNotNull($student->fresh()->device_blocked_at);
        $this->assertFalse((bool) $student->fresh()->status);
    }

    public function test_admin_reset_device_allows_a_new_fingerprint(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students.edit',
            'guard_name' => 'admin',
        ]));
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
        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->get($this->relativeUrl($url))->assertOk();

        $first = str_repeat('a', 32);
        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $first], [
            'X-Device-ID' => $first,
        ])->assertOk();

        $this->actingAs($s['admin'], 'admin')
            ->postJson(route('api.admin.users.reset-device', ['id' => $student->id]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACEMENT_RESET,
        ]);

        $second = str_repeat('b', 32);
        $this->postJson(route('telegram.device.bind').'?t='.$code, ['device_id' => $second], [
            'X-Device-ID' => $second,
        ])->assertOk()->assertJsonPath('success', true);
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

    private function unescaped(string $html): string
    {
        return str_replace('\\/', '/', $html);
    }
}
