<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('households') && !Schema::hasColumn('households', 'resident_status_attempts')) {
            Schema::table('households', function (Blueprint $table) {
                $table->unsignedSmallInteger('resident_status_attempts')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('households') && Schema::hasColumn('households', 'resident_status_attempts')) {
            Schema::table('households', function (Blueprint $table) {
                $table->dropColumn('resident_status_attempts');
            });
        }
    }
};
