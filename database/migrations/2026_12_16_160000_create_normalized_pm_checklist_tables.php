<?php

use App\Models\MaintenancePmPlanItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('maintenance_pm_plan_items')) {
            Schema::create('maintenance_pm_plan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('maintenance_pm_plan_id')
                    ->constrained('maintenance_pm_plans')
                    ->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->string('item_name', 255);
                $table->string('method', 150)->nullable();
                $table->string('standard', 255)->nullable();
                $table->string('input_type', 30)->default('OK/NG');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['maintenance_pm_plan_id', 'sort_order'], 'pm_plan_items_plan_sort_idx');
            });
        }

        if (! Schema::hasTable('maintenance_pm_execution_items')) {
            Schema::create('maintenance_pm_execution_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('maintenance_pm_execution_id')
                    ->constrained('maintenance_pm_executions', 'id', 'pm_exec_items_exec_fk')
                    ->cascadeOnDelete();
                $table->foreignId('maintenance_pm_plan_item_id')
                    ->nullable()
                    ->constrained('maintenance_pm_plan_items', 'id', 'pm_exec_items_plan_item_fk')
                    ->nullOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->string('item_name', 255);
                $table->string('result_status', 20)->default('ok');
                $table->string('measured_value', 120)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();

                $table->index(['maintenance_pm_execution_id', 'sort_order'], 'pm_exec_items_exec_sort_idx');
                $table->index('result_status', 'pm_exec_items_status_idx');
            });
        }

        // Backfill rencana PM eksisting yang masih menyimpan checklist di kolom JSON.
        if (Schema::hasTable('maintenance_pm_plans') && Schema::hasTable('maintenance_pm_plan_items')) {
            $now = now();
            DB::table('maintenance_pm_plans')
                ->whereNotNull('checklist')
                ->orderBy('id')
                ->chunk(100, function ($plans) use ($now) {
                    foreach ($plans as $plan) {
                        $alreadyExists = DB::table('maintenance_pm_plan_items')
                            ->where('maintenance_pm_plan_id', $plan->id)
                            ->exists();
                        if ($alreadyExists) {
                            continue;
                        }

                        $lines = json_decode((string) $plan->checklist, true);
                        if (! is_array($lines) || $lines === []) {
                            continue;
                        }

                        $rows = [];
                        foreach (array_values($lines) as $idx => $rawLine) {
                            $parsed = MaintenancePmPlanItem::parseRawLine((string) $rawLine);
                            if ($parsed['item_name'] === '') {
                                continue;
                            }
                            $rows[] = [
                                'maintenance_pm_plan_id' => $plan->id,
                                'sort_order' => $idx + 1,
                                'item_name' => $parsed['item_name'],
                                'method' => $parsed['method'],
                                'standard' => $parsed['standard'],
                                'input_type' => $parsed['input_type'],
                                'is_active' => true,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        if ($rows !== []) {
                            DB::table('maintenance_pm_plan_items')->insert($rows);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_pm_execution_items');
        Schema::dropIfExists('maintenance_pm_plan_items');
    }
};
