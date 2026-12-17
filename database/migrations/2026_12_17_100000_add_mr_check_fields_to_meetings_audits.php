<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('meetings_audits')) {
            Schema::table('meetings_audits', function (Blueprint $table) {
                if (! Schema::hasColumn('meetings_audits', 'checked_by')) {
                    $table->foreignId('checked_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('meetings_audits', 'checked_at')) {
                    $table->timestamp('checked_at')->nullable()->after('checked_by');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('meetings_audits')) {
            Schema::table('meetings_audits', function (Blueprint $table) {
                if (Schema::hasColumn('meetings_audits', 'checked_by')) {
                    $table->dropConstrainedForeignId('checked_by');
                }
                if (Schema::hasColumn('meetings_audits', 'checked_at')) {
                    $table->dropColumn('checked_at');
                }
            });
        }
    }
};
