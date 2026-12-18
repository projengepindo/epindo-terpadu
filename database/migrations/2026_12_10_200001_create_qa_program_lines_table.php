<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_program_lines')) {
            Schema::create('qa_program_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_program_id')->constrained('qa_programs')->cascadeOnDelete();
                $table->string('line_code', 20)->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['qa_program_id', 'line_code']);
                $table->index(['line_code', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_program_lines');
    }
};
