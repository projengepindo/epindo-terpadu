<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_metric_mappings', function (Blueprint $table) {
            $table->string('source_type', 20)->default('sql')->after('kpi_id')->index();
            $table->string('api_endpoint', 60)->nullable()->after('source_type');
            $table->string('api_scope', 20)->nullable()->after('api_endpoint');
            $table->string('api_line', 20)->nullable()->after('api_scope');
            $table->string('api_field', 100)->nullable()->after('api_line');
            $table->string('api_aggregate', 20)->nullable()->after('api_field');
        });
    }

    public function down(): void
    {
        Schema::table('erp_metric_mappings', function (Blueprint $table) {
            $table->dropColumn([
                'source_type', 'api_endpoint', 'api_scope',
                'api_line', 'api_field', 'api_aggregate',
            ]);
        });
    }
};
