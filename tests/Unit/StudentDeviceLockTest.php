<?php

namespace Tests\Unit;

use App\Support\StudentDeviceLock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentDeviceLockTest extends TestCase
{
    public function test_normalize_accepts_uuid_and_short_legacy_tokens(): void
    {
        $uuid = (string) Str::uuid();
        $this->assertSame($uuid, StudentDeviceLock::normalize($uuid));
        $this->assertSame('old-device', StudentDeviceLock::normalize('old-device'));
        $this->assertSame('dev-1', StudentDeviceLock::normalize('dev-1'));
        $this->assertTrue(StudentDeviceLock::isValid('known-device'));
    }

    public function test_normalize_decrypts_legacy_encrypt_cookies_payload(): void
    {
        $uuid = (string) Str::uuid();
        $payload = Crypt::encryptString($uuid);

        $this->assertFalse(StudentDeviceLock::isValid($payload));
        $this->assertSame($uuid, StudentDeviceLock::normalize($payload));
    }

    public function test_normalize_drops_undecryptable_blobs(): void
    {
        $this->assertSame('', StudentDeviceLock::normalize('eyJ'.str_repeat('A', 400)));
        $this->assertSame(['dev-1'], StudentDeviceLock::sanitizeIds(['eyJ'.str_repeat('B', 300), 'dev-1']));
        $this->assertSame(['dev-1'], StudentDeviceLock::sanitizeIds(['dev-1', 'eyJ'.str_repeat('C', 300)]));
    }
}
