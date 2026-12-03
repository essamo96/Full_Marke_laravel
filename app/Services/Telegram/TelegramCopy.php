<?php

namespace App\Services\Telegram;

use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use Illuminate\Support\Collection;

class TelegramCopy
{
    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function welcome(): string
    {
        return implode("\n", [
            '<b>أكاديمية العلامة الكاملة</b>',
            '',
            'مرحباً بك في بوابة الطالب عبر تيليجرام.',
            '',
            'للتحقّق من حسابك أرسل <b>واحدة</b> من البيانات التالية في رسالة واحدة:',
            '• البريد الإلكتروني',
            '• رقم الهاتف',
            '• الرقم الوطني',
            '',
            '<i>بعد التحقّق سيُطلب منك كلمة المرور.</i>',
        ]);
    }

    public static function askPassword(): string
    {
        return implode("\n", [
            '<b>تأكيد الهوية</b>',
            '',
            'تم العثور على حسابك.',
            'أرسل <b>كلمة المرور</b> الآن في رسالة واحدة.',
            '',
            '<i>لحمايتك: تُحذف رسالة كلمة المرور فوراً من هذه المحادثة ولا تُحفظ لدى البوت.</i>',
        ]);
    }

    public static function identifierNotFound(): string
    {
        return implode("\n", [
            '<b>تعذّر العثور على الحساب</b>',
            '',
            'لا يوجد طالب بهذه البيانات.',
            'أعد إرسال البريد الإلكتروني أو رقم الهاتف أو الرقم الوطني المسجّل.',
        ]);
    }

    public static function badCredentials(): string
    {
        return implode("\n", [
            '<b>بيانات الدخول غير صحيحة</b>',
            '',
            'كلمة المرور لا تطابق الحساب.',
            'أرسل البريد أو رقم الهاتف من جديد ثم كلمة المرور.',
        ]);
    }

    public static function tooManyAttempts(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return implode("\n", [
            '<b>محاولات كثيرة</b>',
            '',
            'انتظر '.$minutes.' دقيقة ثم أعد المحاولة عبر /start.',
        ]);
    }

    public static function startLoginHint(): string
    {
        return "ابدأ بتسجيل الدخول عبر الأمر:\n<b>/start</b>";
    }

    public static function linkedOtherChat(): string
    {
        return implode("\n", [
            '<b>تم فك الربط</b>',
            '',
            'سُجّل الدخول إلى هذا الحساب من محادثة أخرى.',
        ]);
    }

    public static function loggedOut(): string
    {
        return implode("\n", [
            '<b>تم تسجيل الخروج</b>',
            '',
            'أرسل /start لتسجيل الدخول مرة أخرى.',
        ]);
    }

    public static function linkedHello(Student $student): string
    {
        $name = self::e((string) ($student->full_name_ar ?: $student->full_name_en ?: 'طالب'));

        return implode("\n", [
            '<b>تم الربط بنجاح</b>',
            '',
            'مرحباً، '.$name.'.',
        ]);
    }

    public static function returningHello(Student $student): string
    {
        $name = self::e((string) ($student->full_name_ar ?: $student->full_name_en ?: 'طالب'));

        return 'مرحباً بعودتك، <b>'.$name.'</b>.';
    }

    /**
     * @param  Collection<int, Group>  $groups
     */
    public static function groups(Student $student, Collection $groups, int $page, int $pages): string
    {
        $name = self::e((string) ($student->full_name_ar ?: $student->full_name_en ?: 'طالب'));
        $lines = [
            '<b>مجموعاتك الدراسية</b>',
            $name,
            '',
        ];

        foreach ($groups->values() as $i => $group) {
            $n = (($page - 1) * TelegramKeyboard::PAGE_SIZE) + $i + 1;
            $subjectModel = $group->relationLoaded('subject') ? $group->subject : null;
            $subject = $subjectModel?->name_ar ?: $subjectModel?->name_en;
            $title = self::e(trim($group->name.($subject ? ' — '.$subject : '')));
            $lines[] = $n.'. <b>'.$title.'</b>';
        }

        $lines[] = '';
        $lines[] = $pages > 1
            ? 'الصفحة '.$page.' من '.$pages.' — اختر المجموعة من الأزرار.'
            : 'اختر المجموعة من الأزرار بالأسفل.';

        return implode("\n", $lines);
    }

    public static function noGroups(): string
    {
        return implode("\n", [
            '<b>لا توجد مجموعات</b>',
            '',
            'لا توجد مجموعات مفعّلة مرتبطة بحسابك حالياً.',
        ]);
    }

