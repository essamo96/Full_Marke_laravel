<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A teacher's weekly working pattern inside the academy hours (10:00 - 18:30).
        // Each row is one contiguous run of a single state on one weekday; together
        // the rows of a day cover the whole working range once the teacher saved it.
        Schema::create('teacher_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('day_of_week', 3); // sat, sun, mon, tue, wed, thu, fri — same keys as groups.days
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['teacher_id', 'day_of_week', 'start_time']);
            $table->index(['day_of_week', 'is_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_availabilities');
    }
};
