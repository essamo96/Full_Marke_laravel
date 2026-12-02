<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StudentDeviceLockTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lost_cookie_on_login_replaces_the_old_slot_instead_of_rejecting(): void
    {
        $student = $this->verifiedStudent([
            'max_devices' => 1,
            'locked_device_id' => json_encode(['old-device']),
        ]);

        $this->from(route('student.login'))
            ->post(route('student.login.submit'), [
                'email' => $student->email,
                'password' => 'password',
            ])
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
}
