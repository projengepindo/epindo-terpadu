<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('category', 80)->nullable();
            $table->string('pic_name', 120)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('procurement_requests', function (Blueprint $table) {
            $table->id();
            $table->string('pr_number', 60)->unique();
            $table->string('po_number', 60)->nullable()->index();
            $table->date('tanggal')->index();
            $table->string('departemen', 80)->index();
            $table->string('kategori', 50)->default('Budget'); // Budget | Non Budget | Sparepart | Chemical | Urgent
            $table->foreignId('supplier_id')->nullable()->constrained('procurement_suppliers')->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->string('status', 30)->default('submitted')->index(); // draft | submitted | approved | po_issued | received | rejected
            $table->decimal('total_estimasi', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_request_id')->constrained('procurement_requests')->cascadeOnDelete();
            $table->foreignId('machine_sparepart_id')->nullable()->constrained('machine_spareparts')->nullOnDelete();
            $table->string('nama_barang');
            $table->string('merk', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('ukuran', 100)->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty', 12, 2);
            $table->decimal('harga_satuan', 14, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_request_items');
        Schema::dropIfExists('procurement_requests');
        Schema::dropIfExists('procurement_suppliers');
    }
};
