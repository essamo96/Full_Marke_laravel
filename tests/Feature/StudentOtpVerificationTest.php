<?php

namespace Tests\Feature;

use App\Mail\StudentVerificationMail;
use App\Models\EmailVerificationCode;
use App\Models\Student;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentOtpVerificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_eastern_arabic_digits_verify_the_account(): void
    {
        $student = $this->unverifiedStudent();
        $this->storeCode($student, '847291');

        $this->postJson(route('student.verify.submit'), [
            'email' => $student->email,
            'code' => '٨٤٧٢٩١',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertNotNull($student->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($student, 'student');
    }

    public function test_gmail_copied_blob_verifies_the_account(): void
    {
        $student = $this->unverifiedStudent();
        $this->storeCode($student, '847291');

        $this->postJson(route('student.verify.submit'), [
            'email' => $student->email,
            'code' => "رمز التحقق من بريدك الإلكتروني:\n\n847291\n\nصالح لمدة عشر دقائق.",
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_wrong_code_is_still_rejected(): void
    {
        $student = $this->unverifiedStudent();
        $this->storeCode($student, '847291');

        $this->postJson(route('student.verify.submit'), [
            'email' => $student->email,
            'code' => '000000',
        ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertNull($student->fresh()->email_verified_at);
    }

    public function test_verification_mail_is_html_with_a_copyable_code_and_no_stray_digits(): void
    {
        $mailable = new StudentVerificationMail('847291', 10);
        $html = $mailable->render();

        $this->assertStringContainsString('847291', $html);
        $this->assertStringContainsString('عشر دقائق', $html);
        $this->assertStringNotContainsString('10 minutes', $html);
        $this->assertStringNotContainsString('<x-mail::message>', $html);
    }

    private function unverifiedStudent(): Student
    {
        return Student::factory()->create([
            'email_verified_at' => null,
            'status' => 0,
        ]);
    }

    private function storeCode(Student $student, string $code): EmailVerificationCode
    {
        return EmailVerificationCode::factory()->create([
            'student_id' => $student->id,
            'code' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);
    }
}
