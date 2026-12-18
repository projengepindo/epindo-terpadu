<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_test_results')) {
            Schema::create('qa_test_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('qa_test_schedule_id')->constrained('qa_test_schedules')->cascadeOnDelete();
                $table->enum('verdict', ['pass', 'fail'])->nullable();
                $table->boolean('white_rust_before')->nullable(); // SST/CASS: tidak ada white rust sebelum sst_hours
                $table->boolean('red_rust_before')->nullable(); // SST/CASS: tidak ada red rust sebelum sst_hours
                $table->unsignedSmallInteger('actual_hours')->nullable(); // SST/CASS: jam uji aktual
                $table->decimal('measured_mikron', 10, 2)->nullable(); // Thickness: ketebalan terukur
                $table->decimal('min_required_mikron', 10, 2)->nullable(); // Thickness: mikron minimum dari part_all
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['qa_test_schedule_id', 'verdict']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_test_results');
    }
};
