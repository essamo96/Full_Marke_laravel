<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceLoginAttempt extends Model
{
    public const MISMATCH = 'DEVICE_MISMATCH';

    public const BLOCKED = 'ACCOUNT_BLOCKED';

    public const MISSING = 'DEVICE_MISSING';

    protected $fillable = [
        'student_id',
        'device_hash',
        'ip_address',
        'user_agent',
        'telegram_chat_id',
        'reason',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
