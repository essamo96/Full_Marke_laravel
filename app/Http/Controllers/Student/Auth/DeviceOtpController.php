<?php

namespace App\Http\Controllers\Student\Auth;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\StudentDeviceGuard;
use App\Support\OtpDigits;
use App\Support\StudentDeviceLock;
use App\Support\SupportContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DeviceOtpController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest:student');
    }

    public function show(Request $request, StudentDeviceGuard $devices)
    {
        $challenge = StudentDeviceLock::pullChallenge($request);
        if (! $challenge) {
            return redirect()->route('student.login');
        }

        $student = Student::query()->find($challenge['student_id']);
        if (! $student) {
            $request->session()->forget(StudentDeviceLock::CHALLENGE_KEY);

            return redirect()->route('student.login');
        }

        $wouldReplace = $devices->wouldReplace($student);

        return view('student.auth.device-otp', [
            'email' => $student->email,
            'wouldReplace' => $wouldReplace,
            'replacementsLeft' => $devices->replacementsRemaining($student),
            'replacementDays' => (int) config('student_devices.replacement_window_days', 30),
            // a passkey saved on this device can take the old slot back without spending a replacement
            'offerPasskey' => $wouldReplace && $devices->hasPasskey($student),
            'remember' => $challenge['remember'],
            'supportUrl' => SupportContact::whatsappUrl('مرحباً، أحتاج مساعدة في تأكيد جهازي على منصة Full Mark.'),
        ]);
    }

    public function verify(Request $request, StudentDeviceGuard $devices)
    {
        $challenge = StudentDeviceLock::pullChallenge($request);
        if (! $challenge) {
            return redirect()->route('student.login')->withErrors([
                'email' => 'انتهت صلاحية تأكيد الجهاز. سجّل الدخول مرة أخرى.',
            ]);
        }

        $request->merge([
            'code' => OtpDigits::normalize((string) $request->input('code')),
        ]);
        $request->validate(
            ['code' => 'required|digits:6'],
            [
                'code.required' => 'أدخل رمز التحقق.',
                'code.digits' => 'رمز التحقق يجب أن يكون 6 أرقام.',
            ]
        );

        $student = Student::query()->find($challenge['student_id']);
        if (! $student || ! $student->status || ! $student->isEmailVerified()) {
            $request->session()->forget(StudentDeviceLock::CHALLENGE_KEY);

            return redirect()->route('student.login');
        }

        if ($denied = $devices->denyIfCannotReplace($request, $student)) {
            return back()->withErrors(['code' => $denied]);
        }

        $result = $devices->verifyOtp($request, $student, $request->code);
        if ($result !== true) {
            return back()->withErrors(['code' => $result]);
        }

        StudentDeviceLock::pullChallenge($request, true);

        Auth::guard('student')->login($student, $challenge['remember']);
        $request->session()->regenerate();
        $deviceId = $devices->activate($request, $student->fresh());
        StudentDeviceLock::stampLogin($request, $deviceId);

        return redirect()->intended(route('student.dashboard'))->with('show_welcome', true);
    }

    public function resend(Request $request, StudentDeviceGuard $devices)
    {
        $challenge = StudentDeviceLock::pullChallenge($request);
        if (! $challenge) {
            return redirect()->route('student.login');
        }

        $student = Student::query()->find($challenge['student_id']);
        if (! $student) {
            return redirect()->route('student.login');
        }

        $blocked = $devices->sendOtp($request, $student);
        if ($blocked) {
            return back()->withErrors(['code' => $blocked]);
        }

        return back()->with('success', __('app.code_resent'));
    }
}
