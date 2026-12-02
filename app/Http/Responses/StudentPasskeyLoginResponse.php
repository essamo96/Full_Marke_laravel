<?php

namespace App\Http\Responses;

use App\Models\Student;
use App\Services\StudentDeviceGuard;
use App\Support\StudentDeviceLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Symfony\Component\HttpFoundation\Response;

class StudentPasskeyLoginResponse implements PasskeyLoginResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $student = Auth::guard('student')->user();
        $devices = app(StudentDeviceGuard::class);

        if ($student instanceof Student && StudentDeviceLock::needsChallenge($request, $student)) {
            $remember = (bool) $request->boolean('remember');
            Auth::guard('student')->logout();

            if ($denied = $devices->denyIfCannotReplace($request, $student)) {
                if ($request->wantsJson()) {
                    return new JsonResponse(['message' => $denied], 422);
                }

                return redirect()->route('student.login')->withErrors(['email' => $denied]);
            }

            $blocked = $devices->sendOtp($request, $student);
            if ($blocked) {
                if ($request->wantsJson()) {
                    return new JsonResponse(['message' => $blocked], 429);
                }

                return redirect()->route('student.login')->withErrors(['email' => $blocked]);
            }

            StudentDeviceLock::beginChallenge($request, $student, $remember);
            $redirect = route('student.device-otp');
            if ($request->wantsJson()) {
                return new JsonResponse([
                    'redirect' => $redirect,
                    'message' => 'جهاز جديد — أدخل الرمز المرسل إلى بريدك.',
                ]);
            }

            return redirect()->route('student.device-otp');
        }

        if ($student instanceof Student) {
            $deviceId = StudentDeviceLock::bind($request, $student);
            $request->session()->regenerate();
            StudentDeviceLock::stampLogin($request, $deviceId);
        }

        $redirect = route('student.dashboard');

        if ($request->wantsJson()) {
            return new JsonResponse([
                'redirect' => $redirect,
                'message' => 'تم تسجيل الدخول بمفتاح المرور.',
            ]);
        }

        return redirect()->intended($redirect);
    }
}
