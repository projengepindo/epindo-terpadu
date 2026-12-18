<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_rotation_pointers')) {
            Schema::create('qa_rotation_pointers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_program_id')->constrained('qa_programs')->cascadeOnDelete();
                $table->foreignId('qa_color_group_id')->constrained('qa_color_groups')->cascadeOnDelete();
                $table->unsignedInteger('rotation_index')->default(0); // Pointer part dalam pool rotasi
                $table->timestamp('last_rotated_at')->nullable();
                $table->timestamps();

                $table->unique(['qa_program_id', 'qa_color_group_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_rotation_pointers');
    }
};
