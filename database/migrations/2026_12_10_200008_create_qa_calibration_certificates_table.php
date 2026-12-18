<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_calibration_certificates')) {
            Schema::create('qa_calibration_certificates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_calibration_record_id')->constrained('qa_calibration_records')->cascadeOnDelete();
                $table->string('certificate_no'); // Nomor sertifikat lab
                $table->string('lab_name'); // Nama laboratorium eksternal
                $table->string('certificate_file_path')->nullable(); // Path file sertifikat
                $table->date('issue_date'); // Tanggal terbit
                $table->date('expiry_date')->nullable(); // Tanggal kadaluarsa
                $table->timestamps();

                $table->unique('certificate_no');
                $table->index(['qa_calibration_record_id', 'issue_date'], 'qa_cal_cert_record_issue_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_calibration_certificates');
    }
};
