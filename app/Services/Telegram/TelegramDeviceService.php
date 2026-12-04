<?php

namespace App\Services\Telegram;

use App\Models\DeviceLoginAttempt;
use App\Models\Student;
use App\Models\StudentDevice;
use App\Models\StudentDeviceEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * جهاز تيليجرام الموثوق: أول بصمة تُسجَّل هي الوحيدة المسموحة.
 * البصمة تُهشَّش SHA-256 قبل التخزين ولا تُحفظ الخام أبداً.
 */
class TelegramDeviceService
{
    public const ERROR_MISMATCH = 'DEVICE_MISMATCH';

    public const ERROR_BLOCKED = 'ACCOUNT_BLOCKED';

    public const ERROR_MISSING = 'DEVICE_MISSING';

    public const SESSION_HASH = 'telegram_device_hash';

    public function hash(string $raw): string
    {
        return hash('sha256', strtolower(trim($raw)));
    }

    public function rawFromRequest(Request $request): string
    {
        return trim((string) $request->header('X-Device-ID', $request->input('device_id', '')));
    }

    /**
     * @return array{ok:bool, message:string, error_code:?string, device:?StudentDevice}
     */
    public function assertOrClaim(Request $request, Student $student): array
    {
        if ($student->device_blocked_at) {
            $this->logAttempt($request, $student, '', DeviceLoginAttempt::BLOCKED);

            return $this->deny('هذا الحساب موقوف بسبب محاولات دخول مشبوهة. تواصل مع الإدارة.', self::ERROR_BLOCKED);
        }

        $raw = $this->rawFromRequest($request);
        if ($raw === '' || strlen($raw) < 16 || strlen($raw) > 512) {
            return $this->deny('تعذّر التعرف على هذا الجهاز. أعد فتح الرابط من التطبيق.', self::ERROR_MISSING);
        }

        $hash = $this->hash($raw);
        $active = $this->activeDevice($student);

        if (! $active) {
            $device = $this->claim($request, $student, $hash);
            $this->remember($request, $hash);

            return ['ok' => true, 'message' => 'تم اعتماد الجهاز.', 'error_code' => null, 'device' => $device];
        }

        if (hash_equals($active->device_hash, $hash)) {
            $this->touch($request, $active);
            $this->remember($request, $hash);

            return ['ok' => true, 'message' => 'الجهاز مطابق.', 'error_code' => null, 'device' => $active];
        }

        $this->logAttempt($request, $student, $hash, DeviceLoginAttempt::MISMATCH);
        $this->maybeAutoBlock($request, $student);

        return $this->deny('هذا الحساب مرتبط بجهاز آخر.', self::ERROR_MISMATCH);
    }

    /**
     * HTML file/stream requests after bind: session holds the hashed fingerprint.
     */
    public function assertSession(Request $request, Student $student): array
    {
        if ($student->device_blocked_at) {
            return $this->deny('هذا الحساب موقوف بسبب محاولات دخول مشبوهة. تواصل مع الإدارة.', self::ERROR_BLOCKED);
        }

        $fromHeader = $this->rawFromRequest($request);
        if ($fromHeader !== '') {
            return $this->assertOrClaim($request, $student);
        }

        $active = $this->activeDevice($student);
        if (! $active) {
            return ['ok' => true, 'message' => 'لا يوجد جهاز معتمد بعد.', 'error_code' => null, 'device' => null];
        }

        $hash = (string) $request->session()->get(self::SESSION_HASH, '');
        if ($hash !== '' && hash_equals($active->device_hash, $hash)) {
            $this->touch($request, $active, throttle: true);

            return ['ok' => true, 'message' => 'الجهاز مطابق.', 'error_code' => null, 'device' => $active];
        }

        $this->logAttempt($request, $student, $hash, DeviceLoginAttempt::MISMATCH);

        return $this->deny('هذا الحساب مرتبط بجهاز آخر.', self::ERROR_MISMATCH);
    }

    public function activeDevice(Student $student): ?StudentDevice
    {
        return StudentDevice::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->latest('id')
            ->first();
    }