    /**
     * @param  Collection<int, EducationalUnit>  $units
     */
    public static function units(Group $group, Collection $units, int $page, int $pages): string
    {
        $lines = [
            '<b>وحدات المجموعة</b>',
            self::e($group->name),
            '',
        ];

        foreach ($units->values() as $i => $unit) {
            $n = (($page - 1) * TelegramKeyboard::PAGE_SIZE) + $i + 1;
            $lines[] = $n.'. <b>'.self::e($unit->name).'</b>';
        }

        if ($units->isEmpty()) {
            $lines[] = 'لا توجد وحدات أو مرفقات ظاهرة في هذه المجموعة حالياً.';
        } else {
            $lines[] = '';
            $lines[] = $pages > 1
                ? 'الصفحة '.$page.' من '.$pages.' — اختر الوحدة من الأزرار.'
                : 'اختر الوحدة من الأزرار بالأسفل.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, array{resource: SubjectResource, label: string}>  $materials
     */
    public static function materials(EducationalUnit $unit, Collection $materials, int $page, int $pages): string
    {
        $lines = [
            '<b>مرفقات الوحدة</b>',
            self::e($unit->name),
            '',
        ];

        foreach ($materials->values() as $i => $row) {
            $n = (($page - 1) * TelegramKeyboard::PAGE_SIZE) + $i + 1;
            $resource = $row['resource'];
            $icon = $resource->isVideo() ? '▶' : '📎';
            $lines[] = $n.'. '.$icon.' <b>'.self::e($row['label']).'</b>';
        }

        if ($materials->isEmpty()) {
            $lines[] = 'لا توجد مرفقات في هذه الوحدة.';
        } else {
            $lines[] = '';
            $lines[] = $pages > 1
                ? 'الصفحة '.$page.' من '.$pages.' — اختر المرفق من الأزرار. العنوان الكامل ظاهر أعلاه.'
                : 'اختر المرفق من الأزرار. العنوان الكامل ظاهر أعلاه.';
        }

        return implode("\n", $lines);
    }

    public static function unpaid(Student $student): string
    {
        $due = (float) $student->total_due;
        $formatted = number_format($due, 2);

        return implode("\n", [
            '<b>الاشتراك غير مفعّل</b>',
            '',
            'يرجى تسديد الرسوم المستحقة'.($due > 0 ? ' (المتبقي '.$formatted.')' : '').'.',
            'بعد التسديد أعد المحاولة عبر /start.',
        ]);
    }

    public static function groupUnavailable(): string
    {
        return implode("\n", [
            '<b>غير متاح</b>',
            '',
            'هذه المجموعة غير متاحة لحسابك.',
        ]);
    }

    public static function contentUnavailable(): string
    {
        return implode("\n", [
            '<b>غير متاح</b>',
            '',
            'هذا المحتوى غير متاح لحسابك.',
        ]);
    }

    public static function openMiniApp(SubjectResource $resource): string
    {
        return implode("\n", [
            '<b>'.self::e($resource->title).'</b>',
            '',
            'اضغط الزر لفتح المشغّل المحمي داخل تيليجرام.',
            '<i>البث مشفّر مع علامة مائية باسمك. لا يُرسل رابط الملف الخام.</i>',
        ]);
    }

    public static function openBrowser(SubjectResource $resource): string
    {
        return implode("\n", [
            '<b>'.self::e($resource->title).'</b>',
            '',
            'سيُفتح المشغّل في المتصفح برابط موقّت.',
            '<i>يُطبَّق قفل الجهاز وتسجيل الدخول خارج تيليجرام. لا تحفظ الرابط ولا تشاركه.</i>',
        ]);
    }

    public static function openChoice(SubjectResource $resource): string
    {
        return implode("\n", [
            '<b>'.self::e($resource->title).'</b>',
            '',
            'اختر طريقة الفتح:',
        ]);
    }

    public static function chatCaption(SubjectResource $resource): string
    {
        return '<b>'.self::e($resource->title).'</b>';
    }

    public static function noMp4ForChat(SubjectResource $resource): string
    {
        return implode("\n", [
            '<b>'.self::e($resource->title).'</b>',
            '',
            'هذا الفيديو محفوظ كبث مشفّر فقط، ولا يتوفر ملف MP4 لإرساله داخل المحادثة.',
            'افتحه من التطبيق المصغّر أو المتصفح الخارجي.',
        ]);
    }

    public static function videoTooLargeForChat(): string
    {
        return implode("\n", [
            '<b>حجم الفيديو أكبر من حد تيليجرام</b>',
            '',
            'لا يمكن إرسال الملف داخل المحادثة. افتحه من التطبيق المصغّر أو المتصفح.',
        ]);
    }

    public static function sendVideoFailed(): string
    {
        return 'تعذّر إرسال الفيديو داخل المحادثة. جرّب التطبيق المصغّر أو المتصفح الخارجي.';
    }
}
