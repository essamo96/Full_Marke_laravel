<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * locked_device_id holds a JSON array of device ids (up to 5). VARCHAR(255)
     * overflowed when a leftover encrypted cookie was appended as a "device".
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE `students` MODIFY `locked_device_id` TEXT NULL');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE `students` MODIFY `locked_device_id` VARCHAR(255) NULL');
    }
};
