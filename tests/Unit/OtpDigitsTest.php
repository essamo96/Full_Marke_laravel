<?php

namespace Tests\Unit;

use App\Support\OtpDigits;
use PHPUnit\Framework\TestCase;

class OtpDigitsTest extends TestCase
{
    public function test_ascii_code_passes_through(): void
    {
        $this->assertSame('847291', OtpDigits::normalize('847291'));
    }

    public function test_eastern_arabic_digits_become_ascii(): void
    {
        $this->assertSame('847291', OtpDigits::normalize('٨٤٧٢٩١'));
    }

    public function test_persian_digits_become_ascii(): void
    {
        $this->assertSame('847291', OtpDigits::normalize('۸۴۷۲۹۱'));
    }

    public function test_gmail_copy_picks_the_six_digit_group(): void
    {
        $blob = "رمز التحقق من بريدك الإلكتروني:\n\n847291\n\nصالح لمدة عشر دقائق.";

        $this->assertSame('847291', OtpDigits::normalize($blob));
    }

    public function test_spaces_and_dashes_are_stripped(): void
    {
        $this->assertSame('847291', OtpDigits::normalize('84 72-91'));
    }
}
