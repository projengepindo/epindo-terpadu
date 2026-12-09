<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Preventive Maintenance (PM).
 *
 * 1. maintenance_machines       → Master mesin + line produksi
 * 2. maintenance_pm_plans        → Rencana/jadwal PM per mesin (frekuensi, checklist, PIC)
 * 3. maintenance_pm_executions   → Hasil eksekusi PM terjadwal (untuk KPI MNT-01)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_machines', function (Blueprint $table) {
            $table->id();
            $table->string('line_code', 20)->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
            $table->string('code')->unique(); // Kode mesin internal EPINDO
            $table->string('name'); // Nama mesin
            $table->string('category')->default('Produksi'); // Produksi / Bak / Jig / Crane / Utilitas
            $table->string('location')->nullable(); // Posisi / area mesin
            $table->string('manufacturer')->nullable(); // Merk / tipe
            $table->string('serial_number')->nullable(); // No. seri / no. unit
            $table->year('installed_year')->nullable(); // Tahun pasang
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['line_code', 'is_active']);
        });

        Schema::create('maintenance_pm_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_machine_id')->constrained('maintenance_machines')->cascadeOnDelete();
            $table->string('name'); // Nama kegiatan PM
            $table->string('frequency')->default('Mingguan'); // Harian, Mingguan, Bulanan, Triwulan, Tahunan
            $table->unsignedSmallInteger('frequency_days')->default(7); // Interval dalam hari
            $table->json('checklist')->nullable(); // Daftar item pemeriksaan
            $table->string('pic_name')->nullable(); // PIC penanggung jawab
            $table->decimal('estimated_hours', 8, 2)->default(0); // Estimasi jam pengerjaan
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['maintenance_machine_id', 'is_active']);
        });

        Schema::create('maintenance_pm_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_pm_plan_id')->constrained('maintenance_pm_plans')->cascadeOnDelete();
            $table->foreignId('maintenance_machine_id')->constrained('maintenance_machines')->cascadeOnDelete();
            $table->string('line_code', 20)->index();
            $table->date('scheduled_date')->index(); // Tanggal PM terjadwal
            $table->date('execution_date')->nullable(); // Tanggal pelaksanaan aktual
            $table->enum('status', ['selesai', 'sebagian', 'terlambat', 'tidak_dilakukan'])->default('selesai');
            $table->json('checklist_result')->nullable(); // Hasil per item checklist
            $table->text('findings')->nullable(); // Temuan / cacat
            $table->text('action_taken')->nullable(); // Tindakan perbaikan
            $table->string('executor_name')->nullable(); // Pelaksana
            $table->string('verified_by')->nullable(); // Verifikator
            $table->date('verified_at')->nullable();
            $table->decimal('actual_hours', 8, 2)->default(0); // Jam pengerjaan aktual
            $table->decimal('downtime_hours', 8, 2)->default(0); // Downtime akibat PM
            $table->timestamps();

            $table->index(['line_code', 'scheduled_date']);
            $table->index(['status', 'scheduled_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_pm_executions');
        Schema::dropIfExists('maintenance_pm_plans');
        Schema::dropIfExists('maintenance_machines');
    }
};
