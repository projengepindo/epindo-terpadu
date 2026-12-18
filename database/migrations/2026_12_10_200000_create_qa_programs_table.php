<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_programs')) {
            Schema::create('qa_programs', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique()->index(); // sst, cass, thickness, kalibrasi_internal, kalibrasi_eksternal
                $table->string('name'); // Nama program uji
                $table->string('frequency'); // harian, bulanan, 3_bulan, 6_bulan, sesuai_interval
                $table->text('rule_generate')->nullable(); // Aturan generate jadwal
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['code', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_programs');
    }
};
