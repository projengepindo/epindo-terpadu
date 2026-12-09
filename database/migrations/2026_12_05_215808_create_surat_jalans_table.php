<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surat_jalans', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique()->index(); // Nomor surat jalan
            $table->date('date'); // Tanggal surat jalan
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete(); // Part yang dikirim
            $table->unsignedBigInteger('customer_id')->nullable(); // Customer tujuan (mstcustomer.cus_id)
            $table->decimal('quantity_dm2', 12, 4)->default(0); // Kuantitas dalam dm²
            $table->decimal('quantity_units', 12, 2)->default(0); // Kuantitas dalam unit
            $table->string('barcode')->unique()->index(); // Kode barcode surat jalan
            $table->enum('status', ['draft', 'sent', 'returned', 'invoiced'])->default('draft'); // draft=belum dikirim, sent=terkirim, returned=dikembalikan, invoiced=sudah diterbitkan invoice
            $table->date('returned_date')->nullable(); // Tanggal surat jalan dikembalikan oleh customer
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete(); // Operator incoming yang membuat
            $table->foreignId('production_trial_id')->nullable()->constrained('production_trials')->nullOnDelete(); // Link ke trial jika part baru
            $table->timestamps();

            $table->index(['status', 'date']);
            $table->index('part_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_jalans');
    }
};
