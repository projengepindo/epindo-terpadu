<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('production_trials')) {
            return;
        }

        Schema::create('production_trials', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique()->index(); // Nomor kartu produksi trial
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete(); // Part yang ditrial
            $table->unsignedBigInteger('customer_id')->nullable(); // Customer (mstcustomer.cus_id - ERP only)
            $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete(); // Line produksi
            $table->date('trial_date'); // Tanggal trial
            $table->string('barcode')->unique()->index(); // Kode barcode kartu produksi
            $table->enum('qcpc_status', ['pending', 'passed', 'failed'])->default('pending'); // Status kepatuhan QCPC
            $table->decimal('quantity_dm2', 12, 4)->default(0); // Kuantitas trial dalam dm²
            $table->text('notes')->nullable(); // Catatan trial
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete(); // Engineering yang membuat trial
            $table->timestamps();

            $table->index(['qcpc_status', 'trial_date']);
            $table->index('part_id');
            $table->index('production_line_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_trials');
    }
};
