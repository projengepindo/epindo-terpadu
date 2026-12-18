<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_calibration_records')) {
            Schema::create('qa_calibration_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_calibration_tool_id')->constrained('qa_calibration_tools')->cascadeOnDelete();
                $table->enum('calibration_type', ['internal', 'external']);
                $table->string('certificate_no')->nullable(); // Nomor sertifikat
                $table->timestamp('calibrated_at'); // Waktu kalibrasi dilakukan
                $table->date('next_due_date'); // Jatuh tempo berikutnya
                $table->enum('result', ['pass', 'fail']);
                $table->decimal('measured_value', 10, 2)->nullable(); // Nilai pengukuran
                $table->text('notes')->nullable();
                $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                // Nama indeks dibuat eksplisit: nama otomatis melewati batas 64 karakter MySQL.
                $table->index(['qa_calibration_tool_id', 'calibrated_at'], 'qa_cal_rec_tool_calibrated_idx');
                $table->index(['calibration_type', 'result'], 'qa_cal_rec_type_result_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_calibration_records');
    }
};
