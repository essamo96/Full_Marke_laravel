<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * One source for the technical-support WhatsApp number.
 *
 * Admin value (Site settings → General options) wins; otherwise the
 * SUPPORT_WHATSAPP env / config('portal.support_whatsapp') default.
 */
class SupportContact
{
    public const SETTING_KEY = 'support_whatsapp';

    /** International number, digits only (e.g. 972592753338), or '' when unset. */
    public static function whatsappDigits(): string
    {
        $value = SiteSetting::option(self::SETTING_KEY) ?: config('portal.support_whatsapp');

        return self::normalize($value);
    }

    /** wa.me link, optionally with a prefilled message; null when no number is configured. */
    public static function whatsappUrl(?string $text = null): ?string
    {
        $digits = self::whatsappDigits();
        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.$digits.($text !== null && $text !== '' ? '?text='.rawurlencode($text) : '');
    }

    /** Human-readable form, e.g. "+972 59 275 3338". */
    public static function whatsappDisplay(): string
    {
        $digits = self::whatsappDigits();

        if (strlen($digits) === 12) {
            return '+'.substr($digits, 0, 3).' '.substr($digits, 3, 2).' '.substr($digits, 5, 3).' '.substr($digits, 8);
        }

        return $digits === '' ? '' : '+'.$digits;
    }

    public static function normalize(mixed $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        // "00972…" is the same number as "+972…".
        return str_starts_with($digits, '00') ? substr($digits, 2) : $digits;
    }
}
