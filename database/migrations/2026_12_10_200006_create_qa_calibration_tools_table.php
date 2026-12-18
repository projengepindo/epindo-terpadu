<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_calibration_tools')) {
            Schema::create('qa_calibration_tools', function (Blueprint $table) {
                $table->id();
                $table->string('tool_code', 50)->unique()->index(); // Kode alat kalibrasi
                $table->string('tool_name'); // Nama alat
                $table->string('tool_type', 50); // Tipe alat (mis. micrometer, salinometer, oven)
                $table->enum('calibration_type', ['internal', 'external']); // Internal atau eksternal
                $table->unsignedTinyInteger('calibration_interval_months'); // 3 atau 6 bulan (internal), sesuai interval (eksternal)
                $table->decimal('tolerance', 10, 2)->nullable(); // Toleransi alat
                $table->timestamp('last_calibrated_at')->nullable(); // Terakhir kalibrasi
                $table->date('next_due_date')->nullable()->index(); // Jatuh tempo kalibrasi berikutnya
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['calibration_type', 'is_active']);
                $table->index(['next_due_date', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_calibration_tools');
    }
};
