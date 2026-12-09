<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loading_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('line', 12)->index();
            $table->string('shift_code', 30)->index();
            $table->date('shift_date')->index();
            $table->string('shift_time', 15)->default('06:00:00');
            $table->string('leader_name', 120);
            $table->text('operators_list')->nullable();
            $table->unsignedTinyInteger('jam_kerja')->default(8);
            $table->unsignedSmallInteger('jumlah_mp')->default(10);

            // Targets & Realizations (Hanger & DM)
            $table->decimal('target_hanger', 10, 2)->default(200);
            $table->decimal('target_dm', 14, 2)->default(28000);
            $table->decimal('hasil_loading_hanger', 10, 2)->default(0);
            $table->decimal('hasil_unloading_hanger', 10, 2)->default(0);
            $table->decimal('hasil_loading_dm', 14, 2)->default(0);
            $table->decimal('hasil_unloading_dm', 14, 2)->default(0);
            $table->decimal('loading_mikron', 16, 2)->default(0);

            // Inspection Summary
            $table->decimal('inspeksi_total_dm', 14, 2)->default(0);
            $table->decimal('inspeksi_ok_dm', 14, 2)->default(0);
            $table->decimal('inspeksi_ng_dm', 14, 2)->default(0);
            $table->decimal('ng_pct', 6, 2)->default(0);

            // Planning vs Realization %
            $table->decimal('planning_match_pct', 5, 1)->default(75.0);
            $table->decimal('unplanned_pct', 5, 1)->default(25.0);

            $table->text('catatan_loading')->nullable();
            $table->text('catatan_inspeksi')->nullable();
            $table->text('catatan_planning')->nullable();
            $table->string('status', 25)->default('Selesai'); // Selesai / Belum Diinspeksi
            $table->timestamps();
        });

        Schema::create('loading_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loading_shift_id')->constrained('loading_shifts')->cascadeOnDelete();
            $table->string('line', 12)->index();
            $table->string('material_type', 30)->default('Raw')->index(); // Raw, Trial, Replatting, Striping, Striping Buffing
            $table->boolean('is_planned')->default(true)->index();
            $table->unsignedInteger('id_hanger')->default(1);
            $table->string('cus_code', 30)->index();
            $table->string('nama_part', 200);
            $table->string('warna', 50)->index();
            $table->decimal('mikron', 8, 2)->default(8);
            $table->string('tipe_jig', 50)->nullable();
            $table->string('id_tipe_jig', 30)->nullable();
            $table->string('no_lot', 60)->nullable();
            $table->string('waktu_input_loading', 15)->default('07:00:00');
            $table->decimal('qty_pcs', 12, 2)->default(0);
            $table->decimal('luas_dm', 12, 2)->default(0);
            $table->decimal('mikron_total', 14, 2)->default(0);
            $table->string('subcon', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loading_items');
        Schema::dropIfExists('loading_shifts');
    }
};
