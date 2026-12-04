<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('device_hash', 64)->index();
            $table->string('device_name', 120)->nullable();
            $table->string('device_type', 16)->nullable();
            $table->string('browser', 80)->nullable();
            $table->string('os', 80)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->unsignedBigInteger('telegram_chat_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'device_hash']);
            $table->index(['student_id', 'is_active']);
        });

        Schema::create('device_login_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_hash', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedBigInteger('telegram_chat_id')->nullable();
            $table->string('reason', 40);
            $table->timestamps();

            $table->index(['student_id', 'created_at']);
        });

        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'telegram_user_id')) {
                $table->unsignedBigInteger('telegram_user_id')->nullable()->unique()->after('phone');
            }
            if (! Schema::hasColumn('students', 'device_blocked_at')) {
                $table->timestamp('device_blocked_at')->nullable()->after('device_lock');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (Schema::hasColumn('students', 'telegram_user_id')) {
                $table->dropUnique(['telegram_user_id']);
                $table->dropColumn('telegram_user_id');
            }
            if (Schema::hasColumn('students', 'device_blocked_at')) {
                $table->dropColumn('device_blocked_at');
            }
        });

        Schema::dropIfExists('device_login_attempts');
        Schema::dropIfExists('student_devices');
    }
};
