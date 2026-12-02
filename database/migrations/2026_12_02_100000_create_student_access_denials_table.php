<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_access_denials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('subject_resource_id')->nullable()->constrained('subject_resources')->nullOnDelete();
            $table->string('code', 16);
            $table->string('message');
            $table->text('detail')->nullable();
            $table->string('path', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['created_at']);
            $table->index(['code', 'created_at']);
            $table->index(['student_id', 'created_at']);
            $table->index(['subject_resource_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_access_denials');
    }
};
