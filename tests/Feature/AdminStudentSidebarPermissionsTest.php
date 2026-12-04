<?php

namespace Tests\Feature;

use App\Models\PermissionsGroup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class AdminStudentSidebarPermissionsTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    public function test_new_student_screens_appear_on_the_role_permissions_page(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.role.edit',
            'guard_name' => 'admin',
        ]));

        $parent = PermissionsGroup::query()->where('name', 'academy_management')->first()
            ?? PermissionsGroup::create([
                'name' => 'academy_management',
                'name_ar' => 'ادارة الاكاديمية',
                'name_en' => 'Academy Management',
                'status' => 1,
                'parent_id' => 0,
                'sort' => 4,
            ]);

        $screens = [
            ['name' => 'students_active_devices', 'name_ar' => 'الطلاب المتصلون الآن', 'actions' => ['view', 'edit']],
            ['name' => 'students_telegram_security', 'name_ar' => 'مراقبة تيليجرام', 'actions' => ['view', 'edit']],
            ['name' => 'students_access_denials', 'name_ar' => 'حالات رفض الوصول', 'actions' => ['view']],
            ['name' => 'students_video_logs', 'name_ar' => 'مشاهدات الفيديو', 'actions' => ['view']],
            ['name' => 'students_deleted', 'name_ar' => 'الطلاب المحذوفون', 'actions' => ['view']],
        ];

        foreach ($screens as $index => $screen) {
            $group = PermissionsGroup::updateOrCreate(
                ['name' => $screen['name']],
                [
                    'name_ar' => $screen['name_ar'],
                    'name_en' => $screen['name'],
                    'status' => 1,
                    'parent_id' => $parent->id,
                    'sort' => 20 + $index,
                ]
            );
            $group->generateCrudPermissions($screen['actions']);
        }

        $role = Role::query()->where('guard_name', 'admin')->orderBy('id')->first()
            ?? Role::create(['name' => 'Super Admin', 'guard_name' => 'admin']);

        $html = $this->actingAs($s['admin'], 'admin')
            ->get(route('role.permissions', ['id' => Crypt::encrypt($role->id)]))
            ->assertOk()
            ->getContent();

        foreach ($screens as $screen) {
            $this->assertStringContainsString($screen['name_ar'], $html);
        }
    }

    public function test_telegram_security_menu_requires_its_own_permission(): void
    {
        $s = $this->scenario();
        Permission::firstOrCreate([
            'name' => 'admin.students_telegram_security.view',
            'guard_name' => 'admin',
        ]);
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students.view',
            'guard_name' => 'admin',
        ]));

        $this->actingAs($s['admin'], 'admin')
            ->get(route('students.telegram-security'))
            ->assertForbidden();

        $s['admin']->givePermissionTo('admin.students_telegram_security.view');

        $this->actingAs($s['admin'], 'admin')
            ->get(route('students.telegram-security'))
            ->assertOk();
    }

    public function test_sidebar_route_helper_maps_new_student_screens(): void
    {
        $group = new PermissionsGroup(['name' => 'students_access_denials']);
        $this->assertSame('students.access-denials', $group->sidebarRouteName());
        $this->assertSame('students.view', (new PermissionsGroup(['name' => 'students']))->sidebarRouteName());
    }
}
