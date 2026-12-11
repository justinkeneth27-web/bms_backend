<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('barangay_configs') && !Schema::hasColumn('barangay_configs', 'resident_center_change_unlocked')) {
            Schema::table('barangay_configs', function (Blueprint $table) {
                $table->boolean('resident_center_change_unlocked')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('barangay_configs') && Schema::hasColumn('barangay_configs', 'resident_center_change_unlocked')) {
            Schema::table('barangay_configs', function (Blueprint $table) {
                $table->dropColumn('resident_center_change_unlocked');
            });
        }
    }
};
