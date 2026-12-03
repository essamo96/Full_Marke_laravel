<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which approved device (fma_student_device_id) a passkey was created
 * or last used on. A passkey lives in the OS / browser authenticator and so
 * survives "clear cookies": signing in with it lets that browser take its old
 * device slot back instead of spending a device replacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('passkeys') || Schema::hasColumn('passkeys', 'device_id')) {
            return;
        }

        Schema::table('passkeys', function (Blueprint $table) {
            $table->string('device_id', 64)->nullable()->after('credential');
            $table->index(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('passkeys') || ! Schema::hasColumn('passkeys', 'device_id')) {
            return;
        }

        Schema::table('passkeys', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'device_id']);
            $table->dropColumn('device_id');
        });
    }
};
