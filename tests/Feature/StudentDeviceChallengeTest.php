<?php

namespace Tests\Feature;

use App\Http\Responses\StudentPasskeyLoginResponse;
use App\Mail\StudentNewDeviceMail;
use App\Mail\StudentVerificationMail;
use App\Models\EmailVerificationCode;
use App\Models\Student;
use App\Models\StudentDeviceEvent;
use App\Models\SubjectResource;
use App\Models\VideoAccessLog;
use App\Services\StudentDeviceGuard;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkey;
use Tests\TestCase;

class StudentDeviceChallengeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        RateLimiter::clear('student.device-otp.ip:127.0.0.1');
        config([
            'student_devices.replacements_per_window' => 1,
            'student_devices.replacement_window_days' => 30,
            'student_devices.otp_minutes' => 10,
            'student_devices.otp_max_attempts' => 5,
            'student_devices.otp_lock_minutes' => 15,
            'student_devices.otp_send_per_account' => 3,
            'student_devices.otp_send_per_ip' => 10,
        ]);
    }

    public function test_otp_is_stored_hashed_for_ten_minutes_and_invalidates_the_previous_code(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);

        $this->startChallenge($student);
        $first = $this->lastOtpCode();
        $row = EmailVerificationCode::query()->where('student_id', $student->id)->first();
        $this->assertNotNull($row);
        $this->assertNotSame($first, $row->code);
        $this->assertTrue(Hash::check($first, $row->code));
        $this->assertTrue($row->expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));

        $this->post(route('student.device-otp.resend'))->assertSessionHasNoErrors();
        $second = $this->lastOtpCode();
        $this->assertNotSame($first, $second);
        $this->assertSame(1, EmailVerificationCode::query()->where('student_id', $student->id)->count());
        $this->assertFalse(Hash::check($first, EmailVerificationCode::query()->where('student_id', $student->id)->value('code')));

        $this->post(route('student.device-otp.submit'), ['code' => $first])->assertSessionHasErrors('code');
        $this->assertGuest('student');

        $this->post(route('student.device-otp.submit'), ['code' => $second])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertSame(0, EmailVerificationCode::query()->where('student_id', $student->id)->count());
    }

    public function test_five_wrong_attempts_lock_the_code_for_fifteen_minutes(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);
        $this->startChallenge($student);
        $code = $this->lastOtpCode();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('student.device-otp.submit'), ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->assertGuest('student');
        $this->post(route('student.device-otp.submit'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest('student');

        $this->post(route('student.device-otp.resend'))->assertSessionHasErrors('code');
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::OTP_FAILED,
        ]);
    }

    public function test_account_and_ip_send_rate_limits(): void
    {
        Mail::fake();
        $guard = app(StudentDeviceGuard::class);
        $request = $this->guardRequest('10.9.8.7');
        $student = $this->verifiedStudent();

        $this->assertNull($guard->sendOtp($request, $student));
        $this->assertNull($guard->sendOtp($request, $student));
        $this->assertNull($guard->sendOtp($request, $student));
        $blocked = $guard->sendOtp($request, $student);
        $this->assertNotNull($blocked);
        $this->assertStringContainsString('الحساب', $blocked);

        $ipRequest = $this->guardRequest('10.9.8.9');
        for ($i = 0; $i < 10; $i++) {
            $this->assertNull($guard->sendOtp($ipRequest, $this->verifiedStudent()), "ip send {$i}");
        }
        $this->assertNotNull($guard->sendOtp($ipRequest, $this->verifiedStudent()));
    }

    public function test_device_otp_accepts_arabic_digits_and_extra_pasted_text(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);
        $this->startChallenge($student);
        $code = $this->lastOtpCode();
        $eastern = strtr($code, [
            '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
            '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩',
        ]);

        $this->post(route('student.device-otp.submit'), [
            'code' => "رمز التحقق:\n {$eastern} \n",
        ])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student, 'student');
    }

    public function test_session_is_regenerated_after_device_confirmation(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);
        $this->startChallenge($student);
        $this->get(route('student.device-otp'))
            ->assertOk()
            ->assertSee('otp-cells', false)
            ->assertSee('class="otp-cell"', false);
        $before = session()->getId();
        $this->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'));
        $this->assertNotSame($before, session()->getId());
        $this->assertFalse(session()->has(StudentDeviceLock::CHALLENGE_KEY));
    }

    public function test_adding_a_free_slot_does_not_consume_the_replacement_quota(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent([
            'max_devices' => 2,
            'locked_device_id' => json_encode(['dev-1']),
        ]);
        $this->startChallenge($student);
        $this->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'));

        $this->assertCount(2, $student->fresh()->locked_device_ids);
        $this->assertSame(0, app(StudentDeviceGuard::class)->replacementsUsed($student->fresh()));
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::ACTIVATED,
        ]);
        $this->assertDatabaseMissing('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACED,
        ]);
    }

    public function test_replacement_quota_denies_then_admin_reset_allows_again(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent([
            'max_devices' => 1,
            'locked_device_id' => json_encode(['old-device']),
        ]);

        $this->startChallenge($student);
        $this->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'));
        $this->assertSame(1, app(StudentDeviceGuard::class)->replacementsUsed($student->fresh()));
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACED,
        ]);

        $this->post(route('student.logout'));
        $this->withUnencryptedCookie(StudentDeviceLock::COOKIE, (string) Str::uuid())
            ->from(route('student.login'))
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.login'))
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('تواصل مع الإدارة', session('errors')->first('email'));
        $this->assertGuest('student');
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACEMENT_DENIED,
        ]);

        $guard = app(StudentDeviceGuard::class);
        $guard->resetReplacements($student->fresh(), $this->guardRequest());
        $this->assertSame(0, $guard->replacementsUsed($student->fresh()));
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACEMENT_RESET,
        ]);

        $this->withUnencryptedCookie(StudentDeviceLock::COOKIE, (string) Str::uuid())
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.device-otp'));
    }

    public function test_replacing_a_device_closes_its_open_video_sessions_and_emails_the_student(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent([
            'max_devices' => 1,
            'locked_device_id' => json_encode(['old-device']),
        ]);
        $resource = SubjectResource::factory()->unplaced()->create();
        $log = VideoAccessLog::query()->create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => Str::random(48),
            'device_id' => 'old-device',
            'ip_address' => '203.0.113.40',
            'last_seen_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0'])
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.device-otp'));

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0'])
            ->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'));

        $log->refresh();
        $this->assertNotNull($log->ended_at);
        $this->assertNotNull($log->closed_at);
        $this->assertFalse($log->isUsable());
        $this->assertNotContains('old-device', $student->fresh()->locked_device_ids);

        Mail::assertSent(StudentNewDeviceMail::class, function (StudentNewDeviceMail $mail) use ($student) {
            return $mail->hasTo($student->email)
                && str_contains($mail->details['browser'], 'Chrome')
                && str_ends_with($mail->details['ip'], '.x');
        });
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::OTP_REQUESTED,
        ]);
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::OTP_ACCEPTED,
        ]);
    }

    public function test_asset_ver_appends_filemtime_and_saved_fab_is_hidden_on_small_and_player_screens(): void
    {
        $url = asset_ver('assets/js/student-saved-drawer.js');
        $this->assertStringContainsString('?v=', $url);
        $mtime = filemtime(public_path('assets/js/student-saved-drawer.js'));
        $this->assertStringContainsString((string) $mtime, $url);

        $css = (string) file_get_contents(public_path('assets/css/student-saved.css'));
        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('.fma-saved-fab { display: none; }', $css);
        $this->assertStringContainsString('body.fma-player-open .fma-saved-fab { display: none; }', $css);

        $player = (string) file_get_contents(public_path('assets/js/student-secure-media-player.js'));
        $this->assertStringContainsString('fma-player-open', $player);
        $this->assertStringContainsString('isMobilePlayer', $player);
        $this->assertStringContainsString('مرّت', $player);
        $this->assertStringContainsString('enableWorker: !mobile', $player);
        $this->assertStringContainsString('smp-ctrl-row', $player);
        $this->assertStringContainsString('flex-direction:column', $player);
        $this->assertStringContainsString('bottom:84px', $player);
        $this->assertStringNotContainsString('flex:1 1 100%;order:8', $player);
        $this->assertStringContainsString('width:44px;height:44px', $player);
        $this->assertStringContainsString('smp-save-short', $player);
        $this->assertStringContainsString('requestMediaPlay', $player);
        $this->assertStringContainsString('playFromUserTap', $player);

        $passkeys = (string) file_get_contents(public_path('assets/js/student-passkeys.js'));
        $this->assertStringContainsString('isSecureContext', $passkeys);
        $this->assertStringContainsString('PublicKeyCredential', $passkeys);
    }

    // ── Cleared cookies / browser data ────────────────────────────────────

    public function test_cleared_cookies_lead_to_the_code_screen_with_a_clear_explanation_not_a_block(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);

        // no device cookie at all = the student wiped their browser data
        $this->from(route('student.login'))
            ->post(route('student.login.submit'), ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('student.device-otp'))
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('الكوكيز', (string) session('status'));
        $this->assertGuest('student');

        $this->get(route('student.device-otp'))
            ->assertOk()
            ->assertSee('لم نتعرّف على هذا المتصفح')
            ->assertSee('بدلاً من جهازك السابق')
            ->assertDontSee('جهاز آخر');

        $this->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'))
            ->assertPlainCookie(StudentDeviceLock::COOKIE);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertSame(1, app(StudentDeviceGuard::class)->replacementsUsed($student->fresh()));
    }

    public function test_passkey_restores_the_cleared_browser_without_spending_a_replacement(): void
    {
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['phone-1'])]);
        $passkey = $this->passkeyFor($student, 'phone-1');
        $resource = SubjectResource::factory()->unplaced()->create();
        $stale = VideoAccessLog::query()->create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => Str::random(48),
            'device_id' => 'phone-1',
            'ip_address' => '203.0.113.41',
            'last_seen_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        // the package has verified the passkey and signed in; the browser has no device cookie
        $response = $this->passkeyLoginResponse($student, $passkey);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('مفتاح المرور', json_decode($response->getContent(), true)['message']);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertSame('phone-1', session(StudentDeviceLock::SESSION_KEY));
        $this->assertSame('phone-1', \Illuminate\Support\Facades\Cookie::queued(StudentDeviceLock::COOKIE)?->getValue());

        $fresh = $student->fresh();
        $this->assertSame(['phone-1'], $fresh->locked_device_ids, 'no slot added or dropped');
        $this->assertNull($fresh->force_logout_after, 'other sessions are not signed out');
        $this->assertSame(0, app(StudentDeviceGuard::class)->replacementsUsed($fresh));
        $this->assertDatabaseHas('student_device_events', [
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::PASSKEY_RESTORED,
            'device_id' => 'phone-1',
        ]);
        $this->assertDatabaseMissing('student_device_events', ['student_id' => $student->id, 'event' => StudentDeviceEvent::REPLACED]);
        $this->assertNotNull($stale->fresh()->closed_at, 'streams still open under the restored id are closed');
    }

    public function test_passkey_restore_works_even_when_the_replacement_quota_is_used_up(): void
    {
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['phone-1'])]);
        $this->spendReplacement($student);

        $response = $this->passkeyLoginResponse($student, $this->passkeyFor($student, 'phone-1'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertSame(['phone-1'], $student->fresh()->locked_device_ids);
    }

    public function test_a_passkey_not_linked_to_an_approved_device_falls_back_to_the_code(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['phone-1'])]);

        foreach ([null, 'removed-device'] as $link) {
            $response = $this->passkeyLoginResponse($student, $this->passkeyFor($student, $link));
            $data = json_decode($response->getContent(), true);

            $this->assertGuest('student');
            if ($link === null) {
                $this->assertSame(route('student.device-otp'), $data['redirect']);
                $this->assertStringContainsString('الكوكيز', $data['message']);
            } else {
                // a code was already sent for this sign-in: don't send another, point at it
                $this->assertSame(422, $response->getStatusCode());
                $this->assertStringContainsString('أدخل الرمز', $data['message']);
            }
        }
        $this->assertSame(['phone-1'], $student->fresh()->locked_device_ids);
        Mail::assertSent(StudentVerificationMail::class, 1);
    }

    public function test_exhausted_quota_without_a_passkey_gets_clear_arabic_support_guidance(): void
    {
        Mail::fake();
        config(['portal.support_whatsapp' => '972592753338']);
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);
        $this->spendReplacement($student);

        $this->from(route('student.login'))
            ->post(route('student.login.submit'), ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('student.login'))
            ->assertSessionHasErrors('email');

        $message = session('errors')->first('email');
        $this->assertStringContainsString('لم نتعرّف على هذا المتصفح', $message);
        $this->assertStringContainsString('تواصل مع الإدارة', $message);
        $this->assertStringContainsString('حاول مجدداً بعد', $message);
        $this->assertStringNotContainsString('مفتاح المرور', $message);
        $this->assertFalse(session('device_recovery')['passkey']);
        $this->assertStringStartsWith('https://wa.me/972592753338?text=', session('device_recovery')['support_url']);
        $this->assertGuest('student');
        Mail::assertNothingSent();

        $this->get(route('student.login'))
            ->assertOk()
            ->assertSee('تواصل مع الدعم الفني لإعادة ضبط أجهزتك');
    }

    public function test_exhausted_quota_with_a_passkey_points_to_the_passkey_first(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['old-device'])]);
        $this->passkeyFor($student, 'old-device');
        $this->spendReplacement($student);

        $this->from(route('student.login'))
            ->post(route('student.login.submit'), ['email' => $student->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('الدخول بمفتاح المرور', session('errors')->first('email'));
        $this->assertTrue(session('device_recovery')['passkey']);
    }

    public function test_a_new_passkey_is_linked_to_the_approved_device_it_was_created_on(): void
    {
        $student = $this->verifiedStudent(['max_devices' => 2, 'locked_device_id' => json_encode(['laptop-1'])]);
        $passkey = $this->passkeyFor($student, null);

        $request = Request::create('/user/passkeys', 'POST', [], [StudentDeviceLock::COOKIE => 'laptop-1']);
        $this->app->instance('request', $request);
        event(new \Laravel\Passkeys\Events\PasskeyRegistered($student, $passkey));
        $this->assertSame('laptop-1', $passkey->fresh()->device_id);

        // an unapproved browser cannot link it, and an existing link is never overwritten
        $other = $this->passkeyFor($student, null);
        $this->app->instance('request', Request::create('/user/passkeys', 'POST', [], [StudentDeviceLock::COOKIE => 'stranger']));
        event(new \Laravel\Passkeys\Events\PasskeyRegistered($student, $other));
        $this->assertNull($other->fresh()->device_id);

        app(StudentDeviceGuard::class)->rememberPasskeyDevice($passkey->fresh(), $student, 'laptop-2');
        $this->assertSame('laptop-1', $passkey->fresh()->device_id);
    }

    public function test_reverifying_a_cleared_browser_frees_its_own_old_slot_not_the_other_device(): void
    {
        Mail::fake();
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36';
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';
        // phone is the OLDER slot: plain oldest-first would have dropped it
        $student = $this->verifiedStudent(['max_devices' => 2, 'locked_device_id' => json_encode(['phone-1', 'laptop-1'])]);
        foreach (['phone-1' => $iphone, 'laptop-1' => $chrome] as $id => $ua) {
            StudentDeviceEvent::query()->create([
                'student_id' => $student->id, 'event' => StudentDeviceEvent::ACTIVATED, 'device_id' => $id, 'user_agent' => $ua, 'ip' => '127.0.0.1',
            ]);
        }

        $this->withHeaders(['User-Agent' => $chrome])
            ->post(route('student.login.submit'), ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('student.device-otp'));
        $this->withHeaders(['User-Agent' => $chrome])
            ->post(route('student.device-otp.submit'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('student.dashboard'));

        $ids = $student->fresh()->locked_device_ids;
        $this->assertContains('phone-1', $ids);
        $this->assertNotContains('laptop-1', $ids);
        $this->assertCount(2, $ids);
    }

    public function test_a_session_that_lost_its_device_id_is_told_to_reverify_not_that_another_device_logged_in(): void
    {
        $student = $this->verifiedStudent(['max_devices' => 1, 'locked_device_id' => json_encode(['phone-1'])]);

        // signed in (e.g. remember-me) but neither the device cookie nor the session knows the device
        $this->actingAs($student, 'student')
            ->withSession([StudentDeviceLock::LOGIN_STAMP => now()->timestamp])
            ->get(route('student.dashboard'))
            ->assertRedirect(route('student.login'));

        $message = session('errors')->first('email');
        $this->assertStringContainsString('لم نتعرّف على هذا المتصفح', $message);
        $this->assertStringNotContainsString('جهاز آخر', $message);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function verifiedStudent(array $attributes = []): Student
    {
        return Student::factory()->create(array_merge([
            'email_verified_at' => now(),
            'status' => 1,
        ], $attributes));
    }

    private function startChallenge(Student $student): void
    {
        $this->from(route('student.login'))
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.device-otp'));
        $this->assertGuest('student');
    }

    private function lastOtpCode(): string
    {
        $code = null;
        Mail::assertSent(StudentVerificationMail::class, function (StudentVerificationMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->assertNotEmpty($code);

        return $code;
    }

    private function passkeyFor(Student $student, ?string $deviceId): Passkey
    {
        $passkey = new Passkey;
        $passkey->forceFill([
            'user_id' => $student->id,
            'name' => 'Test passkey',
            'credential_id' => Str::random(40),
            'credential' => ['publicKey' => 'test'],
            'device_id' => $deviceId,
        ])->save();

        return $passkey;
    }

    /** What laravel/passkeys hands over after a verified passkey sign-in on a browser without a device cookie. */
    private function passkeyLoginResponse(Student $student, Passkey $passkey): \Symfony\Component\HttpFoundation\Response
    {
        $this->actingAs($student, 'student');
        $request = Request::create('/passkeys/login', 'POST');
        $request->headers->set('Accept', 'application/json');
        $request->setLaravelSession($this->app['session.store']);
        $request->attributes->set(StudentDeviceLock::PASSKEY_ATTRIBUTE, $passkey);

        return app(StudentPasskeyLoginResponse::class)->toResponse($request);
    }

    private function spendReplacement(Student $student): void
    {
        StudentDeviceEvent::query()->create([
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACED,
            'ip' => '127.0.0.1',
        ]);
    }

    private function guardRequest(string $ip = '127.0.0.1'): Request
    {
        return Request::create('/student/device-otp/resend', 'POST', [], [], [], [
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/120 Windows',
        ]);
    }
}
