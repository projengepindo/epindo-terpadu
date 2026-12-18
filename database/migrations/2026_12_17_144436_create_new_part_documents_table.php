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
        if (! Schema::hasTable('new_part_documents')) {
            Schema::create('new_part_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marketing_new_part_id')->constrained('marketing_new_parts')->cascadeOnDelete();
                $table->string('document_type', 40)->index(); // drawing, specification, quotation, trial_report, approval, other
                $table->string('document_name', 200);
                $table->string('file_path', 500); // storage path
                $table->string('original_filename', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable(); // in bytes
                $table->string('version', 20)->default('1.0');
                $table->text('description')->nullable();
                $table->boolean('is_latest')->default(true);
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->string('approval_status', 20)->default('pending'); // pending, approved, rejected
                $table->text('rejection_reason')->nullable();
                $table->json('meta')->nullable(); // additional metadata (pages, dimensions, etc.)
                $table->timestamps();

                // Indexes
                $table->index(['marketing_new_part_id', 'document_type']);
                $table->index(['marketing_new_part_id', 'is_latest']);
                $table->index(['document_type', 'approval_status']);
                $table->index('uploaded_by');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('new_part_documents');
    }
};
