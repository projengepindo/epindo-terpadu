<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('solution_analysis_schedules', 'standard_parameters')) {
            Schema::table('solution_analysis_schedules', function (Blueprint $table) {
                // Daftar parameter + standar per check point hasil sinkronisasi checksheet ERP:
                // [{"analisa_id":84,"chemical":"Zinc Content","min":10.5,"max":11.5,"unit":"g/l"}]
                $table->json('standard_parameters')->nullable()->after('notes');
            });
        }

        if (! Schema::hasColumn('solution_analysis_items', 'parameter')) {
            Schema::table('solution_analysis_items', function (Blueprint $table) {
                // Parameter ERP yang diuji pada item ini (mis. "Zinc Content", "Caustic Soda (NaOH)").
                $table->string('parameter', 100)->nullable()->after('shift');
                $table->unsignedInteger('erp_analisa_id')->nullable()->after('parameter');
            });
        }
    }

    public function down(): void
    {
        Schema::table('solution_analysis_items', function (Blueprint $table) {
            $table->dropColumn(['parameter', 'erp_analisa_id']);
        });

        Schema::table('solution_analysis_schedules', function (Blueprint $table) {
            $table->dropColumn('standard_parameters');
        });
    }
};
