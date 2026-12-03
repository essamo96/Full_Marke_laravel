<?php

use App\Models\Announcement;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refresh the seeded registration/usage policies (internet, fees, withdrawal,
 * unit tests) without dropping admin-authored circulars that are not originals.
 */
return new class extends Migration
{
    /** Original titles inserted by 2026_12_03_100000_create_announcements_table. */
    private const LEGACY_TITLES = [
        'لا يحق لأي طالب استرداد الرسوم بعد الدفع.',
        'في حال انسحاب الطالب يتم اقتطاع نصف المبلغ المدفوع.',
        'أي عملية تصوير أو تهريب للفيديوهات تعرّض الطالب للمساءلة القانونية.',
        'يُفضَّل الاتصال بشبكة إنترنت بسرعة 4 ميجا فما فوق.',
        'لا يُنصح بحذف بيانات المتصفح الذي تم تسجيل الدخول منه.',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('announcements')) {
            return;
        }

        $now = now();
        $policies = Announcement::seededUsagePolicies();

        DB::table('announcements')
            ->where('category', 'policy')
            ->where('show_on_register', true)
            ->whereIn('title_ar', self::LEGACY_TITLES)
            ->delete();

        foreach ($policies as $i => [$titleAr, $titleEn, $bodyAr, $tone, $icon]) {
            $existing = DB::table('announcements')
                ->where('category', 'policy')
                ->where('title_ar', $titleAr)
                ->first();

            $row = [
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'body_ar' => $bodyAr,
                'category' => 'policy',
                'tone' => $tone,
                'icon' => $icon,
                'audience' => 'students',
                'show_on_register' => true,
                'sort' => $i + 1,
                'status' => true,
                'updated_at' => $now,
            ];

            if ($existing) {
                DB::table('announcements')->where('id', $existing->id)->update($row);

                continue;
            }

            $row['created_at'] = $now;
            DB::table('announcements')->insert($row);
        }

        Announcement::flushCache();
    }

    public function down(): void
    {
        if (! Schema::hasTable('announcements')) {
            return;
        }

        $now = now();
        $legacy = [
            ['لا يحق لأي طالب استرداد الرسوم بعد الدفع.', 'No refund of fees after payment.',
             'جميع الرسوم المدفوعة غير قابلة للاسترداد بعد إتمام عملية الدفع.', 'danger', 'fa-ban'],
            ['في حال انسحاب الطالب يتم اقتطاع نصف المبلغ المدفوع.', 'Withdrawal deducts half of the amount paid.',
             'عند انسحاب الطالب من المادة أو البرنامج يُقتطع ما نسبته 50% من المبلغ المدفوع.', 'warning', 'fa-scale-balanced'],
            ['أي عملية تصوير أو تهريب للفيديوهات تعرّض الطالب للمساءلة القانونية.', 'Recording or leaking videos leads to legal accountability.',
             'المحتوى التعليمي محمي بحقوق الملكية، وأي تصوير للشاشة أو نشر أو مشاركة للفيديوهات يعرّض صاحبه للمساءلة القانونية وإيقاف الحساب.', 'danger', 'fa-video-slash'],
            ['يُفضَّل الاتصال بشبكة إنترنت بسرعة 4 ميجا فما فوق.', 'A connection of 4 Mbps or faster is recommended.',
             'لضمان تشغيل المحاضرات بجودة عالية ودون انقطاع.', 'info', 'fa-wifi'],
            ['لا يُنصح بحذف بيانات المتصفح الذي تم تسجيل الدخول منه.', 'Avoid clearing the data of the browser you signed in from.',
             'حسابك مرتبط بالجهاز والمتصفح المستخدم، وحذف بياناته قد يتطلب إعادة التحقق من الجهاز.', 'warning', 'fa-shield-halved'],
        ];

        DB::table('announcements')
            ->where('category', 'policy')
            ->whereIn('title_ar', collect(Announcement::seededUsagePolicies())->pluck(0)->all())
            ->delete();

        foreach ($legacy as $i => [$titleAr, $titleEn, $bodyAr, $tone, $icon]) {
            DB::table('announcements')->insert([
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'body_ar' => $bodyAr,
                'category' => 'policy',
                'tone' => $tone,
                'icon' => $icon,
                'audience' => 'students',
                'show_on_register' => true,
                'sort' => $i + 1,
                'status' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Announcement::flushCache();
    }
};
