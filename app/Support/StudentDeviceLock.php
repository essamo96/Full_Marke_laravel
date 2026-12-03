<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared constants and helpers for the student device lock.
 *
 * The cookie value is a random UUID, not a secret — it is deliberately left
 * unencrypted (see bootstrap encryptCookies except) so rotating APP_KEY does
 * not look like a new phone. HttpOnly + SameSite still apply.
 */
class StudentDeviceLock
{
    public const COOKIE = 'fma_student_device_id';

    public const SESSION_KEY = 'student_device_id';

    public const LOGIN_STAMP = 'student_logged_in_at';

    public const CHALLENGE_KEY = 'student.device_challenge';

    public const CHALLENGE_TTL = 900;

    // 10 years — effectively "until the student clears their browser data".
    public const COOKIE_MINUTES = 60 * 24 * 365 * 10;

    public const MAX = 5;

    /** Request attribute holding the Passkey that just signed this request in (set by the login authorizer). */
    public const PASSKEY_ATTRIBUTE = 'student_device.passkey';

    /** Site-settings option key of the global ON/OFF switch. */
    public const SETTING_KEY = 'student_device_lock';

    public static function cap(null|int|string $maxDevices): int
    {
        return max(1, min(self::MAX, (int) ($maxDevices ?: 1)));
    }

