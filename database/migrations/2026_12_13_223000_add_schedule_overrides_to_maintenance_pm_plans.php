<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('maintenance_pm_plans', 'schedule_overrides')) {
            Schema::table('maintenance_pm_plans', function (Blueprint $table) {
                $table->json('schedule_overrides')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        Schema::table('maintenance_pm_plans', function (Blueprint $table) {
            $table->dropColumn('schedule_overrides');
        });
    }
};
