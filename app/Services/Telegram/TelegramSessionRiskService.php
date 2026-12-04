<?php

namespace App\Services\Telegram;

use App\Models\TelegramAccount;
use App\Models\TelegramSessionLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * درجة اشتباه سلوكية لحساب تيليجرام: لا تحظر تلقائياً ولا تعتمد على كاش المتصفح.
 * الهاتف + الكمبيوتر على نفس الشبكة نشاط طبيعي؛ تعدد IP مع تبدّل عميل خلال دقائق يرفع الدرجة.
 */
class TelegramSessionRiskService
{
    public const LEVEL_LOW = 'low';

    public const LEVEL_MEDIUM = 'medium';

    public const LEVEL_HIGH = 'high';

    /**
     * @return array{score:int, level:string, reasons:list<string>}
     */
    public function evaluate(TelegramAccount $account): array
    {
        $telegramUserId = (int) $account->telegram_user_id;
        if ($telegramUserId < 1) {
            return $this->persist($account, 0, self::LEVEL_LOW, []);
        }

        $result = $this->score($telegramUserId);
        $this->persist($account, $result['score'], $result['level'], $result['reasons']);

        if ($result['level'] === self::LEVEL_HIGH) {
            $this->notifyAdminOnce($account, $result);
        }

        return $result;
    }

    /**
     * @return array{score:int, level:string, reasons:list<string>}
     */
    public function score(int $telegramUserId): array
    {
        $window = max(5, (int) config('telegram.risk_window_minutes', 20));
        $since = now()->subMinutes($window);
        $cacheKey = 'tg-risk-window:'.$telegramUserId.':'.$window;

        $snapshot = Cache::remember($cacheKey, 20, function () use ($telegramUserId, $since) {
            $logs = TelegramSessionLog::query()
                ->where('telegram_user_id', $telegramUserId)
                ->where('created_at', '>=', $since)
                ->orderBy('id')
                ->get(['source', 'ip_address', 'client_type', 'event_type', 'created_at']);

            $deviceLogs = $logs->where('source', '!=', TelegramSessionLog::SOURCE_WEBHOOK);

            return [
                'ips' => $deviceLogs->pluck('ip_address')->filter()->unique()->values()->all(),
                'clients' => $deviceLogs->pluck('client_type')->filter(fn ($t) => $t && $t !== TelegramClientClassifier::UNKNOWN)->unique()->values()->all(),
                'sensitive' => $deviceLogs
                    ->whereIn('event_type', [TelegramSessionLog::EVENT_EXAM, TelegramSessionLog::EVENT_MINI_APP])
                    ->values()
                    ->all(),
                'profile_changed' => $logs->contains('event_type', TelegramSessionLog::EVENT_PROFILE),
            ];
        });

        $score = 0;
        $reasons = [];
        $ipCount = count($snapshot['ips']);
        $clientCount = count($snapshot['clients']);

        if ($ipCount >= 3) {
            $score += 60;
            $reasons[] = 'ثلاثة عناوين شبكة مختلفة خلال النافذة القصيرة';
        } elseif ($ipCount === 2) {
            $score += 30;
            $reasons[] = 'نشاط من شبكتين مختلفتين خلال دقائق';
        }

        if ($clientCount >= 2 && $ipCount >= 2) {
            $score += 25;
            $reasons[] = 'تبديل سريع بين نوعي عميل على شبكات مختلفة';
        } elseif ($clientCount >= 2 && $ipCount <= 1) {
            $score += 5;
            $reasons[] = 'فتح الحساب من هاتف وحاسوب على نفس الشبكة (سلوك شائع)';
        }

        if ($snapshot['profile_changed'] && $ipCount >= 2) {
            $score += 20;
            $reasons[] = 'تغيّر بيانات حساب تيليجرام مقترن بنشاط شبكات متعددة';
        } elseif ($snapshot['profile_changed']) {
            $score += 8;
            $reasons[] = 'تغيّر اسم أو معرف تيليجرام مؤخراً';
        }

        if ($this->sensitiveBurst($snapshot['sensitive'])) {
            $score += 40;
            $reasons[] = 'إجراء حسّاس من سياقات متباينة بفارق زمني قصير';
        }

        $score = min(100, $score);
        $medium = (int) config('telegram.risk_medium', 30);
        $high = (int) config('telegram.risk_high', 60);
        $level = $score >= $high ? self::LEVEL_HIGH : ($score >= $medium ? self::LEVEL_MEDIUM : self::LEVEL_LOW);

        return ['score' => $score, 'level' => $level, 'reasons' => $reasons];
    }

