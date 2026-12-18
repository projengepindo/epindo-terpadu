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
        if (! Schema::hasTable('quotation_status_logs')) {
            Schema::create('quotation_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marketing_new_part_id')->constrained('marketing_new_parts')->cascadeOnDelete();
                $table->string('quotation_no', 100)->nullable()->index();
                $table->string('status_from', 40)->nullable(); // previous status
                $table->string('status_to', 40)->index(); // new status: draft, sent, revised, approved, rejected, expired
                $table->decimal('quotation_amount', 14, 2)->nullable();
                $table->string('currency', 3)->default('IDR');
                $table->date('quotation_date')->nullable();
                $table->date('valid_until')->nullable();
                $table->text('notes')->nullable(); // remarks from customer or internal
                $table->text('revision_reason')->nullable(); // reason for revision
                $table->unsignedSmallInteger('revision_number')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('customer_contact_id')->nullable()->constrained('users')->nullOnDelete(); // if customer user
                $table->ipAddress('created_from_ip')->nullable();
                $table->timestamps();

                // Indexes for common queries
                $table->index(['marketing_new_part_id', 'created_at']);
                $table->index(['quotation_no', 'revision_number']);
                $table->index(['status_to', 'created_at']);
                $table->index('created_by');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_status_logs');
    }
};
