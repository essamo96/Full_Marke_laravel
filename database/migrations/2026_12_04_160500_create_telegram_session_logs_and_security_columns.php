<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_session_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->index();
            $table->string('event_type', 40);
            $table->string('client_type', 20)->default('unknown');
            $table->string('source', 20)->default('webhook');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['telegram_user_id', 'created_at']);
            $table->index(['student_id', 'created_at']);
            $table->index(['event_type', 'created_at']);
        });

        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->string('tg_username', 64)->nullable()->after('telegram_user_id');
            $table->string('tg_first_name', 128)->nullable()->after('tg_username');
            $table->string('tg_last_name', 128)->nullable()->after('tg_first_name');
            $table->string('tg_language_code', 16)->nullable()->after('tg_last_name');
            $table->timestamp('profile_seen_at')->nullable()->after('tg_language_code');
            $table->unsignedTinyInteger('security_score')->default(0)->after('last_seen_at');
            $table->string('security_level', 16)->default('low')->after('security_score');
            $table->json('security_reasons')->nullable()->after('security_level');
            $table->timestamp('security_flagged_at')->nullable()->after('security_reasons');
            $table->timestamp('security_reviewed_at')->nullable()->after('security_flagged_at');
            $table->unsignedBigInteger('security_reviewed_by')->nullable()->after('security_reviewed_at');

            $table->index('security_level');
            $table->index('telegram_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->dropIndex(['security_level']);
            $table->dropIndex(['telegram_user_id']);
            $table->dropColumn([
                'tg_username',
                'tg_first_name',
                'tg_last_name',
                'tg_language_code',
                'profile_seen_at',
                'security_score',
                'security_level',
                'security_reasons',
                'security_flagged_at',
                'security_reviewed_at',
                'security_reviewed_by',
            ]);
        });

        Schema::dropIfExists('telegram_session_logs');
    }
};
