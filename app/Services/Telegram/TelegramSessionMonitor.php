<?php

namespace App\Services\Telegram;

use App\Models\Student;
use App\Models\TelegramAccount;
use App\Models\TelegramSessionLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * يلتقط هوية تيليجرام وسلوك الجلسة من الويبهوك ومن Mini App.
 * الهوية = telegram_user_id في قاعدة البيانات، لا البصمة ولا localStorage.
 */
class TelegramSessionMonitor
{
    public function __construct(
        private readonly TelegramClientClassifier $clients,
        private readonly TelegramSessionRiskService $risk,
        private readonly TelegramInitData $initData,
    ) {}

    /**
     * @param  array<string, mixed>  $from
     */
    public function observeWebhook(TelegramAccount $account, array $from, string $command, Request $request): void
    {
        $profile = $this->profileFromTelegram($from);
        $this->syncProfile($account, $profile, $request, TelegramSessionLog::SOURCE_WEBHOOK);

        $event = str_starts_with($command, '/') ? TelegramSessionLog::EVENT_BOT : TelegramSessionLog::EVENT_BOT;
        $this->log(
            $account,
            $event,
            TelegramSessionLog::SOURCE_WEBHOOK,
            TelegramClientClassifier::UNKNOWN,
            $request,
            ['command' => mb_substr($command, 0, 64)],
            throttleSeconds: 120,
        );

        $this->risk->evaluate($account->fresh() ?? $account);
    }

    /**
     * @return array{ok:bool, risk_level:string, error_code:?string}
     */
    public function observeMiniApp(Request $request, Student $student, TelegramAccount $account): array
    {
        $parsed = $this->initData->parse((string) $request->input('init_data', ''));
        $platform = (string) $request->input('platform', '');
        $client = $this->clients->classify($platform, $request->userAgent());

        if ($parsed) {
            $incomingId = (int) $parsed['user']['id'];
            $this->syncProfile($account, $parsed['user'], $request, TelegramSessionLog::SOURCE_MINI_APP);

            $bound = (int) ($account->telegram_user_id ?: $student->telegram_user_id);
            if ($bound > 0 && $incomingId !== $bound) {
                $this->log(
                    $account,
                    TelegramSessionLog::EVENT_SUSPICIOUS,
                    TelegramSessionLog::SOURCE_MINI_APP,
                    $client,
                    $request,
                    ['expected_telegram_user_id' => $bound, 'init_telegram_user_id' => $incomingId],
                    throttleSeconds: 0,
                );
            }
        }

        $this->log(
            $account,
            TelegramSessionLog::EVENT_MINI_APP,
            TelegramSessionLog::SOURCE_MINI_APP,
            $client,
            $request,
            ['platform' => $platform !== '' ? $platform : null],
            throttleSeconds: 180,
        );

        $result = $this->risk->evaluate($account->fresh() ?? $account);

        return [
            'ok' => true,
            'risk_level' => $result['level'],
            'error_code' => null,
        ];
    }

    public function observeExamStart(Student $student, Request $request): void
    {
        if (! $student->telegram_user_id) {
            return;
        }

        $account = TelegramAccount::query()
            ->where('student_id', $student->id)
            ->where('telegram_user_id', $student->telegram_user_id)
            ->first();
        if (! $account) {
            return;
        }

        $this->log(
            $account,
            TelegramSessionLog::EVENT_EXAM,
            TelegramSessionLog::SOURCE_EXAM,
            $this->clients->classify(null, $request->userAgent()),
            $request,
            [],
            throttleSeconds: 0,
        );
        $this->risk->evaluate($account->fresh() ?? $account);
    }

