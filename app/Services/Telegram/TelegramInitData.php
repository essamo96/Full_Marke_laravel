<?php

namespace App\Services\Telegram;

/**
 * يتحقق من توقيع Telegram WebApp initData (HMAC-SHA256) دون الاعتماد على الكاش.
 *
 * @phpstan-type InitUser array{id:int, username:?string, first_name:?string, last_name:?string, language_code:?string}
 */
class TelegramInitData
{
    /**
     * @return array{user: InitUser, auth_date: int}|null
     */
    public function parse(string $initData): ?array
    {
        $initData = trim($initData);
        if ($initData === '') {
            return null;
        }

        $pairs = $this->pairs($initData);
        $hash = (string) ($pairs['hash'] ?? '');
        if ($hash === '' || ! $this->hashIsValid($pairs, $hash)) {
            return null;
        }

        $authDate = (int) ($pairs['auth_date'] ?? 0);
        $maxAge = max(60, (int) config('telegram.init_data_max_age', 86400));
        if ($authDate < 1 || $authDate < now()->subSeconds($maxAge)->timestamp) {
            return null;
        }

        $user = json_decode((string) ($pairs['user'] ?? ''), true);
        if (! is_array($user) || (int) ($user['id'] ?? 0) < 1) {
            return null;
        }

        return [
            'user' => [
                'id' => (int) $user['id'],
                'username' => isset($user['username']) ? (string) $user['username'] : null,
                'first_name' => isset($user['first_name']) ? (string) $user['first_name'] : null,
                'last_name' => isset($user['last_name']) ? (string) $user['last_name'] : null,
                'language_code' => isset($user['language_code']) ? (string) $user['language_code'] : null,
            ],
            'auth_date' => $authDate,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function pairs(string $initData): array
    {
        $out = [];
        foreach (explode('&', $initData) as $part) {
            if ($part === '') {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $out[urldecode($key)] = urldecode($value);
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $pairs
     */
    public function hashIsValid(array $pairs, string $hash): bool
    {
        unset($pairs['hash']);
        ksort($pairs);
        $check = [];
        foreach ($pairs as $key => $value) {
            $check[] = $key.'='.$value;
        }

        $secret = hash_hmac('sha256', (string) config('telegram.bot_token'), 'WebAppData', true);
        $calculated = hash_hmac('sha256', implode("\n", $check), $secret);

        return hash_equals($calculated, strtolower($hash));
    }

    /**
     * @param  array<string, mixed>  $user
     */
    public function mintForTests(array $user, ?int $authDate = null): string
    {
        $pairs = [
            'auth_date' => (string) ($authDate ?? now()->timestamp),
            'query_id' => 'test-query',
            'user' => json_encode($user, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        ksort($pairs);
        $check = [];
        foreach ($pairs as $key => $value) {
            $check[] = $key.'='.$value;
        }
        $secret = hash_hmac('sha256', (string) config('telegram.bot_token'), 'WebAppData', true);
        $pairs['hash'] = hash_hmac('sha256', implode("\n", $check), $secret);

        $query = [];
        foreach ($pairs as $key => $value) {
            $query[] = rawurlencode($key).'='.rawurlencode((string) $value);
        }

        return implode('&', $query);
    }
}
