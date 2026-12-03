<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('checklist_results', function (Blueprint $table) {
            $table->enum('period', ['hour', 'day', 'week', 'two weeks', 'month', 'two months', 'quarter', 'half year', 'year'])->default('month')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('checklist_results')->where('period', 'two months')->exists()) {
            throw new RuntimeException('Cannot remove the two months period while checklist results use it.');
        }

        Schema::table('checklist_results', function (Blueprint $table) {
            $table->enum('period', ['hour', 'day', 'week', 'two weeks', 'month', 'quarter', 'half year', 'year'])->default('month')->change();
        });
    }
};
