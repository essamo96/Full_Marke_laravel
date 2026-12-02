<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subject_resources', function (Blueprint $table) {
            $table->string('hls_status', 16)->default('none')->after('encryption_key_path');
            $table->unsignedTinyInteger('hls_progress')->default(0)->after('hls_status');
            $table->text('hls_error')->nullable()->after('hls_progress');
            $table->json('hls_renditions')->nullable()->after('hls_error');
            $table->timestamp('hls_ready_at')->nullable()->after('hls_renditions');
            $table->index('hls_status');
        });
    }

    public function down(): void
    {
        Schema::table('subject_resources', function (Blueprint $table) {
            $table->dropIndex(['hls_status']);
            $table->dropColumn([
                'hls_status',
                'hls_progress',
                'hls_error',
                'hls_renditions',
                'hls_ready_at',
            ]);
        });
    }
};
