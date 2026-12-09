<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabel Budget per Departemen (dengan TTD Berjenjang: Pembuat -> Kepala Divisi -> Direksi)
        Schema::create('procurement_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('budget_number', 60)->unique();
            $table->string('departemen', 80)->index();
            $table->unsignedTinyInteger('periode_bulan');
            $table->unsignedSmallInteger('periode_tahun');
            $table->string('status', 30)->default('draft')->index(); // draft | signed_maker | signed_divhead | approved | rejected
            $table->decimal('total_budget', 16, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('maker_name', 120)->nullable();
            $table->timestamp('maker_signed_at')->nullable();
            $table->foreignId('divhead_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('divhead_name', 120)->nullable();
            $table->timestamp('divhead_signed_at')->nullable();
            $table->foreignId('director_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('director_name', 120)->nullable();
            $table->timestamp('director_signed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_budget_id')->constrained('procurement_budgets')->cascadeOnDelete();
            $table->string('nama_barang');
            $table->string('spesifikasi')->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty_budget', 12, 2);
            $table->decimal('qty_used_pp', 12, 2)->default(0);
            $table->decimal('harga_estimasi', 14, 2)->default(0);
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        // 2. Permintaan Pembelian (PP) dari Budget Terapproval, wajib Tanggal Pemakaian
        Schema::create('procurement_pps', function (Blueprint $table) {
            $table->id();
            $table->string('pp_number', 60)->unique();
            $table->foreignId('procurement_budget_id')->constrained('procurement_budgets')->cascadeOnDelete();
            $table->string('departemen', 80)->index();
            $table->date('tanggal_pp');
            $table->date('tanggal_pemakaian');
            $table->string('status', 30)->default('open')->index(); // open | partial_po | full_po | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_pp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_pp_id')->constrained('procurement_pps')->cascadeOnDelete();
            $table->foreignId('procurement_budget_item_id')->constrained('procurement_budget_items')->cascadeOnDelete();
            $table->string('nama_barang');
            $table->string('spesifikasi')->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty_pp', 12, 2);
            $table->decimal('qty_po', 12, 2)->default(0); // terakumulasi saat dibagi/digabung ke PO
            $table->decimal('harga_estimasi', 14, 2)->default(0);
            $table->date('tanggal_pemakaian');
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        // 3. Purchase Order (P/O) oleh Purchasing — mendukung Split (1 PP -> banyak PO) & Merge (banyak PP -> 1 PO)
        Schema::create('procurement_pos', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 60)->unique();
            $table->foreignId('supplier_id')->nullable()->constrained('procurement_suppliers')->nullOnDelete();
            $table->string('supplier_name');
            $table->date('tanggal_po');
            $table->date('tanggal_kedatangan');
            $table->string('status', 30)->default('issued')->index(); // issued | partial_received | received_warehouse | completed
            $table->decimal('total_po', 16, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_po_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_po_id')->constrained('procurement_pos')->cascadeOnDelete();
            $table->foreignId('procurement_pp_item_id')->constrained('procurement_pp_items')->cascadeOnDelete();
            $table->string('nama_barang');
            $table->string('spesifikasi')->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty_po', 12, 2);
            $table->decimal('qty_received_warehouse', 12, 2)->default(0);
            $table->decimal('qty_accepted_user', 12, 2)->default(0);
            $table->decimal('harga_satuan', 14, 2)->default(0);
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->date('tanggal_kedatangan');
            $table->timestamps();
        });

        // 4. Penerimaan Gudang & Pemeriksaan/Serah Terima ke User Pembuat PP
        Schema::create('procurement_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 60)->unique();
            $table->foreignId('procurement_po_id')->constrained('procurement_pos')->cascadeOnDelete();
            $table->string('no_sj_supplier', 100)->nullable();
            $table->date('tanggal_terima_gudang');
            $table->string('status', 40)->default('waiting_user_check')->index(); // waiting_user_check | accepted_by_user | rejected_by_user
            $table->foreignId('warehouse_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('warehouse_pic', 120)->nullable();
            $table->foreignId('user_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_checker_name', 120)->nullable();
            $table->timestamp('user_checked_at')->nullable();
            $table->text('catatan_gudang')->nullable();
            $table->text('catatan_user')->nullable();
            $table->timestamps();
        });

        Schema::create('procurement_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_receipt_id')->constrained('procurement_receipts')->cascadeOnDelete();
            $table->foreignId('procurement_po_item_id')->constrained('procurement_po_items')->cascadeOnDelete();
            $table->string('nama_barang');
            $table->string('spesifikasi')->nullable();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty_diterima', 12, 2);
            $table->string('hasil_cek_user', 30)->default('pending'); // pending | sesuai | tidak_sesuai
            $table->timestamps();
        });

        // 5. Stok Barang Non-Chemical (terbentuk setelah User menerima & menyetujui barang, berkurang saat dipakai)
        Schema::create('procurement_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('kode_barang', 40)->unique();
            $table->string('nama_barang');
            $table->string('spesifikasi')->nullable();
            $table->string('departemen', 80)->index();
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('stok_aktual', 12, 2)->default(0);
            $table->decimal('qty_min', 12, 2)->default(0);
            $table->decimal('harga_terakhir', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_stock_id')->constrained('procurement_stocks')->cascadeOnDelete();
            $table->string('type', 20)->index(); // in | out
            $table->decimal('qty', 12, 2);
            $table->decimal('stok_sebelum', 12, 2)->default(0);
            $table->decimal('stok_sesudah', 12, 2)->default(0);
            $table->date('tanggal');
            $table->string('reference_no', 100)->nullable();
            $table->string('pemakai', 120)->nullable();
            $table->string('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_stock_movements');
        Schema::dropIfExists('procurement_stocks');
        Schema::dropIfExists('procurement_receipt_items');
        Schema::dropIfExists('procurement_receipts');
        Schema::dropIfExists('procurement_po_items');
        Schema::dropIfExists('procurement_pos');
        Schema::dropIfExists('procurement_pp_items');
        Schema::dropIfExists('procurement_pps');
        Schema::dropIfExists('procurement_budget_items');
        Schema::dropIfExists('procurement_budgets');
    }
};
