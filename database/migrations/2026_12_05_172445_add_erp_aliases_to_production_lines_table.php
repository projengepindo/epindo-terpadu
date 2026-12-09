<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('production_lines', function (Blueprint $table) {
            // Alias kode line pada database induk, mis. PHC => ["PHC", "PHC1"].
            $table->json('erp_aliases')->nullable()->after('erp_code');
        });

        // Selaraskan data yang sudah ada dengan peta line di config/epindo.php.
        foreach (config('epindo.lines', []) as $code => $line) {
            DB::table('production_lines')
                ->where('code', $code)
                ->update([
                    'erp_code' => $line['erp_code'] ?? $code,
                    'erp_aliases' => json_encode($line['aliases'] ?? [$code]),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('production_lines', function (Blueprint $table) {
            $table->dropColumn('erp_aliases');
        });
    }
};
