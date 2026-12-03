<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramSettings;
use Illuminate\Http\Request;
use Tests\TestCase;

class TelegramSettingsTest extends TestCase
{
    public function test_merge_from_request_keeps_unrelated_keys_and_records_telegram_options(): void
    {
        $existing = [
            'student_device_lock' => true,
            'support_whatsapp' => '972592753338',
            'currency' => 'JOD',
        ];

        $request = Request::create('/', 'POST', [
            'telegram_video_open_mode' => 'choice',
            'telegram_protect_content' => '1',
        ]);

        $merged = TelegramSettings::mergeFromRequest($existing, $request);

        $this->assertTrue($merged['student_device_lock']);
        $this->assertSame('972592753338', $merged['support_whatsapp']);
        $this->assertSame('JOD', $merged['currency']);
        $this->assertSame('choice', $merged['telegram_video_open_mode']);
        $this->assertTrue($merged['telegram_protect_content']);
        $this->assertFalse($merged['telegram_allow_download']);
    }

    public function test_invalid_open_mode_falls_back_to_mini_app(): void
    {
        $merged = TelegramSettings::mergeFromRequest([], Request::create('/', 'POST', [
            'telegram_video_open_mode' => 'not-a-mode',
        ]));

        $this->assertSame(TelegramSettings::OPEN_MINI_APP, $merged['telegram_video_open_mode']);
    }
}
