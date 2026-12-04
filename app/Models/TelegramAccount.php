<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    public const STATE_IDLE = 'idle';

    public const STATE_AWAIT_IDENTIFIER = 'await_identifier';

    public const STATE_AWAIT_PASSWORD = 'await_password';

    public const STATE_AWAIT_LOGOUT_OTP = 'await_logout_otp';

    protected $fillable = [
        'student_id',
        'telegram_chat_id',
        'telegram_user_id',
        'tg_username',
        'tg_first_name',
        'tg_last_name',
        'tg_language_code',
        'profile_seen_at',
        'state',
        'temp_identifier',
        'linked_at',
        'last_seen_at',
        'security_score',
        'security_level',
        'security_reasons',
        'security_flagged_at',
        'security_reviewed_at',
        'security_reviewed_by',
    ];

    protected $casts = [
        'telegram_chat_id' => 'integer',
        'telegram_user_id' => 'integer',
        'linked_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'profile_seen_at' => 'datetime',
        'security_score' => 'integer',
        'security_reasons' => 'array',
        'security_flagged_at' => 'datetime',
        'security_reviewed_at' => 'datetime',
        'security_reviewed_by' => 'integer',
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
