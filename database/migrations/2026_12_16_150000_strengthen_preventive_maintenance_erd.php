<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Mesin: jembatan ke production_lines & legacy listmesin_mtc
        if (Schema::hasTable('maintenance_machines')) {
            Schema::table('maintenance_machines', function (Blueprint $table) {
                if (! Schema::hasColumn('maintenance_machines', 'production_line_id') && Schema::hasTable('production_lines')) {
                    $table->foreignId('production_line_id')
                        ->nullable()
                        ->after('line_code')
                        ->constrained('production_lines')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('maintenance_machines', 'erp_listmesin_id')) {
                    $table->unsignedBigInteger('erp_listmesin_id')
                        ->nullable()
                        ->after('code')
                        ->index();
                }
            });
        }

        // 2. Rencana PM: relasi FK PIC ke users
        if (Schema::hasTable('maintenance_pm_plans')) {
            Schema::table('maintenance_pm_plans', function (Blueprint $table) {
                if (! Schema::hasColumn('maintenance_pm_plans', 'pic_user_id') && Schema::hasTable('users')) {
                    $table->foreignId('pic_user_id')
                        ->nullable()
                        ->after('pic_name')
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });
        }

        // 3. Eksekusi PM: relasi ke schedule & users, timestamp verified_at, dan UNIQUE(plan, date)
        if (Schema::hasTable('maintenance_pm_executions')) {
            $this->deduplicateByPlanAndDate('maintenance_pm_executions');

            Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                if (! Schema::hasColumn('maintenance_pm_executions', 'maintenance_pm_schedule_id') && Schema::hasTable('maintenance_pm_schedules')) {
                    $table->foreignId('maintenance_pm_schedule_id')
                        ->nullable()
                        ->after('maintenance_pm_plan_id')
                        ->constrained('maintenance_pm_schedules')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('maintenance_pm_executions', 'executor_user_id') && Schema::hasTable('users')) {
                    $table->foreignId('executor_user_id')
                        ->nullable()
                        ->after('executor_name')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('maintenance_pm_executions', 'verified_by_user_id') && Schema::hasTable('users')) {
                    $table->foreignId('verified_by_user_id')
                        ->nullable()
                        ->after('verified_by')
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });

            Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                $table->timestamp('verified_at')->nullable()->change();
            });

            try {
                Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                    $table->unique(['maintenance_pm_plan_id', 'scheduled_date'], 'pm_exec_plan_date_unique');
                });
            } catch (\Throwable) {
                // Index sudah ada.
            }
        }

        // 4. Jadwal PM: pastikan UNIQUE(plan, date)
        if (Schema::hasTable('maintenance_pm_schedules')) {
            $this->deduplicateByPlanAndDate('maintenance_pm_schedules');

            try {
                Schema::table('maintenance_pm_schedules', function (Blueprint $table) {
                    $table->unique(['maintenance_pm_plan_id', 'scheduled_date'], 'pm_sched_plan_date_unique');
                });
            } catch (\Throwable) {
                // Index sudah ada.
            }
        }

        // 5. SPP (RepairOrder): hubungkan ke master mesin & temuan PM
        if (Schema::hasTable('repair_orders') && Schema::hasTable('maintenance_machines')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('repair_orders', 'maintenance_machine_id')) {
                    $table->foreignId('maintenance_machine_id')
                        ->nullable()
                        ->after('dari_line')
                        ->constrained('maintenance_machines')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('repair_orders', 'source_pm_execution_id') && Schema::hasTable('maintenance_pm_executions')) {
                    $table->foreignId('source_pm_execution_id')
                        ->nullable()
                        ->after('maintenance_machine_id')
                        ->constrained('maintenance_pm_executions')
                        ->nullOnDelete();
                }
            });
        }

        // 6. Mutasi Sparepart Mesin: hubungkan ke eksekusi PM
        if (Schema::hasTable('machine_sparepart_movements') && Schema::hasTable('maintenance_pm_executions')) {
            Schema::table('machine_sparepart_movements', function (Blueprint $table) {
                if (! Schema::hasColumn('machine_sparepart_movements', 'maintenance_pm_execution_id')) {
                    $table->foreignId('maintenance_pm_execution_id')
                        ->nullable()
                        ->after('repair_order_id')
                        ->constrained('maintenance_pm_executions')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('machine_sparepart_movements') && Schema::hasColumn('machine_sparepart_movements', 'maintenance_pm_execution_id')) {
            Schema::table('machine_sparepart_movements', function (Blueprint $table) {
                $table->dropConstrainedForeignId('maintenance_pm_execution_id');
            });
        }

        if (Schema::hasTable('repair_orders')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                if (Schema::hasColumn('repair_orders', 'source_pm_execution_id')) {
                    $table->dropConstrainedForeignId('source_pm_execution_id');
                }
                if (Schema::hasColumn('repair_orders', 'maintenance_machine_id')) {
                    $table->dropConstrainedForeignId('maintenance_machine_id');
                }
            });
        }

        if (Schema::hasTable('maintenance_pm_schedules')) {
            try {
                Schema::table('maintenance_pm_schedules', function (Blueprint $table) {
                    $table->dropUnique('pm_sched_plan_date_unique');
                });
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('maintenance_pm_executions')) {
            try {
                Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                    $table->dropUnique('pm_exec_plan_date_unique');
                });
            } catch (\Throwable) {
            }

            Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                if (Schema::hasColumn('maintenance_pm_executions', 'verified_by_user_id')) {
                    $table->dropConstrainedForeignId('verified_by_user_id');
                }
                if (Schema::hasColumn('maintenance_pm_executions', 'executor_user_id')) {
                    $table->dropConstrainedForeignId('executor_user_id');
                }
                if (Schema::hasColumn('maintenance_pm_executions', 'maintenance_pm_schedule_id')) {
                    $table->dropConstrainedForeignId('maintenance_pm_schedule_id');
                }
            });

            Schema::table('maintenance_pm_executions', function (Blueprint $table) {
                $table->date('verified_at')->nullable()->change();
            });
        }

        if (Schema::hasTable('maintenance_pm_plans') && Schema::hasColumn('maintenance_pm_plans', 'pic_user_id')) {
            Schema::table('maintenance_pm_plans', function (Blueprint $table) {
                $table->dropConstrainedForeignId('pic_user_id');
            });
        }

        if (Schema::hasTable('maintenance_machines')) {
            Schema::table('maintenance_machines', function (Blueprint $table) {
                if (Schema::hasColumn('maintenance_machines', 'erp_listmesin_id')) {
                    $table->dropIndex(['erp_listmesin_id']);
                    $table->dropColumn('erp_listmesin_id');
                }
                if (Schema::hasColumn('maintenance_machines', 'production_line_id')) {
                    $table->dropConstrainedForeignId('production_line_id');
                }
            });
        }
    }

    /**
     * Hapus baris duplikat (maintenance_pm_plan_id, scheduled_date) sebelum memasang UNIQUE index,
     * dengan mempertahankan record terbaru (id terbesar).
     */
    private function deduplicateByPlanAndDate(string $table): void
    {
        $duplicates = DB::table($table)
            ->select('maintenance_pm_plan_id', 'scheduled_date', DB::raw('MAX(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('maintenance_pm_plan_id', 'scheduled_date')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicates as $dup) {
            DB::table($table)
                ->where('maintenance_pm_plan_id', $dup->maintenance_pm_plan_id)
                ->where('scheduled_date', $dup->scheduled_date)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }
    }
};
