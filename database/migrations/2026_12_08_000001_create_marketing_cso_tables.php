<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_new_parts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('customer_code', 40)->nullable()->index();
            $table->string('customer_name', 150)->index();
            $table->string('part_name');
            $table->string('part_no', 100)->nullable();
            $table->string('spesifikasi')->nullable();
            $table->string('warna', 60)->nullable();
            $table->decimal('mikron', 8, 2)->default(8);
            $table->decimal('luas_dm2', 10, 4)->default(0);
            $table->string('standar_line', 20)->default('PZ6');
            $table->string('drawing_ref', 150)->nullable();
            $table->date('tgl_terima_gambar');
            $table->decimal('harga_hitung', 14, 2)->nullable();
            $table->string('no_penawaran', 100)->nullable();
            $table->date('tgl_penawaran')->nullable();
            $table->string('hasil_trial_engineering', 20)->default('pending'); // pending | ok | ng
            $table->date('tgl_trial')->nullable();
            $table->string('catatan_engineering')->nullable();
            $table->string('approval_customer', 20)->default('pending'); // pending | approved | rejected
            $table->decimal('harga_approved', 14, 2)->nullable();
            $table->date('tgl_approval_customer')->nullable();
            $table->string('stage', 40)->default('received_drawing')->index();
            // received_drawing -> costing -> quotation_sent -> engineering_trial -> customer_approval -> promoted_regular
            $table->timestamp('promoted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_new_part_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_new_part_id')->constrained('marketing_new_parts')->cascadeOnDelete();
            $table->string('stage', 40);
            $table->string('pic_name', 120)->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('marketing_regular_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_new_part_id')->nullable()->constrained('marketing_new_parts')->nullOnDelete();
            $table->string('part_code', 60)->unique();
            $table->string('customer_code', 40)->nullable()->index();
            $table->string('customer_name', 150);
            $table->string('part_name');
            $table->string('part_no', 100)->nullable();
            $table->string('warna', 60)->nullable();
            $table->decimal('mikron', 8, 2)->default(8);
            $table->decimal('luas_dm2', 10, 4)->default(0);
            $table->string('standar_line', 20)->default('PZ6');
            $table->decimal('harga_regular', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_regular_parts');
        Schema::dropIfExists('marketing_new_part_logs');
        Schema::dropIfExists('marketing_new_parts');
    }
};
