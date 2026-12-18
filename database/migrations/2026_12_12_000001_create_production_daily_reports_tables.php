<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('production_daily_reports')) {
            Schema::create('production_daily_reports', function (Blueprint $table) {
                $table->id();
                $table->date('report_date');
                $table->string('line', 20);
                $table->string('shift_code', 40)->nullable();
                $table->string('supervisor_name', 120)->nullable();

                $table->decimal('planning_pcs', 14, 2)->default(0);
                $table->decimal('planning_dm', 14, 2)->default(0);
                $table->decimal('actual_pcs', 14, 2)->default(0);
                $table->decimal('actual_dm', 14, 2)->default(0);
                $table->decimal('rm_available_pcs', 14, 2)->default(0);
                $table->decimal('rm_available_dm', 14, 2)->default(0);

                $table->decimal('mp_count', 8, 2)->default(0);
                $table->decimal('work_hours', 8, 2)->default(0);

                $table->decimal('inspection_dm', 14, 2)->default(0);
                $table->decimal('ng_dm', 14, 2)->default(0);
                $table->decimal('ng_pct', 8, 3)->default(0);

                $table->decimal('productivity_dmh', 12, 2)->default(0);
                $table->decimal('productivity_target', 12, 2)->default(0);

                $table->decimal('chemical_compliance_pct', 8, 2)->default(0);
                $table->decimal('parameter_compliance_pct', 8, 2)->default(0);
                $table->text('chemical_note')->nullable();
                $table->text('parameter_note')->nullable();
                $table->text('notes')->nullable();

                $table->string('source', 20)->default('manual');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['report_date', 'line']);
                $table->index(['line', 'report_date']);
            });
        }

        if (! Schema::hasTable('production_daily_chemical_checks')) {
            Schema::create('production_daily_chemical_checks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('production_daily_reports')->cascadeOnDelete();
                $table->string('process', 120)->nullable();
                $table->string('chemical', 120);
                $table->decimal('std_min', 12, 3)->nullable();
                $table->decimal('std_max', 12, 3)->nullable();
                $table->decimal('actual_value', 12, 3)->nullable();
                $table->string('unit', 20)->nullable();
                $table->string('status', 20)->default('ok');
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('production_daily_parameter_checks')) {
            Schema::create('production_daily_parameter_checks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('production_daily_reports')->cascadeOnDelete();
                $table->string('parameter', 120);
                $table->decimal('std_min', 12, 3)->nullable();
                $table->decimal('std_max', 12, 3)->nullable();
                $table->decimal('actual_value', 12, 3)->nullable();
                $table->string('unit', 20)->nullable();
                $table->string('status', 20)->default('ok');
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('production_daily_actions')) {
            Schema::create('production_daily_actions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('production_daily_reports')->cascadeOnDelete();
                $table->text('problem');
                $table->text('activity');
                $table->string('pic_name', 120)->nullable();
                $table->unsignedBigInteger('pic_user_id')->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 20)->default('open');
                $table->unsignedInteger('priority')->default(1);
                $table->date('reminder_sent_on')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'due_date']);
            });
        }

        if (! Schema::hasColumn('meeting_notifications', 'production_action_id')) {
            Schema::table('meeting_notifications', function (Blueprint $table) {
                $table->unsignedBigInteger('production_action_id')->nullable()->after('action_item_id');
                $table->index('production_action_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('meeting_notifications', function (Blueprint $table) {
            $table->dropIndex(['production_action_id']);
            $table->dropColumn('production_action_id');
        });

        Schema::dropIfExists('production_daily_actions');
        Schema::dropIfExists('production_daily_parameter_checks');
        Schema::dropIfExists('production_daily_chemical_checks');
        Schema::dropIfExists('production_daily_reports');
    }
};
