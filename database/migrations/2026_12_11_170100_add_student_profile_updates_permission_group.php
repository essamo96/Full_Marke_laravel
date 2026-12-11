<?php

use App\Models\PermissionsGroup;
use App\Support\AdminPermissionCache;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $students = PermissionsGroup::query()->where('name', 'students')->first();
        $parentId = (int) ($students->parent_id ?? 0);
        $sort = (int) ($students->sort ?? 8);

        $group = PermissionsGroup::firstOrCreate(
            ['name' => 'students_profile_updates'],
            [
                'name_ar' => 'طلبات تحديث البيانات',
                'name_en' => 'Profile Update Requests',
                'icon' => 'bi-pencil-square',
                'color' => 'info',
                'sort' => $sort + 7,
                'status' => 1,
                'parent_id' => $parentId,
            ]
        );

        $group->forceFill([
            'name_ar' => 'طلبات تحديث البيانات',
            'name_en' => 'Profile Update Requests',
            'icon' => 'bi-pencil-square',
            'color' => 'info',
            'sort' => $sort + 7,
            'status' => 1,
            'parent_id' => $parentId,
        ])->save();

        $group->generateCrudPermissions(['view']);

        $permissionNames = Permission::query()
            ->where('group_id', $group->id)
            ->pluck('name')
            ->all();

        Role::query()
            ->where('guard_name', 'admin')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissionNames));

        $studentsView = Permission::query()
            ->where('name', 'admin.students.view')
            ->where('guard_name', 'admin')
            ->first();
        $newView = Permission::query()
            ->where('name', 'admin.students_profile_updates.view')
            ->where('guard_name', 'admin')
            ->first();

        if ($studentsView && $newView) {
            $roleIds = $studentsView->roles()->pluck('id');
            Role::query()->whereIn('id', $roleIds)->get()->each(
                fn (Role $role) => $role->givePermissionTo($newView)
            );
        }

        AdminPermissionCache::flush();
    }

    public function down(): void
    {
        $group = PermissionsGroup::query()->where('name', 'students_profile_updates')->first();
        if ($group) {
            Permission::query()->where('group_id', $group->id)->delete();
            $group->forceDelete();
        }

        AdminPermissionCache::flush();
    }
};
