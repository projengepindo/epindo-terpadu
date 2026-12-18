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
        if (! Schema::hasTable('new_part_histories')) {
            Schema::create('new_part_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marketing_new_part_id')->constrained('marketing_new_parts')->cascadeOnDelete();
                $table->string('field_name', 60); // e.g., 'stage', 'harga_hitung', 'approval_customer'
                $table->string('old_value')->nullable();
                $table->string('new_value')->nullable();
                $table->string('change_type', 20)->default('update'); // create, update, delete, stage_change
                $table->string('stage_from', 40)->nullable(); // for stage changes
                $table->string('stage_to', 40)->nullable(); // for stage changes
                $table->text('reason')->nullable(); // reason for change
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->ipAddress('changed_from_ip')->nullable();
                $table->string('user_agent')->nullable();
                $table->timestamps();

                // Indexes for common queries
                $table->index(['marketing_new_part_id', 'created_at']);
                $table->index(['marketing_new_part_id', 'field_name']);
                $table->index(['changed_by', 'created_at']);
                $table->index('change_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('new_part_histories');
    }
};
