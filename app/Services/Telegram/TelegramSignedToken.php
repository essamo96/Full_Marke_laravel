<?php

namespace App\Services\Telegram;

use App\Models\SubjectResource;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class TelegramSignedToken
{
    /**
     * @param  'player'|'attachment'|'browser'  $purpose
     */
    public function mint(int $studentId, int $chatId, SubjectResource $resource, string $purpose): string
    {
        $minutes = max(5, (int) config('telegram.player_ttl_minutes', 90));

        return Crypt::encryptString(json_encode([
            'sid' => $studentId,
            'cid' => $chatId,
            'rid' => (int) $resource->id,
            'p' => $purpose,
            'exp' => now()->addMinutes($minutes)->timestamp,
        ]));
    }

    /**
     * @return array{sid:int,cid:int,rid:int,p:string,exp:int}|null
     */
    public function parse(?string $token): ?array
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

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
}
