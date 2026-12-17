<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_test_results')) {
            Schema::table('qa_test_results', function (Blueprint $table) {
                if (! Schema::hasColumn('qa_test_results', 'report_data')) {
                    $table->json('report_data')->nullable()->after('notes');
                }
                if (! Schema::hasColumn('qa_test_results', 'illustration_72h_path')) {
                    $table->string('illustration_72h_path', 255)->nullable()->after('report_data');
                }
                if (! Schema::hasColumn('qa_test_results', 'illustration_240h_path')) {
                    $table->string('illustration_240h_path', 255)->nullable()->after('illustration_72h_path');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('qa_test_results')) {
            Schema::table('qa_test_results', function (Blueprint $table) {
                foreach (['report_data', 'illustration_72h_path', 'illustration_240h_path'] as $col) {
                    if (Schema::hasColumn('qa_test_results', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
