<?php

namespace App\Services\Telegram;

use App\Models\SubjectResource;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class TelegramSignedToken
{
    public const CODE_BYTES = 16;

    /**
     * @param  'player'|'attachment'|'browser'  $purpose
     */
    public function mint(int $studentId, int $chatId, SubjectResource $resource, string $purpose): string
    {
        $minutes = max(5, (int) config('telegram.player_ttl_minutes', 90));
        $payload = [
            'sid' => $studentId,
            'cid' => $chatId,
            'rid' => (int) $resource->id,
            'p' => $purpose,
            'exp' => now()->addMinutes($minutes)->timestamp,
        ];

        $code = bin2hex(random_bytes(self::CODE_BYTES));
        Cache::put($this->cacheKey($code), $payload, now()->addMinutes($minutes));

        return $code;
    }

    /**
     * Short cache codes (32 hex chars) plus legacy Crypt blobs still sitting in old chat messages.
     *
     * @return array{sid:int,cid:int,rid:int,p:string,exp:int}|null
     */
    public function parse(?string $token): ?array
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }

        $data = $this->fromCache($token) ?? $this->fromCrypt($token);
        if (! is_array($data)) {
            return null;
        }

        $sid = (int) ($data['sid'] ?? 0);
        $cid = (int) ($data['cid'] ?? 0);
        $rid = (int) ($data['rid'] ?? 0);
        $purpose = (string) ($data['p'] ?? '');
        $exp = (int) ($data['exp'] ?? 0);

        if ($sid < 1 || $cid < 1 || $rid < 1 || $exp < now()->timestamp) {
            return null;
        }

        if (! in_array($purpose, ['player', 'attachment', 'browser'], true)) {
            return null;
        }

        return [
            'sid' => $sid,
            'cid' => $cid,
            'rid' => $rid,
            'p' => $purpose,
            'exp' => $exp,
        ];
    }

    public function fromRequest(Request $request): ?array
    {
        return $this->parse($this->rawFromRequest($request));
    }

    public function rawFromRequest(Request $request): string
    {
        $fromQuery = trim((string) $request->query('t'));
        if ($fromQuery !== '') {
            return $fromQuery;
        }

        return trim((string) $request->route('code'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromCache(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        $data = Cache::get($this->cacheKey($token));

        return is_array($data) ? $data : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fromCrypt(string $token): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function cacheKey(string $code): string
    {
        return 'tg:tok:'.$code;
    }
}
