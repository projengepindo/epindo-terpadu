<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('instrument_categories')) {
            Schema::create('instrument_categories', function (Blueprint $table) {
                $table->id();
                $table->string('code', 24)->unique();
                $table->string('name', 120);
                $table->string('default_control_method', 24)->default('calibration'); // calibration|verification|both
                $table->unsignedSmallInteger('default_calibration_months')->nullable()->default(12);
                $table->unsignedSmallInteger('default_verification_months')->nullable()->default(6);
                $table->decimal('default_tolerance', 12, 4)->nullable();
                $table->string('unit', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('calibration_vendors')) {
            Schema::create('calibration_vendors', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('accreditation_body', 60)->default('KAN');
                $table->string('accreditation_no', 80)->nullable();
                $table->text('accreditation_scope')->nullable();
                $table->date('accreditation_valid_until')->nullable();
                $table->string('contact_person', 120)->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('email', 120)->nullable();
                $table->text('address')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('measuring_instruments')) {
            Schema::create('measuring_instruments', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->foreignId('instrument_category_id')->nullable()->constrained('instrument_categories')->nullOnDelete();
                $table->string('name', 160);
                $table->string('brand', 100)->nullable();
                $table->string('model', 100)->nullable();
                $table->string('serial_number', 120)->nullable()->index();
                $table->string('range_text', 80)->nullable();
                $table->decimal('range_min', 14, 4)->nullable();
                $table->decimal('range_max', 14, 4)->nullable();
                $table->string('unit', 30)->nullable();
                $table->decimal('resolution', 12, 5)->nullable();
                $table->decimal('tolerance', 12, 5)->nullable();
                $table->string('line_code', 24)->nullable()->index();
                $table->string('location', 80)->nullable()->index();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('control_method', 24)->default('calibration')->index(); // calibration|verification|both
                $table->boolean('is_reference_standard')->default(false)->index();
                $table->unsignedSmallInteger('calibration_interval_months')->nullable()->default(12);
                $table->unsignedSmallInteger('verification_interval_months')->nullable();
                $table->date('last_calibrated_at')->nullable();
                $table->date('next_calibration_due')->nullable()->index();
                $table->date('last_verified_at')->nullable();
                $table->date('next_verification_due')->nullable()->index();
                $table->decimal('estimated_cost', 14, 2)->nullable();
                $table->string('status', 24)->default('active')->index(); // active|at_vendor|quarantine|repair|scrapped|lost
                $table->boolean('is_active')->default(true)->index();
                $table->string('photo_path', 255)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('instrument_schedules')) {
            Schema::create('instrument_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('document_no', 60)->unique();
                $table->foreignId('measuring_instrument_id')->constrained('measuring_instruments')->cascadeOnDelete();
                $table->string('type', 24)->index(); // calibration|verification
                $table->date('planned_date')->index();
                $table->date('due_date')->nullable()->index();
                $table->string('status', 24)->default('scheduled')->index(); // scheduled|in_progress|done|overdue|skipped|cancelled
                $table->date('rescheduled_from')->nullable();
                $table->string('reschedule_reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['measuring_instrument_id', 'type', 'planned_date'], 'inst_sched_lookup_idx');
            });
        }

        if (! Schema::hasTable('calibration_records')) {
            Schema::create('calibration_records', function (Blueprint $table) {
                $table->id();
                $table->string('document_no', 60)->unique();
                $table->foreignId('instrument_schedule_id')->nullable()->constrained('instrument_schedules')->nullOnDelete();
                $table->foreignId('measuring_instrument_id')->constrained('measuring_instruments')->cascadeOnDelete();
                $table->foreignId('calibration_vendor_id')->nullable()->constrained('calibration_vendors')->nullOnDelete();
                $table->date('sent_date')->nullable();
                $table->date('received_date')->nullable();
                $table->date('calibration_date')->index();
                $table->date('next_due_date')->nullable()->index();
                $table->string('certificate_no', 120)->nullable();
                $table->string('certificate_file_path', 255)->nullable();
                $table->string('traceability', 160)->nullable();
                $table->decimal('uncertainty', 12, 5)->nullable();
                $table->string('result', 24)->default('pass')->index(); // pass|pass_adjusted|fail
                $table->decimal('cost', 14, 2)->nullable();
                $table->string('po_number', 80)->nullable();
                $table->unsignedSmallInteger('budget_year')->nullable()->index();
                $table->text('notes')->nullable();
                $table->string('approval_status', 24)->default('draft')->index(); // draft|approved
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->boolean('is_locked')->default(false);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('calibration_record_points')) {
            Schema::create('calibration_record_points', function (Blueprint $table) {
                $table->id();
                $table->foreignId('calibration_record_id')->constrained('calibration_records')->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->decimal('nominal_value', 14, 4);
                $table->decimal('as_found', 14, 4)->nullable();
                $table->decimal('as_left', 14, 4)->nullable();
                $table->decimal('error', 14, 4)->nullable();
                $table->decimal('uncertainty', 12, 5)->nullable();
                $table->decimal('tolerance', 12, 5)->nullable();
                $table->string('verdict', 16)->default('pass'); // pass|fail
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('verification_records')) {
            Schema::create('verification_records', function (Blueprint $table) {
                $table->id();
                $table->string('document_no', 60)->unique();
                $table->foreignId('instrument_schedule_id')->nullable()->constrained('instrument_schedules')->nullOnDelete();
                $table->foreignId('measuring_instrument_id')->constrained('measuring_instruments')->cascadeOnDelete();
                $table->foreignId('reference_instrument_id')->constrained('measuring_instruments')->restrictOnDelete();
                $table->foreignId('reference_calibration_record_id')->nullable()->constrained('calibration_records')->nullOnDelete();
                $table->date('verification_date')->index();
                $table->date('next_due_date')->nullable()->index();
                $table->string('method_ref', 120)->nullable();
                $table->decimal('ambient_temperature', 6, 2)->nullable();
                $table->decimal('ambient_humidity', 6, 2)->nullable();
                $table->string('result', 24)->default('pass')->index(); // pass|fail
                $table->string('impact_status', 24)->default('none')->index(); // none|need_review|reviewed
                $table->text('notes')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('approval_status', 24)->default('draft')->index(); // draft|approved
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->boolean('is_locked')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('verification_record_points')) {
            Schema::create('verification_record_points', function (Blueprint $table) {
                $table->id();
                $table->foreignId('verification_record_id')->constrained('verification_records')->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->decimal('standard_value', 14, 4);
                $table->decimal('reading_1', 14, 4)->nullable();
                $table->decimal('reading_2', 14, 4)->nullable();
                $table->decimal('reading_3', 14, 4)->nullable();
                $table->decimal('average', 14, 4)->nullable();
                $table->decimal('deviation', 14, 4)->nullable();
                $table->decimal('tolerance', 12, 5)->nullable();
                $table->string('verdict', 16)->default('pass'); // pass|fail
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('instrument_status_logs')) {
            Schema::create('instrument_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('measuring_instrument_id')->constrained('measuring_instruments')->cascadeOnDelete();
                $table->string('from_status', 24)->nullable();
                $table->string('to_status', 24);
                $table->string('reason', 255)->nullable();
                $table->string('source_type', 40)->nullable(); // calibration_record|verification_record|manual
                $table->unsignedBigInteger('source_id')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('instrument_nonconformities')) {
            Schema::create('instrument_nonconformities', function (Blueprint $table) {
                $table->id();
                $table->string('document_no', 60)->unique();
                $table->foreignId('measuring_instrument_id')->constrained('measuring_instruments')->cascadeOnDelete();
                $table->foreignId('calibration_record_id')->nullable()->constrained('calibration_records')->nullOnDelete();
                $table->foreignId('verification_record_id')->nullable()->constrained('verification_records')->nullOnDelete();
                $table->date('found_date')->index();
                $table->date('last_good_date')->nullable();
                $table->text('impact_assessment')->nullable();
                $table->string('action', 24)->nullable(); // adjust|repair|replace|scrap|downgrade
                $table->foreignId('repair_order_id')->nullable()->constrained('repair_orders')->nullOnDelete();
                $table->string('status', 24)->default('open')->index(); // open|in_progress|closed
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instrument_nonconformities');
        Schema::dropIfExists('instrument_status_logs');
        Schema::dropIfExists('verification_record_points');
        Schema::dropIfExists('verification_records');
        Schema::dropIfExists('calibration_record_points');
        Schema::dropIfExists('calibration_records');
        Schema::dropIfExists('instrument_schedules');
        Schema::dropIfExists('measuring_instruments');
        Schema::dropIfExists('calibration_vendors');
        Schema::dropIfExists('instrument_categories');
    }
};
