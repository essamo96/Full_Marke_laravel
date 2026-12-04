<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramClientClassifier;
use Tests\TestCase;

class TelegramClientClassifierTest extends TestCase
{
    public function test_platform_and_user_agent_map_to_client_types(): void
    {
        $c = app(TelegramClientClassifier::class);
        $this->assertSame(TelegramClientClassifier::MOBILE, $c->classify('android', null));
        $this->assertSame(TelegramClientClassifier::DESKTOP, $c->classify('tdesktop', null));
        $this->assertSame(TelegramClientClassifier::WEB, $c->classify('weba', null));
        $this->assertSame(TelegramClientClassifier::MOBILE, $c->classify(null, 'Telegram Android'));
        $this->assertSame(TelegramClientClassifier::WEB, $c->classify(null, 'Mozilla/5.0 Chrome/120'));
        $this->assertSame(TelegramClientClassifier::UNKNOWN, $c->classify(null, null));
    }
}
