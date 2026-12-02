<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Circulars shown inside the student/teacher portals ("التعميمات والسياسات")
 * and, for usage policies, on the student registration page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title_ar');
            $table->string('title_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
            // policy = usage rules, notice = alert, announcement = general news
            $table->string('category', 20)->default('notice')->index();
            // info | success | warning | danger — drives colour and default icon
            $table->string('tone', 20)->default('info');
            $table->string('icon', 60)->nullable();
            // students | teachers | all
            $table->string('audience', 20)->default('students')->index();
            $table->boolean('show_on_register')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('status')->default(true)->index();
            $table->timestamps();
        });

        $now = now();
        $policies = [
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

        foreach ($policies as $i => [$titleAr, $titleEn, $bodyAr, $tone, $icon]) {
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

        // Admin menu entry + CRUD permissions, next to the students module.
        if (Schema::hasTable('permissions_groups')) {
            $students = \App\Models\PermissionsGroup::where('name', 'students')->first();

            $group = \App\Models\PermissionsGroup::firstOrCreate(['name' => 'announcements'], [
                'name_ar' => 'التعميمات والسياسات',
                'name_en' => 'Circulars & Policies',
                'color' => 'warning',
                'icon' => 'bi-megaphone-fill',
                'sort' => ($students->sort ?? 5) + 1,
                'status' => 1,
                'parent_id' => $students->parent_id ?? 0,
            ]);

            $group->generateCrudPermissions(['view', 'add', 'edit', 'delete', 'status']);

            $role = \Spatie\Permission\Models\Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first();
            if ($role) {
                $role->givePermissionTo(\Spatie\Permission\Models\Permission::where('group_id', $group->id)->pluck('name'));
            }
        }
    }

    public function down(): void
    {
        $group = \App\Models\PermissionsGroup::where('name', 'announcements')->first();
        if ($group) {
            \Spatie\Permission\Models\Permission::where('group_id', $group->id)->delete();
            $group->forceDelete();
        }

        Schema::dropIfExists('announcements');
    }
};
