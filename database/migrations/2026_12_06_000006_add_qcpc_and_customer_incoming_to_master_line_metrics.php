<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_line_metrics', function (Blueprint $table) {
            // Customer Material Incoming Delay Tracking (EPINDO Job-Shop Metal Plating Service)
            $table->unsignedSmallInteger('incoming_days_count')->default(22)->after('incoming_actual_dm');
            $table->unsignedSmallInteger('incoming_slow_days')->default(0)->after('incoming_days_count');

            // QCPC Process Parameter Compliance (Form 4.2-1D-4: Chemical, pH, Temperature, Current/Other)
            $table->unsignedInteger('qcpc_chem_checks')->default(0)->after('jam_lembur_hours');
            $table->unsignedInteger('qcpc_chem_ok')->default(0)->after('qcpc_chem_checks');
            $table->decimal('qcpc_chem_pct', 5, 1)->default(100.0)->after('qcpc_chem_ok');

            $table->unsignedInteger('qcpc_ph_checks')->default(0)->after('qcpc_chem_pct');
            $table->unsignedInteger('qcpc_ph_ok')->default(0)->after('qcpc_ph_checks');
            $table->decimal('qcpc_ph_pct', 5, 1)->default(100.0)->after('qcpc_ph_ok');

            $table->unsignedInteger('qcpc_temp_checks')->default(0)->after('qcpc_ph_pct');
            $table->unsignedInteger('qcpc_temp_ok')->default(0)->after('qcpc_temp_checks');
            $table->decimal('qcpc_temp_pct', 5, 1)->default(100.0)->after('qcpc_temp_ok');

            $table->unsignedInteger('qcpc_amp_checks')->default(0)->after('qcpc_temp_pct');
            $table->unsignedInteger('qcpc_amp_ok')->default(0)->after('qcpc_amp_checks');
            $table->decimal('qcpc_amp_pct', 5, 1)->default(100.0)->after('qcpc_amp_ok');

            $table->decimal('qcpc_overall_pct', 5, 1)->default(100.0)->after('qcpc_amp_pct');
            $table->json('qcpc_top_violations')->nullable()->after('qcpc_overall_pct');
        });
    }

    public function down(): void
    {
        Schema::table('master_line_metrics', function (Blueprint $table) {
            $table->dropColumn([
                'incoming_days_count',
                'incoming_slow_days',
                'qcpc_chem_checks',
                'qcpc_chem_ok',
                'qcpc_chem_pct',
                'qcpc_ph_checks',
                'qcpc_ph_ok',
                'qcpc_ph_pct',
                'qcpc_temp_checks',
                'qcpc_temp_ok',
                'qcpc_temp_pct',
                'qcpc_amp_checks',
                'qcpc_amp_ok',
                'qcpc_amp_pct',
                'qcpc_overall_pct',
                'qcpc_top_violations',
            ]);
        });
    }
};
