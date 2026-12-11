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
            ['name' => 'students_profile_updates', 'name_ar' => 'طلبات تحديث البيانات', 'actions' => ['view']],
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
        $this->assertSame('students.profile-updates', (new PermissionsGroup(['name' => 'students_profile_updates']))->sidebarRouteName());
        $this->assertSame('students.view', (new PermissionsGroup(['name' => 'students']))->sidebarRouteName());
        $this->assertTrue((new PermissionsGroup(['name' => 'students_profile_updates']))->isSidebarTrayItem());
        $this->assertFalse((new PermissionsGroup(['name' => 'students']))->isSidebarTrayItem());
    }

    public function test_updating_role_permissions_applies_to_every_user_with_that_role(): void
    {
        $s = $this->scenario();
        $second = \App\Models\Admin::create([
            'name' => 'Second Super Admin',
            'email' => 'second-super-'.uniqid().'@example.test',
            'password' => 'secret-pass-123',
            'status' => 1,
        ]);

        $role = Role::create([
            'name' => 'role-sync-'.uniqid(),
            'guard_name' => 'admin',
        ]);
        $view = Permission::firstOrCreate([
            'name' => 'admin.students.view',
            'guard_name' => 'admin',
        ]);
        $editRole = Permission::firstOrCreate([
            'name' => 'admin.role.edit',
            'guard_name' => 'admin',
        ]);
        $role->syncPermissions([$view, $editRole]);
        $s['admin']->syncRoles([$role->name]);
        $second->syncRoles([$role->name]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($s['admin']->can('admin.students.view'));
        $this->assertTrue($second->can('admin.students.view'));

        $this->actingAs($s['admin'], 'admin')
            ->post(route('role.permissions.submit', ['id' => Crypt::encrypt($role->id)]), [
                'permissions' => [$editRole->id],
                'permissions_payload' => json_encode([$editRole->id]),
            ])
            ->assertRedirect();

        foreach ([$s['admin'], $second] as $admin) {
            $admin->refresh();
            $admin->unsetRelation('roles');
            $admin->unsetRelation('permissions');
            $this->assertFalse($admin->can('admin.students.view'));
            $this->assertTrue($admin->can('admin.role.edit'));
        }

        $this->actingAs($s['admin'], 'admin')
            ->post(route('role.permissions.submit', ['id' => Crypt::encrypt($role->id)]), [
                'permissions_payload' => json_encode([$view->id, $editRole->id]),
            ])
            ->assertRedirect();

        foreach ([$s['admin'], $second] as $admin) {
            $admin->refresh();
            $admin->unsetRelation('roles');
            $admin->unsetRelation('permissions');
            $this->assertTrue($admin->can('admin.students.view'));
        }
    }

    public function test_role_permissions_page_nests_sidebar_groups(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.role.edit',
            'guard_name' => 'admin',
        ]));
        $role = Role::query()->where('guard_name', 'admin')->orderBy('id')->first()
            ?? Role::create(['name' => 'Super Admin', 'guard_name' => 'admin']);

        $this->actingAs($s['admin'], 'admin')
            ->get(route('role.permissions', ['id' => Crypt::encrypt($role->id)]))
            ->assertOk()
            ->assertSee('تحديد كل الصلاحيات', false)
            ->assertSee('القائمة الجانبية', false)
            ->assertSee('لكل المستخدمين المرتبطين به', false);
    }
}
