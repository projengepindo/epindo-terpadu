<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_lines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('erp_code', 30)->nullable();
            $table->string('description')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('kpis', function (Blueprint $table) {
            $table->foreignId('production_line_id')
                ->nullable()
                ->after('department_id')
                ->constrained()
                ->nullOnDelete();
        });

        Schema::create('erp_metric_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 60)->unique();
            $table->text('description')->nullable();
            $table->string('unit', 30)->nullable();
            $table->json('numerator');
            $table->json('denominator')->nullable();
            $table->string('result_type', 20)->default('value');
            $table->decimal('result_multiplier', 18, 6)->default(1);
            $table->decimal('result_divisor', 18, 6)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->decimal('last_value', 20, 4)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_metric_mappings');

        Schema::table('kpis', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_line_id');
        });

        Schema::dropIfExists('production_lines');
    }
};