    public function reset(Student $student, Request $request, ?int $adminId = null): void
    {
        StudentDevice::query()->where('student_id', $student->id)->update(['is_active' => false]);
        $student->forceFill([
            'device_blocked_at' => null,
            'force_logout_after' => now(),
        ])->save();

        StudentDeviceEvent::query()->create([
            'student_id' => $student->id,
            'event' => StudentDeviceEvent::REPLACEMENT_RESET,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'device_id' => null,
            'meta' => ['admin_id' => $adminId, 'source' => 'telegram_device_reset'],
        ]);
    }

    public function unbindForLogout(Student $student): void
    {
        StudentDevice::query()->where('student_id', $student->id)->update(['is_active' => false]);
    }

    private function claim(Request $request, Student $student, string $hash): StudentDevice
    {
        $ua = (string) $request->userAgent();

        // نفس البصمة بعد /logout تُعاد تفعيلها بدل صف جديد (القيد الفريد student+hash).
        return StudentDevice::query()->updateOrCreate(
            [
                'student_id' => $student->id,
                'device_hash' => $hash,
            ],
            [
                'device_name' => $this->guessName($ua),
                'device_type' => $this->guessType($ua),
                'browser' => $this->guessBrowser($ua),
                'os' => $this->guessOs($ua),
                'ip_address' => $request->ip(),
                'telegram_chat_id' => (int) data_get($request->session()->get('telegram_mini'), 'chat_id')
                    ?: (int) data_get($request->session()->get('telegram_browser'), 'cid'),
                'is_active' => true,
                'last_seen_at' => now(),
            ]
        );
    }

    private function touch(Request $request, StudentDevice $device, bool $throttle = false): void
    {
        if ($throttle && $device->last_seen_at && $device->last_seen_at->gt(now()->subMinutes(5))) {
            return;
        }

        $device->forceFill([
            'ip_address' => $request->ip() ?: $device->ip_address,
            'last_seen_at' => now(),
        ])->save();
    }

    private function remember(Request $request, string $hash): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_HASH, $hash);
        }
    }

    private function logAttempt(Request $request, Student $student, string $hash, string $reason): void
    {
        DeviceLoginAttempt::query()->create([
            'student_id' => $student->id,
            'device_hash' => $hash !== '' ? $hash : null,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'telegram_chat_id' => (int) data_get($request->session()->get('telegram_mini'), 'chat_id')
                ?: (int) data_get($request->session()->get('telegram_browser'), 'cid')
                ?: null,
            'reason' => $reason,
        ]);
    }

    private function maybeAutoBlock(Request $request, Student $student): void
    {
        $distinct = (int) DeviceLoginAttempt::query()
            ->where('student_id', $student->id)
            ->where('reason', DeviceLoginAttempt::MISMATCH)
            ->where('created_at', '>=', now()->subDay())
            ->whereNotNull('device_hash')
            ->selectRaw('COUNT(DISTINCT device_hash) as c')
            ->value('c');

        if ($distinct < 3) {
            return;
        }

        $student->forceFill(['device_blocked_at' => now(), 'status' => false])->save();
        $this->logAttempt($request, $student, '', DeviceLoginAttempt::BLOCKED);

        Log::warning('Telegram device auto-block', [
            'student_id' => $student->id,
            'distinct_devices_24h' => $distinct,
        ]);

        $adminChat = (int) config('telegram.admin_chat_id', 0);
        if ($adminChat > 0) {
            try {
                app(TelegramClient::class)->sendMessage(
                    $adminChat,
                    'تنبيه أمني: أُوقف حساب الطالب #'.$student->id.' بعد 3 أجهزة مختلفة خلال 24 ساعة.'
                );
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return array{ok:bool, message:string, error_code:string, device:null}
     */
    private function deny(string $message, string $code): array
    {
        return ['ok' => false, 'message' => $message, 'error_code' => $code, 'device' => null];
    }

    private function guessType(string $ua): string
    {
        return preg_match('/Mobile|Android|iPhone|iPad/i', $ua) ? 'mobile' : 'desktop';
    }

    private function guessName(string $ua): string
    {
        $type = $this->guessType($ua) === 'mobile' ? 'هاتف' : 'حاسوب';

        return $type.' — '.$this->guessOs($ua);
    }

    private function guessBrowser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') && ! str_contains($ua, 'Chrome/') => 'Safari',
            str_contains($ua, 'Firefox/') => 'Firefox',
            default => 'Telegram',
        };
    }

    private function guessOs(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown',
        };
    }
}
