<?php

namespace App\Services\Telegram;

use App\Models\Announcement;
use App\Models\EducationalUnit;
use App\Models\Group;
use App\Models\Student;
use App\Models\SubjectResource;
use App\Models\TelegramAccount;
use Illuminate\Support\Collection;

class TelegramCopy
{
    private const MESSAGE_MAX = 3900;

    /**
     * Font Awesome names used in admin/announcements → Telegram emoji.
     *
     * @var array<string, string>
     */
    private const ICON_EMOJI = [
        'fa-bullhorn' => '📢',
        'fa-circle-info' => 'ℹ️',
        'fa-triangle-exclamation' => '⚠️',
        'fa-circle-exclamation' => '❗',
        'fa-circle-check' => '✅',
        'fa-ban' => '🚫',
        'fa-scale-balanced' => '⚖️',
        'fa-video-slash' => '🎥',
        'fa-wifi' => '🌐',
        'fa-shield-halved' => '🛡️',
        'fa-money-bill-wave' => '💰',
        'fa-calendar-days' => '📅',
        'fa-graduation-cap' => '🎓',
        'fa-clock' => '⏰',
        'fa-gavel' => '⚖️',
        'fa-lock' => '🔒',
        'fa-star' => '⭐',
        'fa-clipboard-check' => '📝',
        'fa-file-pen' => '📝',
        'fa-ban-slash' => '🚫',
    ];

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function welcome(?Collection $policies = null): string
    {
        return self::fit(self::welcomePolicies($policies), self::identifierPrompt());
    }

    public static function askPassword(?Collection $policies = null): string
    {
        return self::fit(self::welcomePolicies($policies), implode("\n", [
            '<b>تأكيد الهوية</b>',
            '',
            'تم العثور على حسابك.',
            'أرسل <b>كلمة المرور</b> الآن في رسالة واحدة.',
            '',
            '<i>لحمايتك: تُحذف رسالة كلمة المرور فوراً من هذه المحادثة ولا تُحفظ لدى البوت.</i>',
        ]));
    }

    /**
     * @param  Collection<int, Announcement>|null  $policies
     */
    public static function welcomePolicies(?Collection $policies = null): string
    {
        $policies ??= Announcement::forRegisterOrDefaults();

        $header = implode("\n", [
            '🎓 <b>أهلاً بك في بوت الأكاديمية التعليمي!</b>',
            'نسعد بمرافقتك في رحلتك الدراسية ومتابعة دروسك ومرفقاتك أولاً بأول.',
            '',
            '📋 <b>سياسة الاستخدام والتسجيل:</b>',
        ]);
        $footer = '✅ استمرارك في استخدام البوت يعني موافقتك على الشروط أعلاه.';

        $cards = self::policyCards($policies, withBody: true);
        $text = implode("\n\n", array_filter([$header, $cards, $footer]));

        if (mb_strlen($text) <= self::MESSAGE_MAX) {
            return $text;
        }

        $cards = self::policyCards($policies, withBody: false);

        return implode("\n\n", array_filter([$header, $cards, $footer]));
    }

    /**
     * @param  Collection<int, Announcement>  $policies
     */
    public static function policyCards(Collection $policies, bool $withBody = true): string
    {
        $lines = [];

        foreach ($policies->values() as $i => $item) {
            if (! $item instanceof Announcement) {
                continue;
            }

            $emoji = self::emojiFor($item);
            $title = self::plain((string) $item->title_ar);
            if ($title === '') {
                continue;
            }

            $n = $i + 1;
            $block = $emoji.' <b>'.$n.'. '.self::e($title).'</b>';
            $body = $withBody ? self::plain((string) ($item->body_ar ?: '')) : '';
            if ($body !== '' && $body !== $title) {
                $block .= "\n".$body;
            }

            $lines[] = $block;
        }

        return implode("\n\n", $lines);
    }

    public static function emojiFor(Announcement $item): string
    {
        $icon = strtolower(trim((string) $item->icon));
        $icon = preg_replace('/^(fa-solid|fa-regular|fa-brands|fas|far|fab|fa)\s+/', '', $icon) ?? $icon;
        if ($icon !== '' && ! str_starts_with($icon, 'fa-')) {
            $icon = 'fa-'.$icon;
        }

        if ($icon !== '' && isset(self::ICON_EMOJI[$icon])) {
            return self::ICON_EMOJI[$icon];
        }

        $toneIcon = Announcement::TONE_ICONS[$item->tone] ?? '';
        if ($toneIcon !== '' && isset(self::ICON_EMOJI[$toneIcon])) {
            return self::ICON_EMOJI[$toneIcon];
        }

        return match ($item->tone) {
            'danger' => '🚫',
            'warning' => '⚠️',
            'success' => '✅',
            default => 'ℹ️',
        };
    }

