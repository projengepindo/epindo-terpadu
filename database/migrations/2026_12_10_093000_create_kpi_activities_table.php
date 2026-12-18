<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kpi_activities')) {
            Schema::create('kpi_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kpi_id')->constrained('kpis')->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->string('item_activity');
                $table->text('detail_activity')->nullable();
                $table->string('target_activity')->nullable();
                $table->string('pic', 150)->nullable();
                $table->date('due_date')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['kpi_id', 'year']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_activities');
    }
};
