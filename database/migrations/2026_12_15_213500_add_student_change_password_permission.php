<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => 'admin.students.change_password',
            'guard_name' => 'admin',
        ]);

        $roles = Role::where('guard_name', 'admin')->get();
        foreach ($roles as $role) {
            $role->givePermissionTo($permission);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::where('name', 'admin.students.change_password')
            ->where('guard_name', 'admin')
            ->delete();
    }
};