    /**
     * @param  array{id?:int, username:?string, first_name:?string, last_name:?string, language_code:?string}  $profile
     */
    public function syncProfile(TelegramAccount $account, array $profile, Request $request, string $source): void
    {
        $username = $this->norm($profile['username'] ?? null);
        $first = $this->norm($profile['first_name'] ?? null);
        $last = $this->norm($profile['last_name'] ?? null);
        $lang = $this->norm($profile['language_code'] ?? null);
        $incomingId = (int) ($profile['id'] ?? 0);

        if ($incomingId > 0 && ! $account->telegram_user_id) {
            $account->forceFill(['telegram_user_id' => $incomingId])->save();
        }

        $changed = [];
        if ($account->tg_username !== null && $username !== null && $account->tg_username !== $username) {
            $changed['username'] = [$account->tg_username, $username];
        }
        if ($account->tg_first_name !== null && $first !== null && $account->tg_first_name !== $first) {
            $changed['first_name'] = [$account->tg_first_name, $first];
        }
        if ($account->tg_last_name !== null && $last !== null && $account->tg_last_name !== $last) {
            $changed['last_name'] = [$account->tg_last_name, $last];
        }
        if ($account->tg_language_code !== null && $lang !== null && $account->tg_language_code !== $lang) {
            $changed['language_code'] = [$account->tg_language_code, $lang];
        }

        $account->forceFill([
            'tg_username' => $username ?? $account->tg_username,
            'tg_first_name' => $first ?? $account->tg_first_name,
            'tg_last_name' => $last ?? $account->tg_last_name,
            'tg_language_code' => $lang ?? $account->tg_language_code,
            'profile_seen_at' => now(),
        ])->save();

        if ($changed === []) {
            return;
        }

        $this->log(
            $account,
            TelegramSessionLog::EVENT_PROFILE,
            $source,
            $source === TelegramSessionLog::SOURCE_WEBHOOK
                ? TelegramClientClassifier::UNKNOWN
                : $this->clients->classify((string) $request->input('platform'), $request->userAgent()),
            $request,
            ['changed' => $changed],
            throttleSeconds: 0,
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(
        TelegramAccount $account,
        string $event,
        string $source,
        string $clientType,
        Request $request,
        array $meta,
        int $throttleSeconds,
    ): ?TelegramSessionLog {
        $telegramUserId = (int) $account->telegram_user_id;
        if ($telegramUserId < 1) {
            return null;
        }

        $ip = $this->clientIp($request);
        if ($throttleSeconds > 0 && $this->shouldThrottle($telegramUserId, $event, $source, $clientType, $ip, $throttleSeconds)) {
            return null;
        }

        $this->risk->forgetWindow($telegramUserId);

        return TelegramSessionLog::query()->create([
            'student_id' => $account->student_id,
            'telegram_user_id' => $telegramUserId,
            'event_type' => $event,
            'client_type' => $clientType,
            'source' => $source,
            'ip_address' => $ip,
            'user_agent' => substr((string) $request->userAgent(), 0, 255) ?: null,
            'meta' => $meta !== [] ? $meta : null,
        ]);
    }

    public function clientIp(Request $request): ?string
    {
        $cf = trim((string) $request->header('CF-Connecting-IP', ''));
        if ($cf !== '') {
            return substr($cf, 0, 45);
        }

        $forwarded = trim((string) $request->header('X-Forwarded-For', ''));
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if ($first !== '') {
                return substr($first, 0, 45);
            }
        }

        $ip = $request->ip();

        return $ip ? substr($ip, 0, 45) : null;
    }

    /**
     * @param  array<string, mixed>  $from
     * @return array{id:int, username:?string, first_name:?string, last_name:?string, language_code:?string}
     */
    private function profileFromTelegram(array $from): array
    {
        return [
            'id' => (int) ($from['id'] ?? 0),
            'username' => isset($from['username']) ? (string) $from['username'] : null,
            'first_name' => isset($from['first_name']) ? (string) $from['first_name'] : null,
            'last_name' => isset($from['last_name']) ? (string) $from['last_name'] : null,
            'language_code' => isset($from['language_code']) ? (string) $from['language_code'] : null,
        ];
    }

    private function shouldThrottle(int $telegramUserId, string $event, string $source, string $client, ?string $ip, int $seconds): bool
    {
        $key = 'tg-sess-log:'.$telegramUserId.':'.$event;
        $fingerprint = $source.'|'.$client.'|'.($ip ?: '');
        $previous = Cache::get($key);
        if (is_string($previous) && $previous === $fingerprint) {
            return true;
        }
        Cache::put($key, $fingerprint, $seconds);

        return false;
    }

    private function norm(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, 128);
    }
}
