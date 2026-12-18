<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eng_ai_golden_sets')) {
            Schema::create('eng_ai_golden_sets', function (Blueprint $table) {
                $table->id();
                $table->text('question');
                $table->string('category', 50)->index(); // defect_analysis, parameter_opt, root_cause, maintenance, general
                $table->string('expected_line', 20)->nullable()->index();
                $table->string('expected_source_type', 50)->nullable();
                $table->json('expected_source_ids')->nullable(); // daftar id EngAiDocument yang harus ditemukan
                $table->json('expected_keywords')->nullable(); // kata kunci yang harus muncul dalam jawaban
                $table->text('expected_answer')->nullable(); // jawaban referensi (untuk evaluasi LLM nanti)
                $table->string('difficulty', 20)->default('medium'); // easy, medium, hard
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eng_ai_golden_sets');
    }
};
