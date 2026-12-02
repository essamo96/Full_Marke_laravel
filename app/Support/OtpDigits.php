<?php

namespace App\Support;

/**
 * Normalizes a pasted or typed email OTP so Eastern/Persian digits,
 * spaces, and Gmail's surrounding copy all collapse to a 6-digit ASCII code.
 */
final class OtpDigits
{
    public static function normalize(?string $value): string
    {
        $ascii = strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        if (preg_match('/\d{6}/', $ascii, $match)) {
            return $match[0];
        }

        return substr(preg_replace('/\D+/', '', $ascii) ?? '', 0, 6);
    }
}
