<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Spatie\Permission\PermissionRegistrar;

class AdminPermissionCache
{
    public static function flush(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $registrar->clearPermissionsCollection();
        Cache::forget(config('permission.cache.key'));
    }
}
