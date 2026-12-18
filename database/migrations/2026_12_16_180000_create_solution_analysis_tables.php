<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master jadwal analisa larutan per line (header)
        if (! Schema::hasTable('solution_analysis_schedules')) {
            Schema::create('solution_analysis_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('line_code', 10)->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
                $table->string('process_group', 60); // I.ALKALINE ZINC BARREL, II.ELECTROLESS NICKEL, etc.
                $table->string('process_name', 80); // Degreasing, Pickling, Zinc Plating, etc.
                $table->string('check_point', 100); // S-102, Oil Content, Zn2+/NaOH, pH, etc.
                $table->string('frequency_code', 10)->nullable(); // O, OO, OOO, OOOO
                $table->string('frequency_label', 40)->nullable(); // Harian, 3x Minggu, Mingguan, dll.
                $table->json('schedule_days')->nullable(); // ["Mon","Tue","Wed","Thu","Fri","Sat"] atau custom
                $table->string('standard_ref', 80)->nullable(); // Referensi standar (JIS, ISO, internal)
                $table->string('method', 120)->nullable(); // Metode pengujian (Titrasi, AAS, pH meter, dll.)
                $table->decimal('min_value', 12, 4)->nullable(); // Nilai minimum (jika berlaku)
                $table->decimal('max_value', 12, 4)->nullable(); // Nilai maksimum (jika berlaku)
                $table->string('unit', 20)->nullable(); // g/L, mL/L, µm, pH, °C, %
                $table->text('notes')->nullable(); // Catatan khusus
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['line_code', 'process_group', 'is_active'], 'sa_sched_line_group_active_idx');
                $table->index(['line_code', 'is_active', 'sort_order']);
            });
        }

        // 2. Item/jadwal harian yang di-generate (instance)
        if (! Schema::hasTable('solution_analysis_items')) {
            Schema::create('solution_analysis_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('solution_analysis_schedule_id')->constrained('solution_analysis_schedules')->cascadeOnDelete();
                $table->date('test_date')->index();
                $table->string('shift', 20)->nullable(); // Shift 1, Shift 2, Shift 3, atau All
                $table->string('status', 20)->default('pending'); // pending, done, skipped, overdue
                $table->decimal('actual_value', 12, 4)->nullable(); // Hasil pengukuran aktual
                $table->string('verdict', 10)->nullable(); // pass, fail, warning
                $table->text('notes')->nullable(); // Catatan pelaksanaan
                $table->timestamp('executed_at')->nullable();
                $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();

                $table->index(['test_date', 'status']);
                $table->index(['solution_analysis_schedule_id', 'test_date'], 'sa_items_sched_test_date_idx');
                $table->unique(['solution_analysis_schedule_id', 'test_date', 'shift'], 'sa_items_sched_date_shift_uniq');
            });
        }

        // 3. Mapping ke tabel inspeksi project_epindo (untuk sinkronisasi hasil)
        if (! Schema::hasTable('solution_analysis_erp_mapping')) {
            Schema::create('solution_analysis_erp_mapping', function (Blueprint $table) {
                $table->id();
                $table->foreignId('solution_analysis_schedule_id')->constrained('solution_analysis_schedules', 'id', 'sa_erp_map_sched_fk')->cascadeOnDelete();
                $table->string('erp_table', 60); // inspeksi_pz6, inspeksi_nikel, hasil_analisa, item_hasil_analisa
                $table->string('erp_column', 60); // Kolom di tabel ERP (mis. zn_concentration, ph_value, oil_content)
                $table->string('erp_line_code', 10); // Kode line di ERP (PZ6, PN1, PHC1, dll.)
                $table->string('transform_type', 30)->nullable(); // direct, formula, lookup
                $table->string('transform_expression', 255)->nullable(); // Ekspresi transformasi (mis. "*1000", "ROUND(value,2)")
                $table->boolean('is_primary')->default(false); // Primary mapping untuk auto-sync
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['solution_analysis_schedule_id', 'is_primary'], 'sa_erp_map_sched_primary_idx');
            });
        }

        // 4. Log sinkronisasi dari ERP
        if (! Schema::hasTable('solution_analysis_sync_logs')) {
            Schema::create('solution_analysis_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('solution_analysis_schedule_id')->nullable()->constrained('solution_analysis_schedules', 'id', 'sa_sync_sched_fk')->nullOnDelete();
                $table->string('erp_table', 60);
                $table->string('erp_line_code', 10);
                $table->date('data_date');
                $table->string('status', 20)->default('success'); // success, partial, failed
                $table->integer('records_read')->default(0);
                $table->integer('records_synced')->default(0);
                $table->integer('records_failed')->default(0);
                $table->json('error_details')->nullable();
                $table->timestamp('synced_at')->useCurrent();
                $table->timestamps();

                $table->index(['erp_table', 'erp_line_code', 'data_date'], 'sa_sync_erp_date_idx');
                $table->index(['solution_analysis_schedule_id', 'synced_at'], 'sa_sync_sched_synced_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('solution_analysis_sync_logs');
        Schema::dropIfExists('solution_analysis_erp_mapping');
        Schema::dropIfExists('solution_analysis_items');
        Schema::dropIfExists('solution_analysis_schedules');
    }
};
