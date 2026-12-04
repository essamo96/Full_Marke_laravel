<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramSessionLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const EVENT_BOT = 'bot_command';

    public const EVENT_MINI_APP = 'mini_app_open';

    public const EVENT_EXAM = 'exam_start';

    public const EVENT_PROFILE = 'profile_changed';

    public const EVENT_SUSPICIOUS = 'suspicious_activity';

    public const SOURCE_WEBHOOK = 'webhook';

    public const SOURCE_MINI_APP = 'mini_app';

    public const SOURCE_EXAM = 'exam';

    protected $fillable = [
        'student_id',
        'telegram_user_id',
        'event_type',
        'client_type',
        'source',
        'ip_address',
        'user_agent',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'telegram_user_id' => 'integer',
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function prunable(): Builder
    {
        $days = max(7, (int) config('telegram.session_log_days', 45));

        return static::query()->where('created_at', '<=', now()->subDays($days));
    }
}
