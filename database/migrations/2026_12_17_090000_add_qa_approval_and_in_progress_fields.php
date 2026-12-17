<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('qa_test_schedules')) {
            Schema::table('qa_test_schedules', function (Blueprint $table) {
                if (! Schema::hasColumn('qa_test_schedules', 'document_no')) {
                    $table->string('document_no', 50)->nullable()->after('id')->index();
                }
                if (! Schema::hasColumn('qa_test_schedules', 'started_at')) {
                    $table->timestamp('started_at')->nullable()->after('status');
                }
                if (! Schema::hasColumn('qa_test_schedules', 'approval_status')) {
                    $table->string('approval_status', 20)->default('draft')->after('executed_by')->index();
                }
                if (! Schema::hasColumn('qa_test_schedules', 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('qa_test_schedules', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
                if (! Schema::hasColumn('qa_test_schedules', 'is_locked')) {
                    $table->boolean('is_locked')->default(false)->after('approved_at')->index();
                }
            });
        }

        if (Schema::hasTable('solution_analysis_items')) {
            Schema::table('solution_analysis_items', function (Blueprint $table) {
                if (! Schema::hasColumn('solution_analysis_items', 'document_no')) {
                    $table->string('document_no', 50)->nullable()->after('id')->index();
                }
                if (! Schema::hasColumn('solution_analysis_items', 'approval_status')) {
                    $table->string('approval_status', 20)->default('draft')->after('verified_at')->index();
                }
                if (! Schema::hasColumn('solution_analysis_items', 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('solution_analysis_items', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
                if (! Schema::hasColumn('solution_analysis_items', 'is_locked')) {
                    $table->boolean('is_locked')->default(false)->after('approved_at')->index();
                }
            });
        }

        if (Schema::hasTable('meetings_audits')) {
            Schema::table('meetings_audits', function (Blueprint $table) {
                if (! Schema::hasColumn('meetings_audits', 'approval_status')) {
                    $table->string('approval_status', 20)->default('draft')->after('status')->index();
                }
                if (! Schema::hasColumn('meetings_audits', 'approved_by')) {
                    $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('meetings_audits', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('approved_by');
                }
                if (! Schema::hasColumn('meetings_audits', 'is_locked')) {
                    $table->boolean('is_locked')->default(false)->after('approved_at')->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('qa_test_schedules')) {
            Schema::table('qa_test_schedules', function (Blueprint $table) {
                foreach (['approved_by'] as $fk) {
                    if (Schema::hasColumn('qa_test_schedules', $fk)) {
                        $table->dropConstrainedForeignId($fk);
                    }
                }
                foreach (['document_no', 'started_at', 'approval_status', 'approved_at', 'is_locked'] as $col) {
                    if (Schema::hasColumn('qa_test_schedules', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('solution_analysis_items')) {
            Schema::table('solution_analysis_items', function (Blueprint $table) {
                if (Schema::hasColumn('solution_analysis_items', 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                foreach (['document_no', 'approval_status', 'approved_at', 'is_locked'] as $col) {
                    if (Schema::hasColumn('solution_analysis_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('meetings_audits')) {
            Schema::table('meetings_audits', function (Blueprint $table) {
                if (Schema::hasColumn('meetings_audits', 'approved_by')) {
                    $table->dropConstrainedForeignId('approved_by');
                }
                foreach (['approval_status', 'approved_at', 'is_locked'] as $col) {
                    if (Schema::hasColumn('meetings_audits', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
