<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramInitData;
use Tests\TestCase;

class TelegramInitDataTest extends TestCase
{
    public function test_valid_init_data_round_trips_and_rejects_tampering(): void
    {
        config(['telegram.bot_token' => '123:test-token']);
        $service = app(TelegramInitData::class);
        $raw = $service->mintForTests([
            'id' => 77,
            'first_name' => 'Ali',
            'username' => 'ali',
            'language_code' => 'ar',
        ]);

        $parsed = $service->parse($raw);
        $this->assertSame(77, $parsed['user']['id']);
        $this->assertSame('ali', $parsed['user']['username']);

        $this->assertNull($service->parse($raw.'x'));
        $this->assertNull($service->parse(''));
    }
}
