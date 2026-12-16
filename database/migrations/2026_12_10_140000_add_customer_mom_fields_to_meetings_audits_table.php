<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings_audits', function (Blueprint $table) {
            if (! Schema::hasColumn('meetings_audits', 'customer_name')) {
                $table->string('customer_name', 160)->nullable()->after('auditor_or_leader');
            }
            if (! Schema::hasColumn('meetings_audits', 'customer_attendees')) {
                $table->json('customer_attendees')->nullable()->after('attendees');
            }
            if (! Schema::hasColumn('meetings_audits', 'discussion_sections')) {
                $table->json('discussion_sections')->nullable()->after('summary');
            }
            if (! Schema::hasColumn('meetings_audits', 'notes_for_epindo')) {
                $table->text('notes_for_epindo')->nullable()->after('discussion_sections');
            }
            if (! Schema::hasColumn('meetings_audits', 'notes_for_customer')) {
                $table->text('notes_for_customer')->nullable()->after('notes_for_epindo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('meetings_audits', function (Blueprint $table) {
            $cols = array_filter([
                'customer_name',
                'customer_attendees',
                'discussion_sections',
                'notes_for_epindo',
                'notes_for_customer',
            ], fn ($c) => Schema::hasColumn('meetings_audits', $c));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
