<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('meetings_audits', 'attendees')) {
            Schema::table('meetings_audits', function (Blueprint $table) {
                $table->json('attendees')->nullable()->after('department_ids');
            });
        }
    }

    public function down(): void
    {
        Schema::table('meetings_audits', function (Blueprint $table) {
            $table->dropColumn('attendees');
        });
    }
};
