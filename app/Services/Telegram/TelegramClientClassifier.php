<?php

namespace App\Services\Telegram;

/**
 * يستنتج نوع عميل تيليجرام من platform الخاصة بـ Mini App أو من User-Agent.
 * لا يستخدم بصمة متصفح ولا localStorage.
 */
class TelegramClientClassifier
{
    public const MOBILE = 'mobile_app';

    public const DESKTOP = 'desktop_app';

    public const WEB = 'web_browser';

    public const UNKNOWN = 'unknown';

    public function classify(?string $platform, ?string $userAgent): string
    {
        $fromPlatform = $this->fromPlatform($platform);
        if ($fromPlatform !== self::UNKNOWN) {
            return $fromPlatform;
        }

        return $this->fromUserAgent($userAgent);
    }

    public function fromPlatform(?string $platform): string
    {
        $p = strtolower(trim((string) $platform));

        return match (true) {
            in_array($p, ['android', 'ios', 'android_x', 'iphone', 'ipad'], true) => self::MOBILE,
            in_array($p, ['macos', 'tdesktop', 'unigram', 'linux', 'windows'], true) => self::DESKTOP,
            in_array($p, ['weba', 'webk', 'web', 'webz'], true) => self::WEB,
            default => self::UNKNOWN,
        };
    }

    public function fromUserAgent(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        if ($ua === '') {
            return self::UNKNOWN;
        }

        $mobile = (bool) preg_match('/Android|iPhone|iPad|Mobile/i', $ua);
        $telegram = str_contains($ua, 'Telegram');

        if ($telegram && $mobile) {
            return self::MOBILE;
        }
        if ($telegram && ! $mobile) {
            return self::DESKTOP;
        }
        if ($mobile) {
            return self::WEB;
        }
        if (preg_match('/Mozilla|Chrome|Safari|Firefox|Edg\//i', $ua)) {
            return self::WEB;
        }

        return self::UNKNOWN;
    }
}
