<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('households') && !Schema::hasColumn('households', 'resident_evacuation_choice_used')) {
            Schema::table('households', function (Blueprint $table) {
                $table->boolean('resident_evacuation_choice_used')->default(false);
            });
        }

        if (Schema::hasTable('households') && Schema::hasColumn('households', 'resident_evacuation_choice_used')) {
            DB::table('households')
                ->where(function ($query) {
                    $query->where('status', 'MODERATE')
                        ->orWhereNotNull('evacuation_center_id');
                })
                ->update(['resident_evacuation_choice_used' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('households') && Schema::hasColumn('households', 'resident_evacuation_choice_used')) {
            Schema::table('households', function (Blueprint $table) {
                $table->dropColumn('resident_evacuation_choice_used');
            });
        }
    }
};
