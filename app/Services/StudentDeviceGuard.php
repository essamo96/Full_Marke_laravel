<?php

namespace App\Services;

use App\Actions\SendVerificationCodeAction;
use App\Mail\StudentNewDeviceMail;
use App\Models\EmailVerificationCode;
use App\Models\Student;
use App\Models\StudentDeviceEvent;
use App\Models\VideoAccessLog;
use App\Support\StudentDeviceLock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkey;

class StudentDeviceGuard
{
    public function __construct(private readonly SendVerificationCodeAction $codes)
    {
    }

    public function wouldReplace(Student $student): bool
    {
        $ids = $student->locked_device_ids;
        if ($ids === []) {
            return false;
        }

        return count($ids) >= StudentDeviceLock::cap($student->max_devices);
    }

    public function replacementsUsed(Student $student): int
    {
        $days = max(1, (int) config('student_devices.replacement_window_days', 30));
        $since = now()->subDays($days);
        if ($student->device_replacements_reset_at && $student->device_replacements_reset_at->gt($since)) {
            $since = $student->device_replacements_reset_at;
        }

        return StudentDeviceEvent::query()
            ->where('student_id', $student->id)
            ->where('event', StudentDeviceEvent::REPLACED)
            ->where('created_at', '>', $since)
            ->count();
    }

    public function canReplace(Student $student): bool
    {
        $limit = max(0, (int) config('student_devices.replacements_per_window', 1));

        return $this->replacementsUsed($student) < $limit;
    }

    public function replacementsRemaining(Student $student): int
    {
        $limit = max(0, (int) config('student_devices.replacements_per_window', 1));

        return max(0, $limit - $this->replacementsUsed($student));
    }

    /** When the oldest counted replacement leaves the window (null if a replacement is available now). */
    public function nextReplacementAt(Student $student): ?Carbon
    {
        $limit = max(0, (int) config('student_devices.replacements_per_window', 1));
        $days = max(1, (int) config('student_devices.replacement_window_days', 30));
        $since = now()->subDays($days);
        if ($student->device_replacements_reset_at && $student->device_replacements_reset_at->gt($since)) {
            $since = $student->device_replacements_reset_at;
        }

        $events = StudentDeviceEvent::query()
            ->where('student_id', $student->id)
            ->where('event', StudentDeviceEvent::REPLACED)
            ->where('created_at', '>', $since)
            ->orderBy('created_at')
            ->pluck('created_at');

        if ($limit === 0 || $events->count() < $limit) {
            return null; // limit 0 never frees up; under the limit a replacement is available now
        }

        return Carbon::parse($events[$events->count() - $limit])->addDays($days);
    }

