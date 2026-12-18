<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('epi_learned_knowledge')) {
            Schema::create('epi_learned_knowledge', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 24)->default('knowledge')->index(); // knowledge | pronunciation
                $table->string('trigger_phrase', 200)->index();
                $table->text('answer_text');
                $table->text('speech_text')->nullable();
                $table->foreignId('learned_from_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('learned_from_name', 120)->nullable();
                $table->unsignedInteger('usage_count')->default(0);
                $table->unsignedInteger('positive_votes')->default(0);
                $table->unsignedInteger('negative_votes')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('epi_interaction_logs')) {
            Schema::create('epi_interaction_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name', 120)->nullable();
                $table->text('question');
                $table->string('intent', 64)->index();
                $table->string('detected_line', 16)->nullable();
                $table->unsignedTinyInteger('detected_month')->nullable();
                $table->text('reply_excerpt')->nullable();
                $table->tinyInteger('feedback')->nullable(); // 1 = helpful, -1 = needs improvement
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('epi_interaction_logs');
        Schema::dropIfExists('epi_learned_knowledge');
    }
};
