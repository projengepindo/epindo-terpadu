<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

            $table->index(['qa_calibration_tool_id', 'calibrated_at']);
            $table->index(['calibration_type', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_calibration_records');
    }
};
