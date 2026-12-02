<?php

namespace Tests\Feature;

use App\Mail\StudentVerificationMail;
use App\Models\Student;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentDeviceLockTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lost_cookie_on_login_asks_for_email_otp_before_replacing_the_slot(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent([
            'max_devices' => 1,
            'locked_device_id' => json_encode(['old-device']),
        ]);

        $this->from(route('student.login'))
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.device-otp'));

        $this->assertGuest('student');
        $this->assertSame(['old-device'], $student->fresh()->locked_device_ids);
        $code = $this->lastOtpCode();
        $this->post(route('student.device-otp.submit'), ['code' => $code])
            ->assertRedirect(route('student.dashboard'))
            ->assertPlainCookie(StudentDeviceLock::COOKIE);

        $student->refresh();
        $this->assertCount(1, $student->locked_device_ids);
        $this->assertNotContains('old-device', $student->locked_device_ids);
        $this->assertNotNull($student->force_logout_after);
        $this->assertAuthenticatedAs($student, 'student');
    }

    public function test_known_cookie_keeps_the_same_device_slot(): void
    {
        $student = $this->verifiedStudent([
            'max_devices' => 1,
            'locked_device_id' => json_encode(['known-device']),
        ]);

        $this->withUnencryptedCookie(StudentDeviceLock::COOKIE, 'known-device')
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.dashboard'));

        $student->refresh();
        $this->assertSame(['known-device'], $student->locked_device_ids);
        $this->assertNull($student->force_logout_after);
    }

    public function test_session_restores_a_missing_cookie_instead_of_kicking(): void
    {
        $student = $this->verifiedStudent([
            'locked_device_id' => json_encode(['dev-1']),
        ]);

        $this->actingAs($student, 'student')
            ->withSession([
                StudentDeviceLock::SESSION_KEY => 'dev-1',
                StudentDeviceLock::LOGIN_STAMP => now()->timestamp,
            ])
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertPlainCookie(StudentDeviceLock::COOKIE, 'dev-1');
    }

    public function test_a_newer_login_signs_the_old_session_out(): void
    {
        $student = $this->verifiedStudent([
            'locked_device_id' => json_encode(['new-device']),
            'force_logout_after' => now(),
        ]);

        $this->actingAs($student, 'student')
            ->withUnencryptedCookie(StudentDeviceLock::COOKIE, 'old-device')
            ->withSession([
                StudentDeviceLock::SESSION_KEY => 'old-device',
                StudentDeviceLock::LOGIN_STAMP => now()->subMinute()->timestamp,
            ])
            ->get(route('student.dashboard'))
            ->assertRedirect(route('student.login'));

        $this->assertGuest('student');
    }

    public function test_max_devices_is_capped_at_five(): void
    {
        $this->assertSame(5, StudentDeviceLock::cap(99));
        $this->assertSame(1, StudentDeviceLock::cap(0));
        $this->assertSame(2, StudentDeviceLock::cap(2));
    }

    public function test_encrypted_leftover_cookie_is_recovered_instead_of_stored_raw(): void
    {
        $uuid = (string) Str::uuid();
        $other = (string) Str::uuid();
        $student = $this->verifiedStudent([
            'max_devices' => 2,
            'locked_device_id' => json_encode([$uuid, $other]),
        ]);

        $this->withUnencryptedCookie(StudentDeviceLock::COOKIE, Crypt::encryptString($uuid))
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.dashboard'))
            ->assertPlainCookie(StudentDeviceLock::COOKIE, $uuid);

        $student->refresh();
        $this->assertSame([$uuid, $other], $student->locked_device_ids);
        $this->assertNull($student->force_logout_after);
        $this->assertAuthenticatedAs($student, 'student');
    }

    public function test_garbage_cookie_does_not_overflow_locked_device_id(): void
    {
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $student = $this->verifiedStudent([
            'max_devices' => 2,
            'locked_device_id' => json_encode([$first, $second]),
        ]);

        $garbage = 'eyJ'.str_repeat('A', 400);

        Mail::fake();
        $this->withUnencryptedCookie(StudentDeviceLock::COOKIE, $garbage)
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('student.device-otp'));

        $ids = $student->fresh()->locked_device_ids;
        $this->assertSame([$first, $second], $ids);
        $this->assertGuest('student');
    }

    public function test_email_verification_stamps_the_device_cookie(): void
    {
        $student = Student::factory()->create([
            'email_verified_at' => null,
            'status' => 0,
        ]);
        \App\Models\EmailVerificationCode::factory()->create([
            'student_id' => $student->id,
            'code' => \Illuminate\Support\Facades\Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->withCredentials()
            ->postJson(route('student.verify.submit'), [
                'email' => $student->email,
                'code' => '123456',
            ])
            ->assertOk()
            ->assertPlainCookie(StudentDeviceLock::COOKIE);

        $this->assertNotEmpty($student->fresh()->locked_device_ids);
    }

    public function test_a_second_slot_is_added_after_otp_when_max_devices_allows_it(): void
    {
        Mail::fake();
        $student = $this->verifiedStudent([
            'max_devices' => 2,
            'locked_device_id' => json_encode(['dev-1']),
        ]);

        $this->post(route('student.login.submit'), [
            'email' => $student->email,
            'password' => 'password',
        ])->assertRedirect(route('student.device-otp'));

        $code = $this->lastOtpCode();
        $this->post(route('student.device-otp.submit'), ['code' => $code])
            ->assertRedirect(route('student.dashboard'));

        $ids = $student->fresh()->locked_device_ids;
        $this->assertCount(2, $ids);
        $this->assertContains('dev-1', $ids);
        $this->assertNull($student->fresh()->force_logout_after);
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
}
