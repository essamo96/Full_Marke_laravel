<?php

namespace App\Http\Responses;

use App\Models\Student;
use App\Services\StudentDeviceGuard;
use App\Support\StudentDeviceLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Passkey;
use Symfony\Component\HttpFoundation\Response;

/**
 * After laravel/passkeys verified the credential and signed the student in.
 *
 * Unknown browser (device cookie missing / cleared):
 *   1. the passkey was created or used on one of the student's approved
 *      devices -> give this browser that device id back (no new slot, no
 *      replacement spent) and continue;
 *   2. otherwise fall back to the email-code challenge, exactly like a
 *      password login (replacement quota applies).
 */
class StudentPasskeyLoginResponse implements PasskeyLoginResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $student = Auth::guard('student')->user();
        $devices = app(StudentDeviceGuard::class);
        $passkey = $request->attributes->get(StudentDeviceLock::PASSKEY_ATTRIBUTE);
        $passkey = $passkey instanceof Passkey ? $passkey : null;

        if ($student instanceof Student && StudentDeviceLock::needsChallenge($request, $student)) {
            if ($deviceId = $devices->restoreFromPasskey($request, $student, $passkey)) {
                $request->session()->forget(StudentDeviceLock::CHALLENGE_KEY);
                StudentDeviceLock::stampLogin($request, $deviceId);

                return $this->success($request, 'تم التعرّف على جهازك بمفتاح المرور وإعادة ربط هذا المتصفح.');
            }

            return $this->challenge($request, $student, $devices);
        }

        if ($student instanceof Student) {
            $deviceId = StudentDeviceLock::bind($request, $student);
            $request->session()->regenerate();
            StudentDeviceLock::stampLogin($request, $deviceId);
            // learn which approved device this passkey lives on (backfills passkeys made before the link existed)
            $devices->rememberPasskeyDevice($passkey, $student, $deviceId);
        }

        return $this->success($request, 'تم تسجيل الدخول بمفتاح المرور.');
    }

    private function challenge(Request $request, Student $student, StudentDeviceGuard $devices): Response
    {
        $remember = (bool) $request->boolean('remember');
        Auth::guard('student')->logout();

        // Already on the code screen for this account: don't send yet another code.
        $open = StudentDeviceLock::pullChallenge($request);
        if ($open && $open['student_id'] === (int) $student->id) {
            return $this->error(
                $request,
                'مفتاح المرور هذا غير مرتبط بأحد أجهزتك المعتمدة، فلا يمكنه استعادة الجهاز. أدخل الرمز المرسل إلى بريدك بدلاً من ذلك.',
                422,
                route('student.device-otp')
            );
        }

        if ($denied = $devices->denyIfCannotReplace($request, $student)) {
            return $this->error($request, $denied, 422, route('student.login'));
        }

        if ($blocked = $devices->sendOtp($request, $student)) {
            return $this->error($request, $blocked, 429, route('student.login'));
        }

        StudentDeviceLock::beginChallenge($request, $student, $remember);
        $message = $devices->challengeMessage($student);

        if ($request->wantsJson()) {
            return new JsonResponse(['redirect' => route('student.device-otp'), 'message' => $message]);
        }

        return redirect()->route('student.device-otp')->with('status', $message);
    }

    private function success(Request $request, string $message): Response
    {
        $redirect = route('student.dashboard');

        if ($request->wantsJson()) {
            return new JsonResponse(['redirect' => $redirect, 'message' => $message]);
        }

        return redirect()->intended($redirect);
    }

    private function error(Request $request, string $message, int $status, string $fallback): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['message' => $message], $status);
        }

        return redirect($fallback)->withErrors(['email' => $message]);
    }
}
