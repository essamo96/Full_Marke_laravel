<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDeviceEvent extends Model
{
    public const OTP_REQUESTED = 'otp_requested';

    public const OTP_FAILED = 'otp_failed';

    public const OTP_ACCEPTED = 'otp_accepted';

    public const ACTIVATED = 'activated';

    public const REPLACED = 'replaced';

    public const REPLACEMENT_DENIED = 'replacement_denied';

    public const REPLACEMENT_RESET = 'replacement_reset';

    /** A browser whose cookie was cleared got its old slot back via a passkey (no replacement spent). */
    public const PASSKEY_RESTORED = 'passkey_restored';

    protected $fillable = [
        'student_id',
        'event',
        'ip',
        'user_agent',
        'device_id',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
