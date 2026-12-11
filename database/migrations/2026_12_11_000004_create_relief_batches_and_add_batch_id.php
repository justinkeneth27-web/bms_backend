<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('relief_batches', function (Blueprint $table) {
            $table->string('id', 50)->primary();
            $table->enum('barangay', ['Buang', 'Nagsipit']);
            $table->string('name', 120);
            $table->timestamps();

            $table->unique(['barangay', 'name']);
        });

        Schema::table('relief_distributions', function (Blueprint $table) {
            $table->string('batch_id', 50)->nullable();
            $table->foreign('batch_id')
                ->references('id')
                ->on('relief_batches')
                ->nullOnDelete();
        });

        DB::statement(
            'CREATE UNIQUE INDEX relief_distributions_household_batch_unique ' .
            'ON relief_distributions (household_id, batch_id) WHERE batch_id IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS relief_distributions_household_batch_unique');

        Schema::table('relief_distributions', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropColumn('batch_id');
        });

        Schema::dropIfExists('relief_batches');
    }
};
