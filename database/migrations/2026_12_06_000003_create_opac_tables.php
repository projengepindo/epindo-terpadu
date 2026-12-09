<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opac_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('form_code', 30)->default('Form 5.6-1D');
            $table->string('revision', 20)->default('0');
            $table->string('period_label', 120)->default('Januari s.d. Desember 2026');
            $table->string('division', 100)->default('Produksi');
            $table->string('page_label', 20)->default('1/1');
            $table->string('vision', 255)->default('MENINGKATKAN KWALITAS DENGAN BIAYA YANG EFISIEN');

            // 4 Signatories matching Form 5.6-1D
            $table->string('diketahui_name', 120)->default('Sugiono Djojo Sutikno');
            $table->string('diketahui_title', 120)->default('Direktur Utama');
            $table->string('disetujui_name', 120)->default('Dian Kurniata');
            $table->string('disetujui_title', 120)->default('MR');
            $table->string('diperiksa_name', 120)->default('I Ketut Suastawa');
            $table->string('diperiksa_title', 120)->default('Plant Manager');
            $table->string('dibuat_name', 120)->default('Sudadi');
            $table->string('dibuat_title', 120)->default('Kadiv Prod');

            // Left Narrative Boxes
            $table->text('policy_text')->nullable();
            $table->text('current_condition_text')->nullable();
            $table->text('challenge_text')->nullable();

            // OEE Base Configuration (Planned Hours / Line / Month)
            $table->decimal('planned_hours_per_month', 8, 2)->default(176.00);

            $table->timestamps();
        });

        Schema::create('opac_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opac_plan_id')->constrained('opac_plans')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->string('section_code', 40)->index(); // productivity, ng_internal, cost_down, 5s, safety, ss, budgeting
            $table->boolean('is_header_row')->default(false); // Yellow highlighted KPI summary row
            $table->string('production_line', 30)->nullable()->index(); // PZ6, PZIR, PN1, PBR, PHC, PEN
            $table->string('theme', 200);
            $table->text('sub_note')->nullable();
            $table->string('unit_type', 20)->default('number'); // number, percent, integer, currency
            $table->unsignedTinyInteger('decimals')->default(0);
            $table->string('direction', 20)->default('higher_better'); // higher_better, lower_better
            $table->decimal('prev_year_achievement', 12, 3)->nullable();
            $table->decimal('target_year_achievement', 12, 3)->nullable();
            $table->decimal('target_year_extra', 12, 3)->nullable(); // e.g., 527 under 1.200 on Cost Down
            $table->json('monthly_targets')->nullable(); // {"1": 425, ..., "12": 475}
            $table->json('monthly_actuals')->nullable(); // {"1": 418, ..., "12": null}
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opac_items');
        Schema::dropIfExists('opac_plans');
    }
};
