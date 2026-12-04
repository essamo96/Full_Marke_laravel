<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramDeviceService;
use Tests\TestCase;

class TelegramDeviceServiceTest extends TestCase
{
    public function test_fingerprint_is_hashed_with_sha256_and_never_kept_raw(): void
    {
        $raw = 'UA|1920x1080|Asia/Gaza|Win32|canvas-tail';
        $hash = app(TelegramDeviceService::class)->hash($raw);

        $this->assertSame(64, strlen($hash));
        $this->assertSame(hash('sha256', strtolower($raw)), $hash);
        $this->assertNotSame($raw, $hash);
    }
}
