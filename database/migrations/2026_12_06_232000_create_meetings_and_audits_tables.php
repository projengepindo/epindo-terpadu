<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings_audits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 30)->index(); // meeting, iso_9001, iso_14001, audit_customer
            $table->string('title', 200);
            $table->date('meeting_date');
            $table->string('start_time', 10)->nullable();
            $table->string('end_time', 10)->nullable();
            $table->string('location', 120)->nullable();
            $table->string('auditor_or_leader', 120)->nullable();
            $table->text('agenda')->nullable();
            $table->text('summary')->nullable();
            $table->json('department_ids')->nullable();
            $table->string('status', 20)->default('in_progress'); // scheduled, in_progress, closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meeting_action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_audit_id')->constrained('meetings_audits')->cascadeOnDelete();
            $table->unsignedInteger('item_no')->default(1);
            $table->string('topic_or_clause', 200);
            $table->string('category', 40)->default('Tindak Lanjut'); // Tindak Lanjut, NC Major, NC Minor, OFI, Observasi
            $table->text('action_plan');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pic_name', 120)->nullable();
            $table->date('due_date');
            $table->string('status', 20)->default('open'); // open, in_progress, closed
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->text('closing_notes')->nullable();
            $table->string('evidence_path')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meeting_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_audit_id')->constrained('meetings_audits')->cascadeOnDelete();
            $table->foreignId('action_item_id')->nullable()->constrained('meeting_action_items')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notif_type', 30); // schedule, due_soon, overdue, closed
            $table->string('title', 200);
            $table->string('message', 500);
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
            $table->index(['department_id', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_notifications');
        Schema::dropIfExists('meeting_action_items');
        Schema::dropIfExists('meetings_audits');
    }
};
