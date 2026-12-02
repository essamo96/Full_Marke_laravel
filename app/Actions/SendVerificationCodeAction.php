<?php

namespace App\Actions;

use App\Models\EmailVerificationCode;
use App\Models\Student;
use App\Mail\StudentVerificationMail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class SendVerificationCodeAction
{
    public function execute(Student $student, int $minutes = 10, bool $queue = true)
    {
        EmailVerificationCode::where('student_id', $student->id)->delete();

        // 1. Generate 6-digit random code
        $code = (string) random_int(100000, 999999);

        // 2. Hash and store it with the requested expiration
        EmailVerificationCode::create([
            'student_id' => $student->id,
            'code' => Hash::make($code),
            'expires_at' => now()->addMinutes($minutes),
            'attempts' => 0,
        ]);

        // Device-lock codes are sent immediately so a new browser is not stuck
        // waiting for queue:work. Registration can still queue.
        try {
            $mailable = new StudentVerificationMail($code, $minutes);
            if ($queue) {
                Mail::to($student->email)->send($mailable);
            } else {
                Mail::to($student->email)->sendNow($mailable);
            }
        } catch (\Throwable $e) {
            Log::error('Student Verification OTP mail send failed', [
                'student_id' => $student->id, 
                'email' => $student->email, 
                'error' => $e->getMessage()
            ]);
        }
    }
}
