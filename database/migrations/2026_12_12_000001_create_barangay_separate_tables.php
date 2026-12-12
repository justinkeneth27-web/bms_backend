<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $tables = [
        'official_accounts',
        'household_accounts',
        'households',
        'evacuation_centers',
        'relief_batches',
        'relief_distributions',
        'activity_logs',
        'barangay_configs',
        'notifications',
    ];

    public function up(): void
    {
        foreach (['buang', 'nagsipit'] as $prefix) {
            foreach ($this->tables as $table) {
                $target = "{$prefix}_{$table}";

                DB::statement("CREATE TABLE IF NOT EXISTS {$target} (LIKE {$table} INCLUDING ALL)");

                if ($table === 'barangay_configs') {
                    DB::statement(
                        "INSERT INTO {$target} SELECT * FROM {$table} WHERE name = ?",
                        [ucfirst($prefix)]
                    );
                } else {
                    DB::statement(
                        "INSERT INTO {$target} SELECT * FROM {$table} WHERE barangay = ?",
                        [ucfirst($prefix)]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['nagsipit', 'buang'] as $prefix) {
            foreach (array_reverse($this->tables) as $table) {
                DB::statement("DROP TABLE IF EXISTS {$prefix}_{$table}");
            }
        }
    }
};
