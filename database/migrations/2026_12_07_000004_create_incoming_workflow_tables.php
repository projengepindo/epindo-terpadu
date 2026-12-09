<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('incoming_number', 60)->unique();
            $table->string('no_sj_customer', 100)->index();
            $table->date('tgl_sj_customer');
            $table->date('tgl_input');
            $table->unsignedInteger('input_delay_workdays')->default(0);
            $table->boolean('is_late_input')->default(false)->index(); // > 1 hari kerja => kinerja tim incoming tidak bagus
            $table->string('no_po_customer', 100)->nullable();
            $table->string('customer', 150)->index();
            $table->string('nama_part');
            $table->string('satuan', 30)->default('Pcs');
            $table->decimal('qty_sj', 12, 2);
            $table->decimal('qty_aktual', 12, 2)->nullable();
            $table->boolean('verified_part_match')->default(false);
            $table->string('verifikasi_catatan')->nullable();
            $table->string('standar_line', 20)->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
            $table->boolean('perlu_buffing')->default(false)->index();
            $table->string('status', 40)->default('pending_verification')->index();
            // pending_verification -> ready_for_production | ready_for_subcon_buffing -> at_subcon_buffing -> waiting_buffing_inspection -> completed_ok | ng_material
            $table->string('subcon_name', 150)->nullable();
            $table->string('no_sj_subcon_out', 100)->nullable();
            $table->date('tgl_kirim_subcon')->nullable();
            $table->string('no_sj_subcon_in', 100)->nullable();
            $table->date('tgl_kembali_subcon')->nullable();
            $table->unsignedInteger('buffing_cycle')->default(0);
            $table->decimal('qty_in_buffing', 12, 2)->default(0);
            $table->decimal('qty_ok_total', 12, 2)->default(0);
            $table->decimal('qty_ng_material_total', 12, 2)->default(0);
            $table->string('pic_incoming', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('incoming_check_cards', function (Blueprint $table) {
            $table->id();
            $table->string('card_number', 60)->unique();
            $table->foreignId('incoming_receipt_id')->constrained('incoming_receipts')->cascadeOnDelete();
            $table->string('card_type', 20)->index(); // OK | NG | NG_MATERIAL
            $table->string('line_code', 20)->index();
            $table->string('nama_part');
            $table->decimal('qty', 12, 2);
            $table->string('satuan', 30)->default('Pcs');
            $table->unsignedInteger('buffing_cycle')->default(0);
            $table->string('status', 30)->default('ready_loading')->index(); // ready_loading | loaded | returned_to_subcon | scrapped
            $table->string('inspector_name', 120)->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('incoming_buffing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incoming_receipt_id')->constrained('incoming_receipts')->cascadeOnDelete();
            $table->unsignedInteger('cycle_no')->default(1);
            $table->string('action', 30); // send_subcon | return_subcon | inspect_ok | inspect_ng_rework | inspect_ng_material
            $table->string('subcon_name', 150)->nullable();
            $table->string('no_sj_subcon', 100)->nullable();
            $table->decimal('qty', 12, 2);
            $table->string('pic_name', 120)->nullable();
            $table->string('notes')->nullable();
            $table->date('tanggal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_buffing_logs');
        Schema::dropIfExists('incoming_check_cards');
        Schema::dropIfExists('incoming_receipts');
    }
};
