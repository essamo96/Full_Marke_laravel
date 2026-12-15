<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Permission;

class PermissionsGroup extends Model
{
    use SoftDeletes;

    /**
     * Standard CRUD actions auto-generated as `admin.{module}.{action}` permissions
     * for every module-level group (same logic as yabous_org's AdminPermissionsSeeder).
     */
    public const ACTIONS = ['view', 'add', 'edit', 'delete', 'status', 'import', 'export'];

    /**
     * Sidebar groups rendered in the pinned tray under the main menu,
     * not inside their parent accordion.
     */
    public const SIDEBAR_TRAY = [
        'students_profile_updates',
    ];

    protected $table = 'permissions_groups';

    protected $fillable = [
        'name',
        'name_ar',
        'name_en',
        'color',
        'bg_color',
        'icon',
        'sort',
        'status',
        'parent_id',
    ];

    public function parent()
    {
        return $this->belongsTo(PermissionsGroup::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(PermissionsGroup::class, 'parent_id');
    }

    public function mychild()
    {
        return $this->hasMany(PermissionsGroup::class, 'parent_id');
    }

    public function permissions()
    {
        return $this->hasMany(Permission::class, 'group_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    public static function getAllParentPermissionGroup()
    {
        return static::active()
            ->where('parent_id', 0)
            ->orderBy('sort')
            ->with(['mychild' => function ($query) {
                $query->active()->orderBy('sort')->with(['mychild' => function ($nested) {
                    $nested->active()->orderBy('sort');
                }]);
            }])
            ->get();
    }

    public function getAllPermissionGroup()
    {
        return self::active()->with('permissions')->orderBy('sort')->get();
    }

    /**
     * Parent sidebar sections with children (and optional grandchildren) and their permissions.
     */
    public static function getSidebarPermissionTree()
    {
        return static::active()
            ->where('parent_id', 0)
            ->orderBy('sort')
            ->with(['permissions', 'mychild' => function ($query) {
                $query->active()->orderBy('sort')->with(['permissions', 'mychild' => function ($nested) {
                    $nested->active()->orderBy('sort')->with('permissions');
                }]);
            }])
            ->get();
    }

    public static function attachKnownOrphanPermissions(): void
    {
        $map = [
            'admin.dashboard.view' => 'dashboard',
            'admin.resource-library.view' => 'resource-library',
            'admin.resource-archive.view' => 'resource-archive',
            'admin.teachers.change_password' => 'teachers',
            'admin.students.change_password' => 'students',
            'admin.exams.manage' => 'exams',
        ];

        foreach ($map as $permissionName => $groupName) {
            $group = static::query()->where('name', $groupName)->first();
            if (! $group) {
                continue;
            }

            $permission = Permission::query()
                ->where('name', $permissionName)
                ->where('guard_name', 'admin')
                ->first();

            if ($permission && (int) $permission->group_id !== (int) $group->id) {
                $permission->group_id = $group->id;
                $permission->save();
            }
        }
    }

    /**
     * Named Laravel route this sidebar row should open.
     * Default is `{name}.view`; a few student screens keep shorter historical names.
     */
    public function isSidebarTrayItem(): bool
    {
        return in_array($this->name, self::SIDEBAR_TRAY, true);
    }

    /**
     * @param  iterable<int, self>  $parents
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function collectTrayItems(iterable $parents)
    {
        $tray = collect();

        foreach ($parents as $parent) {
            if ($parent->isSidebarTrayItem()) {
                $tray->push($parent);
            }

            foreach ($parent->mychild ?? [] as $child) {
                if ($child->isSidebarTrayItem()) {
                    $tray->push($child);
                }

                foreach ($child->mychild ?? [] as $grand) {
                    if ($grand->isSidebarTrayItem()) {
                        $tray->push($grand);
                    }
                }
            }
        }

        return $tray->unique('id')->values();
    }

    public function sidebarRouteName(): string
    {
        return match ($this->name) {
            'dashboard' => 'admin.dashboard',
            'students_active_devices' => 'students.active-devices',
            'students_telegram_security' => 'students.telegram-security',
            'students_access_denials' => 'students.access-denials',
            'students_video_logs' => 'students.video-access-logs',
            'students_deleted' => 'students.deleted',
            'students_profile_updates' => 'students.profile-updates',
            default => $this->name.'.view',
        };
    }

    /**
     * Ensure `admin.{name}.{action}` permissions exist for this module, guard `admin`.
     */
    public function generateCrudPermissions(array $actions = []): void
    {
        $actions = empty($actions) ? self::ACTIONS : $actions;
        foreach ($actions as $action) {
            $permission = Permission::firstOrCreate(
                ['name' => "admin.{$this->name}.{$action}", 'guard_name' => 'admin'],
                ['group_id' => $this->id]
            );

            // Keep the permission attached to the active group even if it was
            // created earlier under a renamed/soft-deleted permissions_groups row.
            if ((int) $permission->group_id !== (int) $this->id) {
                $permission->group_id = $this->id;
                $permission->save();
            }
        }
    }
}
