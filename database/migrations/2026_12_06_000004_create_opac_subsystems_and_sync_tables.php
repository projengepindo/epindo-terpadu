<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opac_plans', function (Blueprint $table) {
            $table->unsignedInteger('active_headcount')->default(292)->after('planned_hours_per_month');
            $table->timestamp('last_synced_at')->nullable()->after('active_headcount');
        });

        Schema::create('master_line_metrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('line', 30);
            $table->decimal('jam_kerja_hours', 10, 2)->default(176);
            $table->decimal('abnormality_hours', 10, 2)->default(0);
            $table->unsignedInteger('mtc_repair_cases')->default(0);
            $table->unsignedInteger('mtc_stopline_cases')->default(0);
            $table->decimal('mtc_downtime_hours', 10, 2)->default(0);
            $table->timestamps();

            $table->unique(['year', 'month', 'line']);
        });

        Schema::create('master_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 80)->default('project_epindo');
            $table->unsignedSmallInteger('year')->default(2026);
            $table->string('status', 20)->default('success'); // success, partial, failed
            $table->text('message');
            $table->json('details')->nullable();
            $table->foreignId('synced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('synced_at')->useCurrent();
        });

        // Subsystem 1: Cost Down Program (feeds OPAC Row 3)
        Schema::create('opac_cost_downs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opac_plan_id')->constrained('opac_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month')->index();
            $table->string('line', 30)->default('ALL');
            $table->string('category', 80); // Chemical, Pemakaian Air (DM2/Liter), Listrik/Utility, Material, Lainnya
            $table->string('title', 255);
            $table->decimal('saving_juta', 10, 2)->default(0);
            $table->string('pic_name', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Subsystem 2: Audit 5S Bulanan (feeds OPAC Row 4)
        Schema::create('opac_five_s_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opac_plan_id')->constrained('opac_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month')->index();
            $table->string('line', 30);
            $table->decimal('seiri', 4, 2)->default(4.0);
            $table->decimal('seiton', 4, 2)->default(4.0);
            $table->decimal('seiso', 4, 2)->default(4.0);
            $table->decimal('seiketsu', 4, 2)->default(4.0);
            $table->decimal('shitsuke', 4, 2)->default(4.0);
            $table->decimal('avg_score', 4, 2)->default(4.0);
            $table->string('auditor_name', 120)->nullable();
            $table->text('findings')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['opac_plan_id', 'month', 'line']);
        });

        // Subsystem 3: Safety / K3 Monitoring (feeds OPAC Row 5)
        Schema::create('opac_safety_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opac_plan_id')->constrained('opac_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month')->index();
            $table->string('line', 30);
            $table->unsignedTinyInteger('work_days')->default(22);
            $table->unsignedSmallInteger('incidents_count')->default(0);
            $table->unsignedSmallInteger('near_miss_count')->default(0);
            $table->decimal('apd_compliance_pct', 5, 2)->default(100.00);
            $table->decimal('safety_score_pct', 5, 2)->default(100.00);
            $table->string('pic_name', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['opac_plan_id', 'month', 'line']);
        });

        // Subsystem 4: Suggestion System / SS (feeds OPAC Row 6)
        Schema::create('opac_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opac_plan_id')->constrained('opac_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month')->index();
            $table->string('line', 30);
            $table->string('employee_name', 120);
            $table->string('title', 255);
            $table->string('category', 80)->default('Produktivitas'); // Produktivitas, Kualitas/NG, Safety, 5S, Cost Down
            $table->unsignedInteger('idea_count')->default(1); // Supports single idea or batch monthly count
            $table->string('status', 30)->default('Implemented'); // Submitted, Approved, Implemented
            $table->text('benefit_summary')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opac_suggestions');
        Schema::dropIfExists('opac_safety_records');
        Schema::dropIfExists('opac_five_s_audits');
        Schema::dropIfExists('opac_cost_downs');
        Schema::dropIfExists('master_sync_logs');
        Schema::dropIfExists('master_line_metrics');

        Schema::table('opac_plans', function (Blueprint $table) {
            $table->dropColumn(['active_headcount', 'last_synced_at']);
        });
    }
};
