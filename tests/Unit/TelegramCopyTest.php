<?php

namespace Tests\Unit;

use App\Models\Announcement;
use App\Services\Telegram\TelegramCopy;
use Tests\TestCase;

class TelegramCopyTest extends TestCase
{
    public function test_welcome_includes_stored_policies_with_system_icons_and_login_instructions(): void
    {
        $policies = collect([
            new Announcement([
                'title_ar' => 'الأكاديمية غير مسؤولة عن ضعف الإنترنت أو مشاكل الشبكة لدى جهة الطالب.',
                'body_ar' => 'ضعف الاتصال من جهة الطالب لا يُعوَّض.',
                'icon' => 'fa-wifi',
                'tone' => 'info',
            ]),
            new Announcement([
                'title_ar' => 'عند التسجيل لا يحق للطالب استرجاع المبلغ المستلم.',
                'body_ar' => 'جميع الرسوم غير قابلة للاسترداد.',
                'icon' => 'fa-ban',
                'tone' => 'danger',
            ]),
            new Announcement([
                'title_ar' => 'يترتب على الانسحاب خصم 50% من المبلغ.',
                'body_ar' => 'ولا يحق الانسحاب بعد الأسبوع الأول.',
                'icon' => 'fa-scale-balanced',
                'tone' => 'warning',
            ]),
        ]);

        $text = TelegramCopy::welcome($policies);

        $this->assertStringContainsString('أهلاً بك في بوت الأكاديمية التعليمي', $text);
        $this->assertStringContainsString('سياسة الاستخدام والتسجيل', $text);
        $this->assertStringContainsString('🌐', $text);
        $this->assertStringContainsString('🚫', $text);
        $this->assertStringContainsString('⚖️', $text);
        $this->assertStringContainsString('ضعف الإنترنت', $text);
        $this->assertStringContainsString('استرجاع المبلغ', $text);
        $this->assertStringContainsString('خصم 50%', $text);
        $this->assertStringContainsString('موافقتك على الشروط', $text);
        $this->assertStringContainsString('البريد الإلكتروني', $text);
        $this->assertStringContainsString('الرقم الوطني', $text);
        $this->assertLessThan(4096, mb_strlen($text));
    }

    public function test_password_prompt_repeats_the_welcome_policies(): void
    {
        $policies = Announcement::defaultPolicies();
        $text = TelegramCopy::askPassword($policies);

        $this->assertStringContainsString(TelegramCopy::welcomePolicies($policies), $text);
        $this->assertStringContainsString('تأكيد الهوية', $text);
        $this->assertStringContainsString('كلمة المرور', $text);
        $this->assertStringContainsString('تُحذف رسالة كلمة المرور', $text);
        $this->assertLessThan(4096, mb_strlen($text));
    }

    public function test_unknown_icon_falls_back_to_tone_emoji(): void
    {
        $item = new Announcement(['icon' => 'fa-not-a-real-icon', 'tone' => 'danger', 'title_ar' => 'خطر']);

        $this->assertSame('❗', TelegramCopy::emojiFor($item));
    }
}
