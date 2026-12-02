<?php

namespace App\Support;

/**
 * Stable codes for every student-facing 403 on resource/video routes.
 * Shown next to the Arabic message and stored on student_access_denials.
 */
final class StudentAccessError
{
    public const GATE_HIDDEN = 'E-GATE-01';
    public const GATE_UNGROUPED = 'E-GATE-02';
    public const GATE_AUDIENCE = 'E-GATE-03';
    public const GATE_EXCLUDED = 'E-GATE-04';
    public const GATE_UNPLACED = 'E-GATE-05';
    public const GATE_NOT_ENROLLED = 'E-GATE-06';

    public const DEV_UNKNOWN = 'E-DEV-01';
    public const DEV_NOT_ALLOWED = 'E-DEV-02';
    public const DEV_SESSION_MISMATCH = 'E-DEV-03';

    public const SES_CLOSED = 'E-SES-01';
    public const SES_EXPIRED = 'E-SES-02';

    public const REF_FOREIGN = 'E-REF-01';

    public const DL_FORBIDDEN = 'E-DL-01';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::GATE_HIDDEN => 'المحتوى غير ظاهر',
            self::GATE_UNGROUPED => 'بانتظار التوزيع على مجموعة',
            self::GATE_AUDIENCE => 'غير مشارك / موقوف عن المجموعة',
            self::GATE_EXCLUDED => 'الطالب مستثنى',
            self::GATE_UNPLACED => 'بلا مكان مفتوح',
            self::GATE_NOT_ENROLLED => 'غير مسجّل في المادة',
            self::DEV_UNKNOWN => 'الجهاز غير معرّف',
            self::DEV_NOT_ALLOWED => 'الجهاز غير مسموح',
            self::DEV_SESSION_MISMATCH => 'رابط التشغيل مربوط بجهاز آخر',
            self::SES_CLOSED => 'جلسة التشغيل مغلقة',
            self::SES_EXPIRED => 'انتهت صلاحية رابط التشغيل',
            self::REF_FOREIGN => 'Referer من نطاق آخر',
            self::DL_FORBIDDEN => 'التحميل غير مسموح',
        ];
    }
}