    /**
     * Global switch (admin: "الطلاب المتصلون الآن" screen). Defaults to ON so
     * nothing changes for an install that never touched the setting.
     */
    public static function globallyEnabled(): bool
    {
        return filter_var(
            SiteSetting::option(self::SETTING_KEY, config('student_devices.lock_enabled', true)),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    /**
     * Whether the device lock applies to this student: the per-student
     * override (students.device_lock: 1 / 0) wins, NULL follows the global
     * switch. When OFF the student can sign in from any browser without the
     * new-device code, no device slot is claimed or replaced, and video
     * sessions are not capped per device. Registered devices are kept, so
     * turning the lock back ON restores the previous state.
     */
    public static function enabledFor(?Student $student): bool
    {
        if ($student && $student->device_lock !== null) {
            return (bool) $student->device_lock;
        }

        return self::globallyEnabled();
    }

    public static function read(Request $request): string
    {
        $fromCookie = self::normalize((string) $request->cookie(self::COOKIE));
        if ($fromCookie !== '') {
            return $fromCookie;
        }

        if (! $request->hasSession()) {
            return '';
        }

        return self::normalize((string) $request->session()->get(self::SESSION_KEY, ''));
    }

    /**
     * UUID (or a short legacy token). Rejects leftover EncryptCookies payloads
     * that would overflow VARCHAR and count as a new phone.
     */
    public static function isValid(string $id): bool
    {
        if ($id === '' || strlen($id) > 64) {
            return false;
        }

        if (Str::isUuid($id)) {
            return true;
        }

        return (bool) preg_match('/^[A-Za-z0-9._-]+$/', $id);
    }

    public static function normalize(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        if (self::isValid($raw)) {
            return $raw;
        }

        $plain = self::decryptLegacyCookie($raw);

        return self::isValid($plain) ? $plain : '';
    }

    /**
     * @param  list<mixed>  $ids
     * @return list<string>
     */
    public static function sanitizeIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = self::normalize(is_string($id) ? $id : '');
            if ($id !== '' && ! in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    public static function queue(string $deviceId): void
    {
        Cookie::queue(cookie(
            self::COOKIE,
            $deviceId,
            self::COOKIE_MINUTES,
            '/',
            config('session.domain'),
            // SESSION_SECURE_COOKIE unset -> follow the request, so the cookie is Secure on https.
            (bool) (config('session.secure') ?? (app()->bound('request') && request()->isSecure())),
            true,
            false,
            config('session.same_site', 'lax')
        ));
    }

    public static function remember(Request $request, string $deviceId): void
    {
        $request->session()->put(self::SESSION_KEY, $deviceId);
        self::queue($deviceId);
    }

    /**
     * Persist this browser as an allowed device. Call only after the student
     * has proven this browser (known cookie, or Gmail OTP for a new one).
     * If the account is already at max_devices, a slot is dropped and older
     * sessions are marked for force-logout. $preferDrop lists slots to free
     * first (e.g. the earlier copy of this same browser, whose cookie was
     * cleared); otherwise the oldest slot goes.
     *
     * @param  list<string>  $preferDrop
     * @return array{dropped: list<string>, replaced: bool, added: bool}
     */
    public static function claim(Student $student, string $deviceId, array $preferDrop = []): array
    {
        $empty = ['dropped' => [], 'replaced' => false, 'added' => false];
        $deviceId = self::normalize($deviceId);
        if ($deviceId === '') {
            return $empty;
        }

        $ids = self::sanitizeIds($student->locked_device_ids);
        $max = self::cap($student->max_devices);
        $already = in_array($deviceId, $ids, true);
        $dropped = [];

        if (! $already) {
            $ids[] = $deviceId;
            $excess = count($ids) - $max;
            if ($excess > 0) {
                // preferred slots first, then oldest-first; never the device being claimed
                $order = array_merge(
                    array_values(array_filter($preferDrop, fn ($id) => in_array($id, $ids, true))),
                    $ids
                );
                foreach ($order as $id) {
                    if (count($dropped) >= $excess) {
                        break;
                    }
                    if ($id !== $deviceId && ! in_array($id, $dropped, true)) {
                        $dropped[] = $id;
                    }
                }
                $ids = array_values(array_filter($ids, fn ($id) => ! in_array($id, $dropped, true)));
                $student->force_logout_after = now();
            }
        }

        $encoded = json_encode($ids);
        if ($already && $encoded === $student->getRawOriginal('locked_device_id')) {
            return $empty;
        }

        $student->locked_device_id = $encoded;
        $student->locked_device_id_set_at = now();

        return [
            'dropped' => $dropped,
            'replaced' => $dropped !== [],
            'added' => ! $already,
        ];
    }

    public static function bind(Request $request, Student $student): string
    {
        $deviceId = self::read($request) ?: (string) Str::uuid();
        // With the lock OFF the browser is still identified (cookie) for the
        // admin's "connected now" screen, but it never takes or replaces a slot.
        if (self::enabledFor($student)) {
            self::claim($student, $deviceId);
        }

        $updates = [
            'last_seen_at' => now(),
            'locked_ip' => $request->ip(),
            'locked_device_id' => $student->locked_device_id,
            'locked_device_id_set_at' => $student->locked_device_id_set_at,
            'force_logout_after' => $student->force_logout_after,
        ];
        if (! $student->locked_ip_set_at) {
            $updates['locked_ip_set_at'] = now();
        }
        $student->forceFill($updates)->save();

        return $deviceId;
    }

    public static function stampLogin(Request $request, string $deviceId): void
    {
        $request->session()->put(self::LOGIN_STAMP, now()->timestamp);
        self::remember($request, $deviceId);
    }

    public static function allows(Student $student, string $deviceId): bool
    {
        if (! self::enabledFor($student)) {
            return true;
        }

        $ids = $student->locked_device_ids;
        if ($ids === []) {
            return true;
        }

        return $deviceId !== '' && in_array($deviceId, $ids, true);
    }

    /**
     * True when this browser is new and the account already has at least one
     * locked device — login must wait for the email OTP before claim().
     */
    public static function needsChallenge(Request $request, Student $student): bool
    {
        return $student->locked_device_ids !== []
            && ! self::allows($student, self::read($request));
    }

    public static function beginChallenge(Request $request, Student $student, bool $remember = false): void
    {
        $request->session()->put(self::CHALLENGE_KEY, [
            'student_id' => $student->id,
            'remember' => $remember,
            'at' => now()->timestamp,
        ]);
    }

    /**
     * @return array{student_id:int, remember:bool, at:int}|null
     */
    public static function pullChallenge(Request $request, bool $forget = false): ?array
    {
        $raw = $request->session()->get(self::CHALLENGE_KEY);
        if (! is_array($raw) || empty($raw['student_id'])) {
            return null;
        }
        if (now()->timestamp - (int) ($raw['at'] ?? 0) > self::CHALLENGE_TTL) {
            $request->session()->forget(self::CHALLENGE_KEY);

            return null;
        }
        if ($forget) {
            $request->session()->forget(self::CHALLENGE_KEY);
        }

        return [
            'student_id' => (int) $raw['student_id'],
            'remember' => (bool) ($raw['remember'] ?? false),
            'at' => (int) ($raw['at'] ?? 0),
        ];
    }

    private static function decryptLegacyCookie(string $raw): string
    {
        if (! str_starts_with($raw, 'eyJ')) {
            return '';
        }

        foreach ([false, true] as $unserialize) {
            try {
                $plain = Crypt::decrypt($raw, $unserialize);

                return is_string($plain) ? trim($plain) : '';
            } catch (Throwable) {
                continue;
            }
        }

        return '';
    }
}
