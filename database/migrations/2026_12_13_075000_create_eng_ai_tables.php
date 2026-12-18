<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('eng_ai_sessions')) {
            Schema::create('eng_ai_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('title')->nullable();
                $table->json('context')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }

        if (! Schema::hasTable('eng_ai_queries')) {
            Schema::create('eng_ai_queries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('session_id')->nullable()->constrained('eng_ai_sessions')->nullOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->text('question');
                $table->text('answer')->nullable();
                $table->json('retrieved_context')->nullable();
                $table->json('metadata')->nullable();
                $table->string('intent', 50)->nullable();
                $table->decimal('confidence', 3, 2)->nullable();
                $table->unsignedInteger('tokens_prompt')->nullable();
                $table->unsignedInteger('tokens_completion')->nullable();
                $table->unsignedInteger('latency_ms')->nullable();
                $table->string('model_used', 50)->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
                $table->index(['session_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('eng_ai_feedback')) {
            Schema::create('eng_ai_feedback', function (Blueprint $table) {
                $table->id();
                $table->foreignId('query_id')->constrained('eng_ai_queries')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('rating', 20);
                $table->text('comment')->nullable();
                $table->timestamps();
                $table->index(['query_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('eng_ai_documents')) {
            Schema::create('eng_ai_documents', function (Blueprint $table) {
                $table->id();
                $table->string('source_type', 50);
                $table->string('source_path')->nullable();
                $table->string('title')->nullable();
                $table->longText('content')->nullable();
                $table->json('metadata')->nullable();
                $table->string('language', 10)->default('id');
                $table->decimal('credibility', 3, 2)->default(0.50);
                $table->timestamp('indexed_at')->nullable();
                $table->timestamps();
                $table->index(['source_type', 'indexed_at']);
                $table->index('language');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eng_ai_feedback');
        Schema::dropIfExists('eng_ai_queries');
        Schema::dropIfExists('eng_ai_documents');
        Schema::dropIfExists('eng_ai_sessions');
    }
};
