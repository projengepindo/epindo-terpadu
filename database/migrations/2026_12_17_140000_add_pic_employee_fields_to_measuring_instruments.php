<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measuring_instruments', function (Blueprint $table) {
            if (! Schema::hasColumn('measuring_instruments', 'pic_employee_id')) {
                $table->unsignedBigInteger('pic_employee_id')->nullable()->after('pic_user_id')->index();
            }
            if (! Schema::hasColumn('measuring_instruments', 'pic_nik')) {
                $table->string('pic_nik', 30)->nullable()->after('pic_employee_id');
            }
            if (! Schema::hasColumn('measuring_instruments', 'pic_name')) {
                $table->string('pic_name', 120)->nullable()->after('pic_nik');
            }
            if (! Schema::hasColumn('measuring_instruments', 'pic_position')) {
                $table->string('pic_position', 80)->nullable()->after('pic_name');
            }
            if (! Schema::hasColumn('measuring_instruments', 'pic_synced_at')) {
                $table->timestamp('pic_synced_at')->nullable()->after('pic_position');
            }
        });
    }

    public function down(): void
    {
        Schema::table('measuring_instruments', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['pic_employee_id', 'pic_nik', 'pic_name', 'pic_position', 'pic_synced_at'],
                fn (string $c) => Schema::hasColumn('measuring_instruments', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