    public function forgetWindow(int $telegramUserId): void
    {
        $window = max(5, (int) config('telegram.risk_window_minutes', 20));
        Cache::forget('tg-risk-window:'.$telegramUserId.':'.$window);
    }

    public function needsSensitiveChallenge(TelegramAccount $account): bool
    {
        return $account->security_level === self::LEVEL_HIGH
            && $account->security_reviewed_at === null;
    }

    /**
     * @param  array{score:int, level:string, reasons:list<string>}  $result
     */
    public function persist(TelegramAccount $account, int $score, string $level, array $reasons): array
    {
        DB::transaction(function () use ($account, $score, $level, $reasons) {
            $account->forceFill([
                'security_score' => $score,
                'security_level' => $level,
                'security_reasons' => $reasons,
                'security_flagged_at' => $level === self::LEVEL_HIGH
                    ? ($account->security_flagged_at ?? now())
                    : $account->security_flagged_at,
            ])->save();
        });

        return ['score' => $score, 'level' => $level, 'reasons' => $reasons];
    }

    public function markReviewed(TelegramAccount $account, ?int $adminId): void
    {
        DB::transaction(function () use ($account, $adminId) {
            $account->forceFill([
                'security_reviewed_at' => now(),
                'security_reviewed_by' => $adminId,
            ])->save();
        });
    }

    public function resetRisk(TelegramAccount $account, ?int $adminId): void
    {
        DB::transaction(function () use ($account, $adminId) {
            $account->forceFill([
                'security_score' => 0,
                'security_level' => self::LEVEL_LOW,
                'security_reasons' => [],
                'security_flagged_at' => null,
                'security_reviewed_at' => now(),
                'security_reviewed_by' => $adminId,
            ])->save();
        });

        if ($account->telegram_user_id) {
            $this->forgetWindow((int) $account->telegram_user_id);
        }
    }

    /**
     * @param  list<array<string, mixed>|TelegramSessionLog>  $events
     */
    private function sensitiveBurst(array $events): bool
    {
        $rows = collect($events)->map(function ($row) {
            $ip = is_array($row) ? ($row['ip_address'] ?? null) : $row->ip_address;
            $at = is_array($row) ? ($row['created_at'] ?? null) : $row->created_at;
            if (is_string($at)) {
                $at = \Illuminate\Support\Carbon::parse($at);
            }

            return ['ip' => $ip, 'at' => $at];
        })->filter(fn ($row) => $row['ip'] && $row['at']);

        foreach ($rows as $i => $a) {
            foreach ($rows as $j => $b) {
                if ($i >= $j) {
                    continue;
                }
                if ($a['ip'] === $b['ip']) {
                    continue;
                }
                $seconds = abs($a['at']->diffInSeconds($b['at']));
                if ($seconds <= 180) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{score:int, level:string, reasons:list<string>}  $result
     */
    private function notifyAdminOnce(TelegramAccount $account, array $result): void
    {
        $hours = max(1, (int) config('telegram.risk_notify_hours', 6));
        $lock = 'tg-risk-notify:'.$account->id;
        if (! Cache::add($lock, 1, now()->addHours($hours))) {
            return;
        }

        Log::warning('Telegram session risk high', [
            'telegram_account_id' => $account->id,
            'student_id' => $account->student_id,
            'telegram_user_id' => $account->telegram_user_id,
            'score' => $result['score'],
            'reasons' => $result['reasons'],
        ]);

        $adminChat = (int) config('telegram.admin_chat_id', 0);
        if ($adminChat < 1) {
            return;
        }

        $lines = [
            'تنبيه أمني: حساب تيليجرام يحتاج مراجعة.',
            'الطالب #'.($account->student_id ?: '—'),
            'telegram_user_id: '.$account->telegram_user_id,
            'الدرجة: '.$result['score'].' (مرتفع)',
            implode('، ', $result['reasons']),
        ];

        try {
            app(TelegramClient::class)->sendMessage($adminChat, implode("\n", $lines));
        } catch (Throwable) {
        }
    }
}
