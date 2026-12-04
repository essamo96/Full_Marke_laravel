<?php

use App\Models\PermissionsGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $students = PermissionsGroup::query()->where('name', 'students')->first();
        $parentId = (int) ($students->parent_id ?? 0);
        $sort = (int) ($students->sort ?? 6);

        $screens = [
            [
                'name' => 'students_active_devices',
                'name_ar' => 'الطلاب المتصلون الآن',
                'name_en' => 'Active Devices',
                'icon' => 'bi-wifi',
                'color' => 'warning',
                'sort' => $sort + 1,
                'actions' => ['view', 'edit'],
                'inherit_view_from' => 'admin.students.view',
                'inherit_edit_from' => 'admin.students.edit',
            ],
            [
                'name' => 'students_telegram_security',
                'name_ar' => 'مراقبة تيليجرام',
                'name_en' => 'Telegram Security',
                'icon' => 'bi-shield-exclamation',
                'color' => 'danger',
                'sort' => $sort + 2,
                'actions' => ['view', 'edit'],
                'inherit_view_from' => 'admin.students.view',
                'inherit_edit_from' => 'admin.students.edit',
            ],
            [
                'name' => 'students_access_denials',
                'name_ar' => 'حالات رفض الوصول',
                'name_en' => 'Access Denials',
                'icon' => 'bi-slash-circle',
                'color' => 'warning',
                'sort' => $sort + 3,
                'actions' => ['view'],
                'inherit_view_from' => 'admin.students.view',
            ],
            [
                'name' => 'students_video_logs',
                'name_ar' => 'مشاهدات الفيديو',
                'name_en' => 'Video Views',
                'icon' => 'bi-play-btn',
                'color' => 'primary',
                'sort' => $sort + 4,
                'actions' => ['view'],
                'inherit_view_from' => 'admin.students.view',
            ],
            [
                'name' => 'students_deleted',
                'name_ar' => 'الطلاب المحذوفون',
                'name_en' => 'Deleted Students',
                'icon' => 'bi-archive',
                'color' => 'dark',
                'sort' => $sort + 5,
                'actions' => ['view'],
                'inherit_view_from' => 'admin.students.delete',
            ],
        ];

        foreach ($screens as $screen) {
            $group = PermissionsGroup::firstOrCreate(
                ['name' => $screen['name']],
                [
                    'name_ar' => $screen['name_ar'],
                    'name_en' => $screen['name_en'],
                    'icon' => $screen['icon'],
                    'color' => $screen['color'],
                    'sort' => $screen['sort'],
                    'status' => 1,
                    'parent_id' => $parentId,
                ]
            );

            $group->forceFill([
                'name_ar' => $screen['name_ar'],
                'name_en' => $screen['name_en'],
                'icon' => $screen['icon'],
                'color' => $screen['color'],
                'sort' => $screen['sort'],
                'status' => 1,
                'parent_id' => $parentId,
            ])->save();

            $group->generateCrudPermissions($screen['actions']);

            $viewName = 'admin.'.$screen['name'].'.view';
            $editName = 'admin.'.$screen['name'].'.edit';

            $this->grantToSuperAdmins(
                Permission::query()->where('group_id', $group->id)->pluck('name')->all()
            );

            if (! empty($screen['inherit_view_from'])) {
                $this->copyPermission($screen['inherit_view_from'], $viewName);
            }
            if (! empty($screen['inherit_edit_from']) && in_array('edit', $screen['actions'], true)) {
                $this->copyPermission($screen['inherit_edit_from'], $editName);
            }
        }

        PermissionsGroup::query()
            ->where('name', 'students_results')
            ->update(['parent_id' => $parentId, 'sort' => $sort + 6]);

        Cache::forget('spatie.permission.cache');
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = [
            'students_active_devices',
            'students_telegram_security',
            'students_access_denials',
            'students_video_logs',
            'students_deleted',
        ];

        $groups = PermissionsGroup::query()->whereIn('name', $names)->get();
        Permission::query()->whereIn('group_id', $groups->pluck('id'))->delete();
        PermissionsGroup::query()->whereIn('name', $names)->forceDelete();

        $students = PermissionsGroup::query()->where('name', 'students')->first();
        if ($students) {
            PermissionsGroup::query()
                ->where('name', 'students_results')
                ->update(['parent_id' => $students->id, 'sort' => 1]);
        }

        Cache::forget('spatie.permission.cache');
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function grantToSuperAdmins(array $permissionNames): void
    {
        if ($permissionNames === []) {
            return;
        }

        Role::query()
            ->where('guard_name', 'admin')
            ->whereIn('name', ['Super Admin', 'super_admin'])
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissionNames));
    }

    private function copyPermission(string $fromName, string $toName): void
    {
        $from = Permission::query()->where('name', $fromName)->where('guard_name', 'admin')->first();
        $to = Permission::query()->where('name', $toName)->where('guard_name', 'admin')->first();
        if (! $from || ! $to) {
            return;
        }

        $roleIds = $from->roles()->pluck('id');
        Role::query()->whereIn('id', $roleIds)->get()->each(function (Role $role) use ($toName) {
            $role->givePermissionTo($toName);
        });
    }
};
