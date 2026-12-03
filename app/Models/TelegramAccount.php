<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    public const STATE_IDLE = 'idle';

    public const STATE_AWAIT_IDENTIFIER = 'await_identifier';

    public const STATE_AWAIT_PASSWORD = 'await_password';

    protected $fillable = [
        'student_id',
        'telegram_chat_id',
        'telegram_user_id',
        'state',
        'temp_identifier',
        'linked_at',
        'last_seen_at',
    ];

    protected $casts = [
        'telegram_chat_id' => 'integer',
        'telegram_user_id' => 'integer',
        'linked_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isLinked(): bool
    {
        return $this->student_id !== null;
    }

    public function clearLoginState(): void
    {
        $this->forceFill([
            'state' => self::STATE_IDLE,
            'temp_identifier' => null,
        ])->save();
    }

    public function unlink(): void
    {
        $this->forceFill([
            'student_id' => null,
            'state' => self::STATE_IDLE,
            'temp_identifier' => null,
            'linked_at' => null,
        ])->save();
    }
}
