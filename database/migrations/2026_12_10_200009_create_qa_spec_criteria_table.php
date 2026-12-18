<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qa_spec_criteria')) {
            Schema::create('qa_spec_criteria', function (Blueprint $table) {
                $table->id();
                $table->string('part_id', 50)->unique()->index(); // part_all.part_id (DB induk ERP)
                $table->unsignedSmallInteger('sst_hours')->nullable(); // Jam SST minimum
                $table->unsignedSmallInteger('cass_hours')->nullable(); // Jam CASS minimum
                $table->decimal('min_mikron', 10, 2)->nullable(); // Ketebalan minimum (untuk thickness)
                $table->decimal('max_mikron', 10, 2)->nullable(); // Ketebalan maksimum (untuk thickness)
                $table->timestamps();

                $table->index(['sst_hours', 'cass_hours']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_spec_criteria');
    }
};
