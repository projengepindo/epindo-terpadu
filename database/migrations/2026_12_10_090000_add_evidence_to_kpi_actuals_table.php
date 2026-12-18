<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('kpi_actuals', 'evidence_path')) {
            Schema::table('kpi_actuals', function (Blueprint $table) {
                $table->string('evidence_path')->nullable()->after('note');
                $table->string('evidence_name')->nullable()->after('evidence_path');
            });
        }
    }

    public function down(): void
    {
        Schema::table('kpi_actuals', function (Blueprint $table) {
            $table->dropColumn(['evidence_path', 'evidence_name']);
        });
    }
};
