<?php

namespace Tests\Feature;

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

    private function guardRequest(string $ip = '127.0.0.1'): Request
    {
        return Request::create('/student/device-otp/resend', 'POST', [], [], [], [
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/120 Windows',
        ]);
    }
}