    public function hasPasskey(Student $student): bool
    {
        try {
            return $student->passkeys()->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public function replacementDeniedMessage(?Student $student = null): string
    {
        $days = (int) config('student_devices.replacement_window_days', 30);
        $limit = (int) config('student_devices.replacements_per_window', 1);

        $message = 'لم نتعرّف على هذا المتصفح (غالباً لأن بيانات التصفح أو الكوكيز مُسحت، أو لأنه متصفح جديد)، '
            ."وقد استخدمت حد استبدال الأجهزة ({$limit} كل {$days} يوماً).";

        if ($student && $this->hasPasskey($student)) {
            return $message.' إن كان مفتاح المرور محفوظاً على هذا الجهاز فاضغط «الدخول بمفتاح المرور» لاستعادة جهازك دون استهلاك الحد، وإلا تواصل مع الإدارة (الدعم الفني) لإعادة ضبط أجهزتك.';
        }

        $next = $student ? $this->nextReplacementAt($student) : null;

        return $message.' تواصل مع الإدارة (الدعم الفني) لإعادة ضبط أجهزتك'
            .($next ? '، أو حاول مجدداً بعد '.$next->timezone(config('app.timezone'))->format('Y-m-d') : '')
            .'.';
    }

    /**
     * The status line shown on the code screen: adding a free slot vs. taking
     * over an old one (the common "I cleared my browser data" case).
     */
    public function challengeMessage(Student $student): string
    {
        if (! $this->wouldReplace($student)) {
            return 'متصفح جديد — أرسلنا رمزاً إلى بريدك لإضافته إلى أجهزتك المعتمدة.';
        }

        return 'لم نتعرّف على هذا المتصفح — غالباً لأن بيانات التصفح (الكوكيز) مُسحت أو لأنك تستخدم متصفحاً جديداً. '
            .'أدخل الرمز المرسل إلى بريدك لاعتماده بدلاً من جهازك السابق.';
    }

    /**
     * Refuse a new slot when this claim would drop an old device and the
     * student has already used their replacement quota. Returns the Arabic
     * error (and logs the denial) or null when activation may proceed.
     */
    public function denyIfCannotReplace(Request $request, Student $student): ?string
    {
        if (! $this->wouldReplace($student) || $this->canReplace($student)) {
            return null;
        }

        $this->log($request, $student, StudentDeviceEvent::REPLACEMENT_DENIED);

        return $this->replacementDeniedMessage($student);
    }

    /**
     * Passkey sign-in on a browser whose device cookie is gone: if this passkey
     * was created / used on one of the student's approved devices, hand that
     * device id back to the browser. Nothing is added, dropped or counted as a
     * replacement. Streams still open under that id are closed (that browser
     * copy lost its cookie, or is a second copy of the same id).
     *
     * @return string|null the restored device id, or null when the passkey cannot vouch for a device
     */
    public function restoreFromPasskey(Request $request, Student $student, ?Passkey $passkey): ?string
    {
        if (! $passkey || (int) $passkey->user_id !== (int) $student->id || ! StudentDeviceLock::enabledFor($student)) {
            return null;
        }

        $deviceId = StudentDeviceLock::normalize((string) $passkey->getAttribute('device_id'));
        if ($deviceId === '' || ! in_array($deviceId, $student->locked_device_ids, true)) {
            return null;
        }

        $this->closeStreams($student, [$deviceId]);

        $student->forceFill([
            'last_seen_at' => now(),
            'locked_ip' => $request->ip(),
        ])->save();

        $this->log($request, $student, StudentDeviceEvent::PASSKEY_RESTORED, [
            'passkey_id' => $passkey->id,
        ], $deviceId);

        return $deviceId;
    }

    /**
     * Link a passkey to the approved device it was used on, so it can restore
     * that device after a cookie wipe. Only fills an empty link: a synced passkey
     * keeps pointing at the first device it was seen on.
     */
    public function rememberPasskeyDevice(?Passkey $passkey, Student $student, string $deviceId): void
    {
        $deviceId = StudentDeviceLock::normalize($deviceId);
        if (! $passkey || $deviceId === '' || (int) $passkey->user_id !== (int) $student->id
            || $passkey->getAttribute('device_id')
            || ! in_array($deviceId, $student->locked_device_ids, true)) {
            return;
        }

        try {
            $passkey->forceFill(['device_id' => $deviceId])->saveQuietly();
        } catch (\Throwable) {
            // column not migrated yet - restore simply stays unavailable
        }
    }

    /**
     * Slots that most likely belong to this same browser (same browser + OS as
     * the last activity recorded for that slot). When a replacement is needed
     * these are freed first, so re-verifying a laptop after clearing its
     * cookies does not sign the student's phone out instead. Only picks WHICH
     * slot is freed - it never grants access by itself.
     *
     * @return list<string>
     */
    public function sameBrowserSlots(Request $request, Student $student): array
    {
        $ids = $student->locked_device_ids;
        if (count($ids) < 2) {
            return [];
        }

        $label = $this->labelForUserAgent((string) $request->userAgent());
        $lastAgent = StudentDeviceEvent::query()
            ->where('student_id', $student->id)
            ->whereIn('device_id', $ids)
            ->whereNotNull('user_agent')
            ->orderByDesc('id')
            ->get(['device_id', 'user_agent'])
            ->unique('device_id')
            ->pluck('user_agent', 'device_id');

        return array_values(array_filter(
            $ids,
            fn (string $id) => isset($lastAgent[$id]) && $this->labelForUserAgent((string) $lastAgent[$id]) === $label
        ));
    }

    public function sendBlockedReason(Request $request, Student $student): ?string
    {
        if (Cache::has($this->lockKey($student))) {
            $minutes = (int) config('student_devices.otp_lock_minutes', 15);

            return "تجاوزت محاولات الرمز. حاول بعد {$minutes} دقيقة أو تواصل مع الإدارة.";
        }

        $accountKey = $this->accountSendKey($student);
        $accountMax = (int) config('student_devices.otp_send_per_account', 3);
        if (RateLimiter::tooManyAttempts($accountKey, $accountMax)) {
            return 'طلبت رموزاً كثيرة لهذا الحساب. انتظر قليلاً ثم أعد المحاولة.';
        }

        $ipKey = $this->ipSendKey($request);
        $ipMax = (int) config('student_devices.otp_send_per_ip', 10);
        if (RateLimiter::tooManyAttempts($ipKey, $ipMax)) {
            return 'تجاوزت حد الإرسال من هذه الشبكة. حاول لاحقاً.';
        }

        return null;
    }

    public function sendOtp(Request $request, Student $student): ?string
    {
        $blocked = $this->sendBlockedReason($request, $student);
        if ($blocked) {
            return $blocked;
        }

        RateLimiter::hit($this->accountSendKey($student), (int) config('student_devices.otp_send_account_decay', 600));
        RateLimiter::hit($this->ipSendKey($request), (int) config('student_devices.otp_send_ip_decay', 3600));

        $this->codes->execute(
            $student,
            (int) config('student_devices.otp_minutes', 10),
            false
        );

        $this->log($request, $student, StudentDeviceEvent::OTP_REQUESTED);

        return null;
    }

    /**
     * @return true|string true on success, Arabic error otherwise
     */
    public function verifyOtp(Request $request, Student $student, string $code): true|string
    {
        if (Cache::has($this->lockKey($student))) {
            $minutes = (int) config('student_devices.otp_lock_minutes', 15);

            return "تجاوزت محاولات الرمز. حاول بعد {$minutes} دقيقة.";
        }

        $verification = EmailVerificationCode::active()
            ->where('student_id', $student->id)
            ->latest('id')
            ->first();

        if (! $verification) {
            return 'انتهت صلاحية الكود أو غير موجود، اطلب رمزاً جديداً.';
        }

        $maxAttempts = (int) config('student_devices.otp_max_attempts', 5);
        if ($verification->attempts >= $maxAttempts) {
            $this->lockOtp($student);

            return 'تجاوزت الحد الأقصى للمحاولات. انتظر ثم اطلب رمزاً جديداً.';
        }

        if (! Hash::check($code, $verification->code)) {
            $verification->increment('attempts');
            $this->log($request, $student, StudentDeviceEvent::OTP_FAILED, [
                'attempts' => $verification->attempts,
            ]);
            if ($verification->fresh()->attempts >= $maxAttempts) {
                $this->lockOtp($student);

                return 'تجاوزت الحد الأقصى للمحاولات. انتظر ثم اطلب رمزاً جديداً.';
            }

            return (string) __('app.invalid_or_expired_code');
        }

        EmailVerificationCode::where('student_id', $student->id)->delete();
        $this->log($request, $student, StudentDeviceEvent::OTP_ACCEPTED);

        return true;
    }

    /**
     * Bind this browser after OTP (or first enrollment). Closes streams on
     * dropped devices, emails the student, and records replacement events.
     */
    public function activate(Request $request, Student $student): string
    {
        $before = $student->locked_device_ids;
        $deviceId = StudentDeviceLock::read($request) ?: (string) Str::uuid();
        $result = StudentDeviceLock::claim($student, $deviceId, $this->sameBrowserSlots($request, $student));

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

        $dropped = $result['dropped'];
        if ($dropped !== []) {
            $this->closeStreams($student, $dropped);
            $this->log($request, $student, StudentDeviceEvent::REPLACED, [
                'dropped' => $dropped,
                'device_id' => $deviceId,
            ], $deviceId);
        }

        if ($result['added']) {
            $this->log($request, $student, StudentDeviceEvent::ACTIVATED, [
                'device_id' => $deviceId,
                'replaced' => $result['replaced'],
            ], $deviceId);
        }

        if ($result['added'] && $before !== []) {
            $this->notifyNewDevice($request, $student);
        }

        return $deviceId;
    }

    /**
     * @param  list<string>  $deviceIds
     */
    public function closeStreams(Student $student, array $deviceIds): void
    {
        if ($deviceIds === []) {
            return;
        }

        $now = now();
        $query = VideoAccessLog::query()
            ->where('student_id', $student->id)
            ->whereIn('device_id', $deviceIds)
            ->whereNull('ended_at');

        $payload = ['ended_at' => $now];
        if (Schema::hasColumn('video_access_logs', 'closed_at')) {
            $payload['closed_at'] = $now;
        }

        $query->update($payload);
    }

    public function resetReplacements(Student $student, Request $request): void
    {
        $student->forceFill(['device_replacements_reset_at' => now()])->save();
        $this->log($request, $student, StudentDeviceEvent::REPLACEMENT_RESET);
    }

    public function log(
        Request $request,
        Student $student,
        string $event,
        array $meta = [],
        ?string $deviceId = null,
    ): void {
        StudentDeviceEvent::query()->create([
            'student_id' => $student->id,
            'event' => $event,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'device_id' => $deviceId ?: StudentDeviceLock::read($request) ?: null,
            'meta' => $meta !== [] ? $meta : null,
        ]);
    }

    public function browserLabel(Request $request): string
    {
        return $this->labelForUserAgent((string) $request->userAgent());
    }

    public function labelForUserAgent(string $ua): string
    {
        foreach ([
            'Edg' => 'Microsoft Edge',
            'OPR' => 'Opera',
            'Chrome' => 'Google Chrome',
            'Firefox' => 'Firefox',
            'Safari' => 'Safari',
        ] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                $os = str_contains($ua, 'Android') ? 'Android'
                    : (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') ? 'iOS'
                    : (str_contains($ua, 'Mac OS') ? 'Mac' : 'Windows'));

                return $label.' على '.$os;
            }
        }

        return $ua !== '' ? Str::limit($ua, 80) : 'متصفح غير معروف';
    }

    private function notifyNewDevice(Request $request, Student $student): void
    {
        try {
            Mail::to($student->email)->sendNow(new StudentNewDeviceMail([
                'browser' => $this->browserLabel($request),
                'time' => now()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'ip' => $this->approximateIp((string) $request->ip()),
            ]));
        } catch (\Throwable) {
            // Logged by mailer; never block login.
        }
    }

    private function approximateIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = 'x';

            return implode('.', $parts);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);

            return implode(':', array_slice($parts, 0, 3)).':x';
        }

        return $ip !== '' ? $ip : 'غير معروف';
    }

    private function lockOtp(Student $student): void
    {
        Cache::put(
            $this->lockKey($student),
            1,
            now()->addMinutes((int) config('student_devices.otp_lock_minutes', 15))
        );
    }

    private function lockKey(Student $student): string
    {
        return 'student.device-otp.lock.'.$student->id;
    }

    private function accountSendKey(Student $student): string
    {
        return 'student.device-otp.send.'.$student->id;
    }

    private function ipSendKey(Request $request): string
    {
        return 'student.device-otp.ip.'.$request->ip();
    }
}
