<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Theme hanya relevan untuk baris KPI tertentu; baris sub-sistem
        // (cost_down, 5s, safety, ss) tidak selalu punya theme.
        Schema::table('opac_items', function (Blueprint $table) {
            $table->string('theme', 200)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('opac_items', function (Blueprint $table) {
            $table->string('theme', 200)->nullable(false)->change();
        });
    }
};
