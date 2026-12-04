<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\TelegramAccount;
use App\Models\TelegramSessionLog;
use App\Services\Telegram\TelegramClientClassifier;
use App\Services\Telegram\TelegramInitData;
use App\Services\Telegram\TelegramKeyboard;
use App\Services\Telegram\TelegramSessionMonitor;
use App\Services\Telegram\TelegramSessionRiskService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class TelegramSessionRiskTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.bot_token' => '123:test-token',
            'telegram.webhook_secret' => 'hook-secret',
            'telegram.admin_chat_id' => 999001,
            'telegram.risk_window_minutes' => 20,
            'telegram.risk_medium' => 30,
            'telegram.risk_high' => 60,
        ]);
        Cache::flush();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200)]);
        Storage::fake('protected_videos');
    }

    public function test_multiple_ips_and_client_switch_in_a_short_window_raise_high_risk(): void
    {
        $account = $this->linkedAccount();
        $this->logMini($account, '1.1.1.1', TelegramClientClassifier::MOBILE);
        $this->logMini($account, '2.2.2.2', TelegramClientClassifier::DESKTOP);
        $this->logMini($account, '3.3.3.3', TelegramClientClassifier::WEB);

        $result = app(TelegramSessionRiskService::class)->evaluate($account->fresh());

        $this->assertSame(TelegramSessionRiskService::LEVEL_HIGH, $result['level']);
        $this->assertGreaterThanOrEqual(60, $result['score']);
        $this->assertSame('high', $account->fresh()->security_level);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains((string) $request['text'], 'يحتاج مراجعة'));
    }

    public function test_phone_and_desktop_on_the_same_ip_stay_low(): void
    {
        $account = $this->linkedAccount();
        $this->logMini($account, '10.0.0.8', TelegramClientClassifier::MOBILE);
        $this->logMini($account, '10.0.0.8', TelegramClientClassifier::DESKTOP);

        $result = app(TelegramSessionRiskService::class)->evaluate($account->fresh());

        $this->assertSame(TelegramSessionRiskService::LEVEL_LOW, $result['level']);
        $this->assertLessThan(30, $result['score']);
    }

    public function test_spaced_ips_outside_the_window_do_not_raise_risk(): void
    {
        $account = $this->linkedAccount();
        $this->logMini($account, '1.1.1.1', TelegramClientClassifier::MOBILE, now()->subHours(3));
        $this->logMini($account, '8.8.8.8', TelegramClientClassifier::MOBILE, now());

        $result = app(TelegramSessionRiskService::class)->evaluate($account->fresh());

        $this->assertSame(TelegramSessionRiskService::LEVEL_LOW, $result['level']);
    }

    public function test_score_survives_cache_flush_because_identity_is_telegram_user_id(): void
    {
        $account = $this->linkedAccount();
        $this->logMini($account, '1.1.1.1', TelegramClientClassifier::MOBILE);
        $this->logMini($account, '2.2.2.2', TelegramClientClassifier::DESKTOP);
        $this->logMini($account, '3.3.3.3', TelegramClientClassifier::WEB);
        app(TelegramSessionRiskService::class)->evaluate($account->fresh());

        Cache::flush();
        $this->assertSame('high', $account->fresh()->security_level);
        $this->assertGreaterThanOrEqual(60, (int) $account->fresh()->security_score);
    }

    public function test_profile_change_is_logged_as_a_signal_not_a_ban(): void
    {
        $account = $this->linkedAccount();
        $account->forceFill(['tg_username' => 'oldname', 'tg_first_name' => 'Old'])->save();

        $request = Request::create('/', 'POST', [], [], [], ['REMOTE_ADDR' => '10.0.0.1']);
        app(TelegramSessionMonitor::class)->syncProfile($account, [
            'id' => 77,
            'username' => 'newname',
            'first_name' => 'New',
            'last_name' => null,
            'language_code' => 'ar',
        ], $request, TelegramSessionLog::SOURCE_WEBHOOK);

        $this->assertDatabaseHas('telegram_session_logs', [
            'telegram_user_id' => 77,
            'event_type' => TelegramSessionLog::EVENT_PROFILE,
        ]);
        $this->assertSame('newname', $account->fresh()->tg_username);
        $this->assertNotFalse((bool) $account->student->fresh()->status);
    }

    public function test_mini_app_ping_records_a_session_from_init_data(): void
    {
        $s = $this->scenario();
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1, 'telegram_user_id' => 77])->save();
        $resource = $this->makeResource($s, $s['lesson1'], [$s['groupA']], [
            'type' => 'video',
            'url' => 'resources/lesson.mp4',
            'processing_status' => 'ready',
        ]);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');
        TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);

        $url = app(TelegramKeyboard::class)->signedUrl($student, 1001, $resource, true);
        $code = basename(parse_url($url, PHP_URL_PATH) ?: '');
        $this->get(($parts = parse_url($url)) ? (($parts['path'] ?? '/').(empty($parts['query']) ? '' : '?'.$parts['query'])) : '/')
            ->assertOk();

        $init = app(TelegramInitData::class)->mintForTests([
            'id' => 77,
            'first_name' => 'Ali',
            'username' => 'ali',
            'language_code' => 'ar',
        ]);

        $this->postJson(route('telegram.session.ping').'?t='.$code, [
            'init_data' => $init,
            'platform' => 'android',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('telegram_session_logs', [
            'telegram_user_id' => 77,
            'event_type' => TelegramSessionLog::EVENT_MINI_APP,
            'client_type' => TelegramClientClassifier::MOBILE,
            'source' => TelegramSessionLog::SOURCE_MINI_APP,
        ]);
    }

    public function test_admin_can_reset_risk(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students_telegram_security.edit',
            'guard_name' => 'admin',
        ]));
        $student = $s['students']['A'];
        $student->forceFill(['email_verified_at' => now(), 'status' => 1, 'telegram_user_id' => 77])->save();
        $account = TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
            'security_score' => 80,
            'security_level' => 'high',
            'security_flagged_at' => now(),
        ]);

        $this->actingAs($s['admin'], 'admin')
            ->postJson(route('students.telegram-security.reset-risk'), ['id' => $student->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('low', $account->fresh()->security_level);
        $this->assertSame(0, (int) $account->fresh()->security_score);
    }

    private function linkedAccount(): TelegramAccount
    {
        $student = Student::factory()->create([
            'email_verified_at' => now(),
            'status' => 1,
            'telegram_user_id' => 77,
        ]);

        return TelegramAccount::query()->create([
            'telegram_chat_id' => 1001,
            'telegram_user_id' => 77,
            'student_id' => $student->id,
            'state' => TelegramAccount::STATE_IDLE,
            'linked_at' => now(),
        ]);
    }

    private function logMini(TelegramAccount $account, string $ip, string $client, $at = null): void
    {
        TelegramSessionLog::query()->create([
            'student_id' => $account->student_id,
            'telegram_user_id' => $account->telegram_user_id,
            'event_type' => TelegramSessionLog::EVENT_MINI_APP,
            'client_type' => $client,
            'source' => TelegramSessionLog::SOURCE_MINI_APP,
            'ip_address' => $ip,
            'created_at' => $at ?? now(),
        ]);
        app(TelegramSessionRiskService::class)->forgetWindow((int) $account->telegram_user_id);
    }
}
