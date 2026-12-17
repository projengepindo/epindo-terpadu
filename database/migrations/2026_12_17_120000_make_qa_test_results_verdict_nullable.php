<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_test_results') && Schema::hasColumn('qa_test_results', 'verdict')) {
            Schema::table('qa_test_results', function (Blueprint $table) {
                $table->string('verdict', 20)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Biarkan nullable agar data In Progress yang belum punya judgement tetap aman.
    }
};
