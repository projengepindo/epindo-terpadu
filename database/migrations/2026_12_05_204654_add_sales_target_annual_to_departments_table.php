<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            // Target penjualan tahunan (Rp) yang ditetapkan divisi/departemen Marketing
            // di awal tahun, lalu dibagi ke masing-masing bulan.
            $table->decimal('sales_target_annual', 15, 2)->nullable()->after('head_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('sales_target_annual');
        });
    }
};
