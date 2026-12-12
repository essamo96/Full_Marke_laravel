<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_profile_changes', function (Blueprint $table) {
            $table->string('status', 16)->default('pending')->after('changed_fields');
            $table->text('rejection_reason')->nullable()->after('status');
            $table->foreignId('reviewed_by')->nullable()->after('rejection_reason')->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->index(['status', 'created_at']);
        });

        DB::table('student_profile_changes')->update([
            'status' => 'approved',
            'reviewed_at' => DB::raw('created_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('student_profile_changes', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['status', 'rejection_reason', 'reviewed_by', 'reviewed_at']);
        });
    }
};
