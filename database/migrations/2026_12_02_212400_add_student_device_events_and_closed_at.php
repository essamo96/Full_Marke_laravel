<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_device_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('event', 32);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('device_id', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'event', 'created_at']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->timestamp('device_replacements_reset_at')->nullable()->after('max_devices');
        });

        Schema::table('video_access_logs', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('ended_at');
        });
    }

    public function down(): void
    {
        Schema::table('video_access_logs', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('device_replacements_reset_at');
        });
        Schema::dropIfExists('student_device_events');
    }
};
