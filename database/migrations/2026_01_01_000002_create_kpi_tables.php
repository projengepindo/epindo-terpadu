<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 20)->default('open')->index();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('perspective', 30)->default('internal');
            $table->string('unit', 30)->default('%');
            $table->string('polarity', 20)->default('max');
            $table->decimal('weight', 6, 2)->default(0);
            $table->decimal('default_target', 15, 4)->nullable();
            $table->decimal('cap_percent', 6, 2)->default(120);
            $table->string('frequency', 20)->default('monthly');
            $table->string('data_source', 20)->default('manual');
            $table->string('formula_note', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['department_id', 'code']);
        });

        Schema::create('kpi_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kpi_period_id')->constrained()->cascadeOnDelete();
            $table->decimal('target_value', 15, 4);
            $table->timestamps();

            $table->unique(['kpi_id', 'kpi_period_id']);
        });

        Schema::create('kpi_actuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kpi_period_id')->constrained()->cascadeOnDelete();
            $table->decimal('actual_value', 15, 4)->nullable();
            $table->text('note')->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(['kpi_id', 'kpi_period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_actuals');
        Schema::dropIfExists('kpi_targets');
        Schema::dropIfExists('kpis');
        Schema::dropIfExists('kpi_periods');
    }
};
