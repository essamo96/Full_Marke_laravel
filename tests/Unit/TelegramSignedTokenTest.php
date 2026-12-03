<?php

namespace Tests\Unit;

use App\Models\SubjectResource;
use App\Services\Telegram\TelegramSignedToken;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class TelegramSignedTokenTest extends TestCase
{
    public function test_token_round_trips_and_rejects_tampering_or_expiry(): void
    {
        $resource = new SubjectResource;
        $resource->id = 42;

        $tokens = app(TelegramSignedToken::class);
        $token = $tokens->mint(7, 1001, $resource, 'player');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);

        $parsed = $tokens->parse($token);
        $this->assertSame(7, $parsed['sid']);
        $this->assertSame(1001, $parsed['cid']);
        $this->assertSame(42, $parsed['rid']);
        $this->assertSame('player', $parsed['p']);

        $this->assertNull($tokens->parse('not-a-token'));
        $this->assertNull($tokens->parse($token.'x'));

        $this->travel(2)->hours();
        $this->assertNull($tokens->parse($token));
    }

    public function test_legacy_crypt_tokens_still_parse(): void
    {
        $legacy = Crypt::encryptString(json_encode([
            'sid' => 7,
            'cid' => 1001,
            'rid' => 42,
            'p' => 'player',
            'exp' => now()->addHour()->timestamp,
        ]));

        $parsed = app(TelegramSignedToken::class)->parse($legacy);
        $this->assertSame(7, $parsed['sid']);
        $this->assertSame(42, $parsed['rid']);
        $this->assertSame('player', $parsed['p']);
    }

    public function test_browser_purpose_round_trips(): void
    {
        $resource = new SubjectResource;
        $resource->id = 7;

        $token = app(TelegramSignedToken::class)->mint(3, 88, $resource, 'browser');
        $parsed = app(TelegramSignedToken::class)->parse($token);

        $this->assertSame('browser', $parsed['p']);
        $this->assertSame(3, $parsed['sid']);
        $this->assertSame(88, $parsed['cid']);
    }
}
