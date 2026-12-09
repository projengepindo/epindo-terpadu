<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surat_jalan_id')->constrained('surat_jalans')->cascadeOnDelete(); // Surat jalan asli
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete(); // Part yang dikembalikan
            $table->date('return_date'); // Tanggal retur diterima
            $table->decimal('quantity_dm2', 12, 4)->default(0); // Kuantitas retur dalam dm²
            $table->decimal('quantity_units', 12, 2)->default(0); // Kuantitas retur dalam unit
            $table->string('barcode')->unique()->index(); // Kode barcode kartu part return
            $table->enum('ng_type', ['coating', 'thickness', 'adhesion', 'appearance', 'dimension', 'other'])->nullable(); // Jenis NG
            $table->text('ng_description')->nullable(); // Deskripsi kerusakan
            $table->enum('status', ['received', 'inspected', 'reworked', 'scrapped', 'credited'])->default('received');
            $table->foreignId('received_by')->constrained('users')->cascadeOnDelete(); // Operator incoming yang terima retur
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete(); // Operator inspeksi retur
            $table->date('inspected_date')->nullable(); // Tanggal inspeksi retur
            $table->timestamps();

            $table->index(['status', 'return_date']);
            $table->index('part_id');
            $table->index('ng_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_returns');
    }
};
