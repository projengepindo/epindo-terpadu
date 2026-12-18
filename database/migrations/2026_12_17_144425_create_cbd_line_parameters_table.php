<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cbd_line_parameters')) {
            Schema::create('cbd_line_parameters', function (Blueprint $table) {
                $table->id();
                $table->foreignId('production_line_id')->constrained('production_lines')->cascadeOnDelete();
                $table->string('parameter_code', 40)->index();
                $table->string('parameter_name', 100);
                $table->string('parameter_group', 50)->nullable()->index(); // e.g., 'machine', 'labor', 'overhead', 'material'
                $table->string('unit', 20)->nullable(); // e.g., 'hour', 'kg', 'pcs', 'day'
                $table->decimal('standard_value', 18, 6)->default(0); // standard/norm value
                $table->decimal('actual_value', 18, 6)->nullable(); // actual measured value
                $table->decimal('cost_per_unit', 14, 4)->default(0); // cost rate per unit
                $table->string('currency', 3)->default('IDR');
                $table->boolean('is_variable')->default(true); // true = variable cost, false = fixed cost
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->json('meta')->nullable(); // additional flexible data
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                // Composite unique key to prevent duplicate parameters for same line
                $table->unique(['production_line_id', 'parameter_code']);

                // Indexes for common queries
                $table->index(['production_line_id', 'parameter_group']);
                $table->index(['parameter_group', 'is_active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cbd_line_parameters');
    }
};
