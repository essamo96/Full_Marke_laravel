<?php

namespace App\Http\Controllers\Student\Auth;

use App\Actions\SendVerificationCodeAction;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\StudentDeviceGuard;
use App\Support\StudentDeviceLock;
use App\Support\SupportContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest:student')->except('logout');
        $this->middleware('auth:student')->only('logout');
    }

    public function showLoginForm()
    {
        return view('student.auth.login');
    }

    public function login(Request $request, SendVerificationCodeAction $sendCode, StudentDeviceGuard $devices)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (! Auth::guard('student')->validate($credentials)) {
            return back()->withErrors([
                'email' => __('auth.failed'),
            ])->onlyInput('email');
        }

        $student = Student::query()->where('email', $credentials['email'])->first();
        if (! $student) {
            return back()->withErrors([
                'email' => __('auth.failed'),
            ])->onlyInput('email');
        }

        if (! $student->status) {
            if (! $student->isEmailVerified()) {
                $request->session()->put('otp.student.email', $student->email);
                $sendCode->execute($student);

                return redirect()->route('student.login')->withErrors([
                    'email' => __('app.account_not_verified'),
                ]);
            }

            return back()->withErrors([
                'email' => __('app.account_suspended_fees', ['amount' => number_format($student->total_due, 2)]),
            ])->onlyInput('email');
        }

        // Unknown browser (new, or its device cookie was cleared): prove it by email code.
        if (StudentDeviceLock::needsChallenge($request, $student)) {
            if ($denied = $devices->denyIfCannotReplace($request, $student)) {
                // Quota used up: the passkey (survives a cookie wipe) is the way back in; else support.
                return back()->withErrors([
                    'email' => $denied,
                ])->with('device_recovery', [
                    'passkey' => $devices->hasPasskey($student),
                    'support_url' => SupportContact::whatsappUrl(
                        'مرحباً، أنا '.($student->full_name_ar ?: $student->email).' ولا أستطيع الدخول إلى منصة Full Mark: تجاوزت حد استبدال الأجهزة بعد مسح بيانات المتصفح. أرجو إعادة ضبط أجهزتي.'
                    ),
                ])->onlyInput('email');
            }

            $blocked = $devices->sendOtp($request, $student);
            if ($blocked) {
                return back()->withErrors(['email' => $blocked])->onlyInput('email');
            }

            StudentDeviceLock::beginChallenge($request, $student, $request->boolean('remember'));

            return redirect()->route('student.device-otp')->with('status', $devices->challengeMessage($student));
        }

        Auth::guard('student')->attempt($credentials, $request->boolean('remember'));
        $deviceId = StudentDeviceLock::bind($request, $student->fresh());

        $request->session()->regenerate();
        StudentDeviceLock::stampLogin($request, $deviceId);

        return redirect()->intended(route('student.dashboard'))->with('show_welcome', true);
    }

    public function logout(Request $request)
    {
        Auth::guard('student')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('student.login');
    }
}
