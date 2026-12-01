<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $groups = \App\Models\PermissionsGroup::where('name', 'groups')->first();

        $group = \App\Models\PermissionsGroup::firstOrCreate(['name' => 'scheduling'], [
            'name_ar' => 'جدولة المحاضرات',
            'name_en' => 'Lecture Scheduling',
            'color' => 'success',
            'icon' => 'bi-calendar2-week-fill',
            'sort' => ($groups->sort ?? 4),
            'status' => 1,
            'parent_id' => $groups->parent_id ?? 0,
        ]);

        $group->generateCrudPermissions(['view']);

        $role = \Spatie\Permission\Models\Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first();
        if ($role) {
            $role->givePermissionTo(\Spatie\Permission\Models\Permission::where('group_id', $group->id)->pluck('name'));
        }
    }

    public function down(): void
    {
        $group = \App\Models\PermissionsGroup::where('name', 'scheduling')->first();
        if ($group) {
            \Spatie\Permission\Models\Permission::where('group_id', $group->id)->delete();
            $group->forceDelete();
        }
    }
};
