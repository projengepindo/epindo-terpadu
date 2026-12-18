<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_color_groups')) {
            Schema::create('qa_color_groups', function (Blueprint $table) {
                $table->id();
                $table->string('line_code', 20)->index(); // PZ6, PZIR, PBR, PEN
                $table->string('group_name', 50); // Blue, Yellow, Black, Black Iron, Yellow Iron, Nimuden, Hessonic, Tanpa Warna, Hard Chrome
                $table->boolean('is_active')->default(true);
                $table->unsignedTinyInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['line_code', 'group_name']);
                $table->index(['line_code', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_color_groups');
    }
};
