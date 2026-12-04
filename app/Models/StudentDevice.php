<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDevice extends Model
{
    protected $fillable = [
        'student_id',
        'device_hash',
        'device_name',
        'device_type',
        'browser',
        'os',
        'ip_address',
        'telegram_chat_id',
        'is_active',
        'last_seen_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_seen_at' => 'datetime',
        'telegram_chat_id' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return array{name:?string,type:?string,last_seen:?string}
     */
    public function publicSummary(): array
    {
        return [
            'name' => $this->device_name,
            'type' => $this->device_type,
            'last_seen' => $this->last_seen_at?->toIso8601String(),
        ];
    }
}
