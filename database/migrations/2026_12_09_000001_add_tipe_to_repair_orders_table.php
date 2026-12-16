<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('repair_orders', 'tipe')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->string('tipe', 40)->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('repair_orders', 'tipe')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->dropColumn('tipe');
            });
        }
    }
};
