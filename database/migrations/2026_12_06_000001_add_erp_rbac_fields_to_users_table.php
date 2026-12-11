<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom RBAC ERP (ISO 9001). Kolom KPI (role, division_id,
        // department_id, last_login_at, is_active) sudah ada.
        // department_label menyimpan label bebas ERP ("Line PZIR", "GA"),
        // sedangkan department_id menyimpan relasi terstruktur KPI.
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'department_label')) {
                $table->string('department_label', 120)->default('Produksi')->after('department_id');
            }
            if (! Schema::hasColumn('users', 'production_line')) {
                $table->string('production_line', 30)->nullable()->index()->after('department_label');
            }
            if (! Schema::hasColumn('users', 'role_title')) {
                $table->string('role_title', 120)->default('Staff')->after('production_line');
            }
            if (! Schema::hasColumn('users', 'level')) {
                $table->unsignedTinyInteger('level')->default(1)->index()->after('role_title');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['department_label', 'production_line', 'role_title', 'level']);
        });
    }
};
