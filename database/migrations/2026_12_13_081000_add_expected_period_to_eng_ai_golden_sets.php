<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('eng_ai_golden_sets', 'expected_period')) {
            Schema::table('eng_ai_golden_sets', function (Blueprint $table) {
                $table->string('expected_period', 20)->nullable()->after('expected_source_type');
            });
        }
    }

    public function down(): void
    {
        Schema::table('eng_ai_golden_sets', function (Blueprint $table) {
            $table->dropColumn('expected_period');
        });
    }
};
