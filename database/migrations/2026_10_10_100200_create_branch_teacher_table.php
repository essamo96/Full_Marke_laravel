<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The study branches (الفروع الدراسية) a teacher works in — drives the branch
        // filter of the admin scheduling panel.
        Schema::create('branch_teacher', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'teacher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_teacher');
    }
};
