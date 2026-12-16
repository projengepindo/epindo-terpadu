<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings_audits', function (Blueprint $table) {
            if (! Schema::hasColumn('meetings_audits', 'attachment_path')) {
                $table->string('attachment_path', 255)->nullable()->after('notes_for_customer');
            }
            if (! Schema::hasColumn('meetings_audits', 'attachment_original_name')) {
                $table->string('attachment_original_name', 255)->nullable()->after('attachment_path');
            }
            if (! Schema::hasColumn('meetings_audits', 'confirmed_by_creator_at')) {
                $table->timestamp('confirmed_by_creator_at')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('meetings_audits', function (Blueprint $table) {
            $cols = array_filter(
                ['attachment_path', 'attachment_original_name', 'confirmed_by_creator_at'],
                fn (string $c) => Schema::hasColumn('meetings_audits', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
