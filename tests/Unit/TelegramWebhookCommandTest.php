<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramWebhookCommandTest extends TestCase
{
    public function test_sync_refuses_to_run_without_a_bot_token(): void
    {
        config(['telegram.bot_token' => '', 'telegram.webhook_secret' => 'secret']);

        $this->artisan('telegram:webhook:sync')
            ->expectsOutputToContain('TELEGRAM_BOT_TOKEN')
            ->assertFailed();
    }

    public function test_sync_registers_the_https_webhook_with_the_secret(): void
    {
        config([
            'telegram.bot_token' => '123:abc',
            'telegram.webhook_secret' => 'hook-secret',
            'app.url' => 'https://fullmarkacademy.com',
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200),
        ]);

        $this->artisan('telegram:webhook:sync')
            ->expectsOutputToContain('https://fullmarkacademy.com/api/telegram/webhook')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'setWebhook')
                && $request['url'] === 'https://fullmarkacademy.com/api/telegram/webhook'
                && $request['secret_token'] === 'hook-secret';
        });
    }
}
