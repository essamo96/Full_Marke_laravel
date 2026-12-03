<?php

namespace App\Services\Telegram;

use App\Models\SiteSetting;
use Illuminate\Http\Request;

class TelegramSettings
{
    public const OPEN_MINI_APP = 'mini_app';

    public const OPEN_EXTERNAL = 'external_browser';

    public const OPEN_CHAT = 'chat';

    public const OPEN_CHOICE = 'choice';

    public const MODES = [
        self::OPEN_MINI_APP,
        self::OPEN_EXTERNAL,
        self::OPEN_CHAT,
        self::OPEN_CHOICE,
    ];

    public function videoOpenMode(): string
    {
        $mode = (string) SiteSetting::option(
            'telegram_video_open_mode',
            config('telegram.video_open_mode', self::OPEN_MINI_APP)
        );

        return in_array($mode, self::MODES, true) ? $mode : self::OPEN_MINI_APP;
    }

    public function protectContent(): bool
    {
        return self::boolOption(
            'telegram_protect_content',
            (bool) config('telegram.protect_content', true)
        );
    }

    public function allowDownload(): bool
    {
        return self::boolOption(
            'telegram_allow_download',
            (bool) config('telegram.allow_download', false)
        );
    }

    /**
     * Keys this form owns. Merge into existing options so device_lock and
     * unrelated keys survive a site-settings save.
     *
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public static function mergeFromRequest(array $existing, Request $request): array
    {
        $mode = (string) $request->input('telegram_video_open_mode', self::OPEN_MINI_APP);
        if (! in_array($mode, self::MODES, true)) {
            $mode = self::OPEN_MINI_APP;
        }

        return array_merge($existing, [
            'telegram_video_open_mode' => $mode,
            'telegram_protect_content' => $request->boolean('telegram_protect_content'),
            'telegram_allow_download' => $request->boolean('telegram_allow_download'),
        ]);
    }

    private static function boolOption(string $key, bool $default): bool
    {
        $value = SiteSetting::option($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
