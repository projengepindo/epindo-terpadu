<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique()->index(); // Kode part internal EPINDO
            $table->string('name'); // Nama part
            $table->unsignedBigInteger('customer_id')->nullable(); // Customer pemilik material (mstcustomer.cus_id)
            $table->string('customer_part_code')->nullable(); // Kode part dari customer
            $table->decimal('dm2_per_unit', 12, 4)->default(0); // Luas permukaan per unit (dm²)
            $table->enum('status', ['trial', 'continue', 'discontinue'])->default('trial'); // trial=baru, continue=reguler, discontinue=tidak aktif
            $table->date('trial_date')->nullable(); // Tanggal trial pertama
            $table->date('regular_date')->nullable(); // Tanggal jadi part reguler (continue)
            $table->date('discontinue_date')->nullable(); // Tanggal dinyatakan discontinue
            $table->text('discontinue_reason')->nullable(); // Alasan discontinue
            $table->foreignId('discontinued_by')->nullable()->constrained('users')->nullOnDelete(); // Staff marketing yang nonaktifkan
            $table->integer('months_inactive')->default(0); // Jumlah bulan tidak ada aktivitas (untuk auto-discontinue 6 bulan)
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['status', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
