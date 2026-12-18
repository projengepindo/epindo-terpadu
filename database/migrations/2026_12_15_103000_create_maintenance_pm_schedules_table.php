<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('maintenance_pm_schedules')) {
            Schema::create('maintenance_pm_schedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('maintenance_pm_plan_id')->constrained('maintenance_pm_plans')->cascadeOnDelete();
                $table->foreignId('maintenance_machine_id')->constrained('maintenance_machines')->cascadeOnDelete();
                $table->string('line_code', 20)->index();
                $table->date('scheduled_date')->index();
                $table->decimal('estimated_hours', 4, 2)->default(0.50);
                $table->boolean('requires_running')->default(false);
                $table->string('pic_name', 120)->nullable();
                $table->string('source', 20)->default('generated'); // generated | manual
                $table->string('generation_batch_id', 36)->nullable()->index();
                $table->text('generation_rules')->nullable();
                $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['maintenance_pm_plan_id', 'scheduled_date'], 'pm_sched_plan_date_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_pm_schedules');
    }
};
