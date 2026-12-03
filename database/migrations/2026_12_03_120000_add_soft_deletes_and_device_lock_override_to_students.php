<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // "Delete" from the admin now archives the student: their registrations,
            // payments, grades and attendance stay intact and the row can be restored
            // from the deleted-students list. Only "permanent delete" removes the row.
            if (! Schema::hasColumn('students', 'deleted_at')) {
                $table->softDeletes()->index();
            }

            // Per-student override of the device lock:
            //   null = follow the global switch, 1 = always on, 0 = always off.
            if (! Schema::hasColumn('students', 'device_lock')) {
                $table->boolean('device_lock')->nullable()->after('max_devices');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (Schema::hasColumn('students', 'device_lock')) {
                $table->dropColumn('device_lock');
            }
            if (Schema::hasColumn('students', 'deleted_at')) {
                $table->dropIndex(['deleted_at']);
                $table->dropSoftDeletes();
            }
        });
    }
};