    public static function plain(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private static function fit(string ...$blocks): string
    {
        $text = implode("\n\n", array_filter($blocks, fn ($block) => $block !== ''));
        if (mb_strlen($text) <= self::MESSAGE_MAX) {
            return $text;
        }

        return mb_substr($text, 0, self::MESSAGE_MAX - 1).'…';
    }

    public static function identifierPrompt(): string
    {
        return implode("\n", [
            '<b>تسجيل الدخول</b>',
            '',
            'للتحقّق من حسابك أرسل <b>واحدة</b> من البيانات التالية في رسالة واحدة:',
            '• البريد الإلكتروني',
            '• رقم الهاتف',
            '• الرقم الوطني',
            '',
            '<i>بعد التحقّق سيُطلب منك كلمة المرور.</i>',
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

    public static function telegramAlreadyLinked(): string
    {
        return implode("\n", [
            '<b>الحساب مربوط مسبقاً</b>',
            '',
            'هذا الحساب مرتبط بحساب تيليجرام آخر.',
            'لا يمكن فتحه من هنا. تواصل مع الإدارة لفك الربط بعد التحقق.',
        ]);
    }

    public static function logoutOtpPrompt(int $minutes): string
    {
        return implode("\n", [
            '<b>تأكيد تسجيل الخروج</b>',
            '',
            'أدخل رمز التحقق المكوّن من 6 أرقام خلال '.$minutes.' دقيقة لفك ربط الجهاز.',
        ]);
    }

    public static function logoutOtpCode(string $code): string
    {
        return 'رمز التحقق: <code>'.self::e($code).'</code>';
    }

    public static function logoutOtpInvalid(): string
    {
        return implode("\n", [
            '<b>رمز غير صالح أو منتهٍ</b>',
            '',
            'أعد المحاولة عبر /logout.',
        ]);
    }

    public static function myDevices(?\App\Models\StudentDevice $device): string
    {
        if (! $device) {
            return implode("\n", [
                '<b>الأجهزة المرتبطة</b>',
                '',
                'لا يوجد جهاز معتمد بعد. سيُربط أول جهاز تفتح منه المشغّل.',
            ]);
        }

        $seen = $device->last_seen_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?: '—';

        return implode("\n", [
            '<b>الجهاز المعتمد</b>',
            '',
            'الاسم: '.self::e((string) ($device->device_name ?: '—')),
            'النوع: '.self::e((string) ($device->device_type ?: '—')),
            'آخر ظهور: '.$seen,
            '',
            'لا يمكن فتح الحساب من جهاز آخر. للإدارة فقط فك الربط عبر لوحة التحكم.',
        ]);
    }

    public static function securityStatus(TelegramAccount $account): string
    {
        $level = (string) ($account->security_level ?: 'low');
        $label = match ($level) {
            'high' => 'يحتاج مراجعة أمنية',
            'medium' => 'نشاط غير معتاد — قيد المتابعة',
            default => 'طبيعي',
        };
        $score = (int) $account->security_score;
        $reasons = is_array($account->security_reasons) ? $account->security_reasons : [];
        $reasonText = $reasons !== [] ? implode("\n", array_map(fn ($r) => '• '.self::e((string) $r), $reasons)) : 'لا توجد مؤشرات غير معتادة.';

        $lines = [
            '<b>حالة الأمان</b>',
            '',
            'المستوى: <b>'.$label.'</b> ('.$score.')',
            $reasonText,
            '',
            'الهوية المعتمدة هي حساب تيليجرام المربوط، وليست كاش المتصفح.',
        ];

        if ($level === 'high') {
            $lines[] = '';
            $lines[] = 'إذا لم تشارك حسابك مع أحد، تواصل مع الإدارة لتأكيد المراجعة.';
        }

        return implode("\n", $lines);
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
        $max = \App\Support\Library\UploadLimits::human(
            \App\Support\Library\VideoUploadRules::mp4MaxBytes()
        );

        return implode("\n", [
            '<b>حجم الفيديو أكبر من حد الإرسال داخل المحادثة ('.$max.')</b>',
            '',
            'ارفع ملف ‎.mp4 ضمن هذا الحد، أو افتحه من التطبيق المصغّر أو المتصفح.',
        ]);
    }

    public static function sendVideoFailed(): string
    {
        return 'تعذّر إرسال الفيديو داخل المحادثة. جرّب التطبيق المصغّر أو المتصفح الخارجي.';
    }
}
