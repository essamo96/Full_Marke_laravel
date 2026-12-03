<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subject_resources', function (Blueprint $table) {
            if (! Schema::hasColumn('subject_resources', 'storage_mode')) {
                $table->string('storage_mode', 16)->default('encrypted')->after('allow_download');
                $table->index('storage_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subject_resources', function (Blueprint $table) {
            if (Schema::hasColumn('subject_resources', 'storage_mode')) {
                $table->dropIndex(['storage_mode']);
                $table->dropColumn('storage_mode');
            }
        });
    }
};
