<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_spareparts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nama_part');
            $table->string('type_part', 100)->nullable();
            $table->string('maker', 80)->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->foreignId('maintenance_machine_id')->nullable()->constrained('maintenance_machines')->nullOnDelete();
            $table->string('line_code', 20)->nullable()->index();
            $table->string('lokasi_rak', 60)->nullable();
            $table->decimal('stok_aktual', 12, 2)->default(0);
            $table->decimal('qty_min', 12, 2)->default(0);
            $table->decimal('qty_max', 12, 2)->nullable();
            $table->decimal('harga_satuan', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('machine_sparepart_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_sparepart_id')->constrained('machine_spareparts')->cascadeOnDelete();
            $table->foreignId('repair_order_id')->nullable()->constrained('repair_orders')->nullOnDelete();
            $table->foreignId('maintenance_machine_id')->nullable()->constrained('maintenance_machines')->nullOnDelete();
            $table->string('type', 20)->index(); // in | out | adjustment
            $table->decimal('qty', 12, 2);
            $table->decimal('stok_sebelum', 12, 2)->default(0);
            $table->decimal('stok_sesudah', 12, 2)->default(0);
            $table->string('reference_no', 100)->nullable();
            $table->date('tanggal')->index();
            $table->string('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('repair_order_spareparts', function (Blueprint $table) {
            $table->foreignId('machine_sparepart_id')->nullable()->after('repair_order_id')
                ->constrained('machine_spareparts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('repair_order_spareparts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('machine_sparepart_id');
        });
        Schema::dropIfExists('machine_sparepart_movements');
        Schema::dropIfExists('machine_spareparts');
    }
};
