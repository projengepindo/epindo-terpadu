<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_line_metrics', function (Blueprint $table) {
            // 1. Forecast vs Jam Kerja
            $table->decimal('forecast_dm_total', 14, 2)->default(0)->after('mtc_downtime_hours');
            $table->decimal('running_target_dm', 14, 2)->default(0)->after('forecast_dm_total');
            $table->decimal('forecast_dmh', 10, 2)->default(0)->after('running_target_dm');
            $table->decimal('std_jam_kerja_hari', 6, 2)->default(8.0)->after('forecast_dmh');

            // 2. Kedatangan Material (Incoming)
            $table->decimal('incoming_achievement_pct', 6, 2)->default(100.0)->after('std_jam_kerja_hari');
            $table->decimal('incoming_plan_dm', 14, 2)->default(0)->after('incoming_achievement_pct');
            $table->decimal('incoming_actual_dm', 14, 2)->default(0)->after('incoming_plan_dm');

            // 3. Proses Produksi
            $table->decimal('realisasi_dm_total', 14, 2)->default(0)->after('incoming_actual_dm');
            $table->decimal('realisasi_dmh', 10, 2)->default(0)->after('realisasi_dm_total');

            // 4. Kemampuan Produksi (Kapasitas Mesin/Line)
            $table->decimal('take_time_min', 6, 2)->default(5.0)->after('realisasi_dmh');
            $table->decimal('dm_per_hanger', 8, 2)->default(100.0)->after('take_time_min');
            $table->decimal('capacity_efficiency_pct', 6, 2)->default(95.0)->after('dm_per_hanger');

            // 5. Ketersediaan Jig terhadap Part
            $table->unsignedInteger('jig_total_units')->default(0)->after('capacity_efficiency_pct');
            $table->unsignedInteger('jig_ready_units')->default(0)->after('jig_total_units');
            $table->unsignedInteger('jig_repair_cases')->default(0)->after('jig_ready_units');
            $table->unsignedInteger('parts_mapped_jig')->default(0)->after('jig_repair_cases');

            // 6. Kehadiran Manpower (MP)
            $table->decimal('mp_actual_avg', 6, 2)->default(0)->after('parts_mapped_jig');
            $table->decimal('mp_standard', 6, 2)->default(0)->after('mp_actual_avg');
            $table->decimal('jam_lembur_hours', 8, 2)->default(0)->after('mp_standard');
        });
    }

    public function down(): void
    {
        Schema::table('master_line_metrics', function (Blueprint $table) {
            $table->dropColumn([
                'forecast_dm_total',
                'running_target_dm',
                'forecast_dmh',
                'std_jam_kerja_hari',
                'incoming_achievement_pct',
                'incoming_plan_dm',
                'incoming_actual_dm',
                'realisasi_dm_total',
                'realisasi_dmh',
                'take_time_min',
                'dm_per_hanger',
                'capacity_efficiency_pct',
                'jig_total_units',
                'jig_ready_units',
                'jig_repair_cases',
                'parts_mapped_jig',
                'mp_actual_avg',
                'mp_standard',
                'jam_lembur_hours',
            ]);
        });
    }
};
