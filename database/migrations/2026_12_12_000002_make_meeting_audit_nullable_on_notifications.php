<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notifikasi tindak lanjut produksi tidak selalu berasal dari meeting/audit.
        Schema::table('meeting_notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('meeting_audit_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('meeting_notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('meeting_audit_id')->nullable(false)->change();
        });
    }
};
