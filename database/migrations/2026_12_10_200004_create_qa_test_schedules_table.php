<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_test_schedules')) {
            Schema::create('qa_test_schedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_program_id')->constrained('qa_programs')->cascadeOnDelete();
                $table->string('line_code', 20)->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
                $table->foreignId('qa_color_group_id')->nullable()->constrained('qa_color_groups')->nullOnDelete();
                $table->string('part_id', 50)->nullable()->index(); // Referensi part_all.part_id (DB induk ERP)
                $table->string('part_name', 100)->nullable();
                $table->date('test_date')->index(); // Tanggal uji harus dilakukan
                $table->date('due_date')->nullable()->index(); // Batas pelaksanaan (CASS: hari kerja terakhir bulan)
                $table->enum('status', ['scheduled', 'done', 'skipped'])->default('scheduled');
                $table->timestamp('executed_at')->nullable();
                $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['qa_program_id', 'line_code', 'test_date']);
                $table->index(['status', 'test_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_test_schedules');
    }
};
