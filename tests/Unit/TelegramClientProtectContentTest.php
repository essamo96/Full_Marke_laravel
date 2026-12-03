<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramClientProtectContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.bot_token' => '123:test-token',
            'telegram.protect_content' => true,
        ]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);
    }

    public function test_send_message_includes_protect_content_by_default(): void
    {
        app(TelegramClient::class)->sendMessage(1001, '<b>مرحباً</b>');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'sendMessage')
                && $request['protect_content'] === true
                && $request['parse_mode'] === 'HTML';
        });
    }

    public function test_send_message_can_override_protect_content(): void
    {
        app(TelegramClient::class)->sendMessage(1001, 'x', ['protect_content' => false]);

        Http::assertSent(fn ($request) => $request['protect_content'] === false);
    }

    public function test_send_video_passes_protect_content(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tgmp4');
        file_put_contents($path, 'fake-mp4');

        try {
            app(TelegramClient::class)->sendVideo(1001, $path, 'lesson.mp4', '<b>عنوان</b>');
        } finally {
            @unlink($path);
        }

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendVideo')) {
                return false;
            }

            $data = $request->data();
            $flag = $data['protect_content'] ?? null;
            $body = method_exists($request, 'body') ? (string) $request->body() : '';

            return $flag === 'true' || $flag === true || str_contains($body, 'protect_content');
        });
    }
}
