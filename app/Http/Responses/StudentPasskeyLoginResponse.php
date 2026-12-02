<?php

namespace App\Http\Responses;

use App\Models\Student;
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
        if ($student instanceof Student) {
            $deviceId = StudentDeviceLock::bind($request, $student);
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
