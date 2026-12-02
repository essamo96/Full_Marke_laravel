<?php

namespace App\Http\Middleware;

use App\Support\StudentDeviceLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the device lock enforced for the whole session, not just at login:
 * if an admin clears devices, or a newer login replaced this slot, the old
 * session is signed out on the next request.
 *
 * Cookie and session are both consulted so a dropped Set-Cookie (in-app
 * browsers, www vs apex) does not look like "another device" while the
 * session is still valid — the cookie is re-queued when restored from session.
 */
class EnforceStudentDeviceLock
{
    public function handle(Request $request, Closure $next): Response
    {
        $student = Auth::guard('student')->user();

        $deviceId = StudentDeviceLock::read($request);
        if ($student && $deviceId !== '' && trim((string) $request->cookie(StudentDeviceLock::COOKIE)) === '') {
            StudentDeviceLock::queue($deviceId);
        }

        $sessionStartedAt = $request->session()->get(StudentDeviceLock::LOGIN_STAMP);
        $forceLoggedOut = $student
            && $student->force_logout_after
            && (! $sessionStartedAt || $student->force_logout_after->timestamp > $sessionStartedAt);

        $deviceMismatch = $student && ! StudentDeviceLock::allows($student, $deviceId);

        if ($student && ($deviceMismatch || $forceLoggedOut)) {
            Auth::guard('student')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'تم تسجيل خروجك — تم فتح هذا الحساب من جهاز آخر.';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect()->route('student.login')->withErrors(['email' => $message]);
        }

        if ($student && (! $student->last_seen_at || $student->last_seen_at->lt(now()->subMinute()))) {
            $student->timestamps = false;
            $student->update(['last_seen_at' => now()]);
        }

        return $next($request);
    }
}
