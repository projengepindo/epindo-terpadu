<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('marketing_new_parts', 'material_cost')) {
            Schema::table('marketing_new_parts', function (Blueprint $table) {
                // Additional costing fields
                $table->decimal('material_cost', 14, 2)->nullable()->after('harga_hitung');
                $table->decimal('labor_cost', 14, 2)->nullable()->after('material_cost');
                $table->decimal('overhead_cost', 14, 2)->nullable()->after('labor_cost');
                $table->decimal('profit_margin', 5, 2)->nullable()->after('overhead_cost'); // percentage

                // Additional tracking fields
                $table->string('pic_engineering', 100)->nullable()->after('catatan_engineering');
                $table->string('pic_marketing', 100)->nullable()->after('pic_engineering');
                $table->date('tgl_target_approval')->nullable()->after('tgl_approval_customer');
                $table->string('rejection_reason')->nullable()->after('approval_customer');

                // Technical specifications
                $table->decimal('berat_kg', 10, 3)->nullable()->after('luas_dm2');
                $table->string('material_grade', 60)->nullable()->after('berat_kg');
                $table->string('surface_treatment', 80)->nullable()->after('material_grade');
                $table->string('tolerance', 60)->nullable()->after('surface_treatment');

                // Production info
                $table->foreignId('production_line_id')->nullable()->after('standar_line')->constrained('production_lines')->nullOnDelete();
                $table->unsignedSmallInteger('cavity')->nullable()->after('production_line_id');
                $table->decimal('cycle_time_sec', 8, 2)->nullable()->after('cavity');

                // Status tracking
                $table->boolean('is_urgent')->default(false)->after('stage');
                $table->text('catatan_internal')->nullable()->after('is_urgent');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketing_new_parts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_line_id');
            $table->dropColumn([
                'material_cost',
                'labor_cost',
                'overhead_cost',
                'profit_margin',
                'pic_engineering',
                'pic_marketing',
                'tgl_target_approval',
                'rejection_reason',
                'berat_kg',
                'material_grade',
                'surface_treatment',
                'tolerance',
                'cavity',
                'cycle_time_sec',
                'is_urgent',
                'catatan_internal',
            ]);
        });
    }
};
