<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class StudentPasskeyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_options_are_issued_to_guests(): void
    {
        $this->getJson(route('passkey.login-options'))
            ->assertOk()
            ->assertJsonStructure(['options' => ['challenge', 'rpId', 'timeout']]);

        $this->assertNotEmpty(session('passkey.verification_options'));
    }

    public function test_login_without_a_credential_is_rejected(): void
    {
        $this->postJson(route('passkey.login'), [])
            ->assertStatus(422);
    }

    public function test_a_student_can_request_registration_options(): void
    {
        $student = Student::factory()->create([
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        $this->actingAs($student, 'student')
            ->getJson(route('passkey.registration-options'))
            ->assertOk()
            ->assertJsonStructure(['options' => ['challenge', 'user', 'rp']]);

        $this->assertNotEmpty(session('passkey.registration_options'));
    }

    public function test_guests_cannot_register_a_passkey(): void
    {
        $this->getJson(route('passkey.registration-options'))
            ->assertUnauthorized();
    }

    public function test_passkey_login_response_stamps_the_device_lock(): void
    {
        $student = Student::factory()->create([
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        $this->actingAs($student, 'student');
        $request = \Illuminate\Http\Request::create('/passkeys/login', 'POST');
        $request->headers->set('Accept', 'application/json');
        $request->setLaravelSession($this->app['session.store']);

        $response = app(\App\Http\Responses\StudentPasskeyLoginResponse::class)->toResponse($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotEmpty($student->fresh()->locked_device_ids);
        $this->assertNotEmpty(session(StudentDeviceLock::SESSION_KEY));
    }

    public function test_student_is_the_passkey_user_model(): void
    {
        $this->assertSame(Student::class, Passkeys::userModel());
        $this->assertTrue((new Student) instanceof \Laravel\Passkeys\Contracts\PasskeyUser);
    }
}
