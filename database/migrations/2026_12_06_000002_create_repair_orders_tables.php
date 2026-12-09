<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_orders', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 60)->unique();
            $table->date('tanggal_request')->index();
            $table->string('waktu_request', 10)->default('08:00');
            $table->string('kepada', 60)->default('GA')->index();
            $table->string('dari_line', 40)->index();
            $table->string('nama_alat', 255)->nullable();
            $table->text('detail')->nullable();
            $table->text('penyebab')->nullable();
            $table->string('sketch_path')->nullable();

            // SLA & Kesanggupan Tanggal Perbaikan
            $table->date('initial_commitment_date');
            $table->date('effective_commitment_date')->index();
            $table->boolean('commitment_set_by_spk')->default(false);

            // Ownership & Status
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 40)->default('Menunggu Pemeriksa')->index();
            $table->text('revision_note')->nullable();

            // 3-Stage ISO 9001 Authorization (Diminta -> Diperiksa -> Diterima)
            $table->foreignId('diminta_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('diminta_name', 120)->nullable();
            $table->string('diminta_role', 120)->nullable();
            $table->timestamp('diminta_at')->nullable();
            $table->string('diminta_signature_path')->nullable();

            $table->foreignId('diperiksa_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('diperiksa_name', 120)->nullable();
            $table->string('diperiksa_role', 120)->nullable();
            $table->timestamp('diperiksa_at')->nullable();
            $table->string('diperiksa_signature_path')->nullable();

            $table->foreignId('diterima_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('diterima_name', 120)->nullable();
            $table->string('diterima_role', 120)->nullable();
            $table->timestamp('diterima_at')->nullable();
            $table->string('diterima_signature_path')->nullable();

            // Execution, Time & Downtime Tracking
            $table->text('tindakan')->nullable();
            $table->text('hasil_pekerjaan')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->decimal('repair_hours', 8, 2)->default(0);
            $table->decimal('downtime_hours', 8, 2)->default(0);
            $table->string('time_keterangan', 255)->nullable();

            // Handover / Serah Terima Perbaikan (BAST)
            $table->foreignId('handover_dibuat_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handover_dibuat_name', 120)->nullable();
            $table->timestamp('handover_dibuat_at')->nullable();
            $table->string('handover_dibuat_signature_path')->nullable();

            $table->foreignId('handover_diterima_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('handover_diterima_name', 120)->nullable();
            $table->timestamp('handover_diterima_at')->nullable();
            $table->string('handover_diterima_signature_path')->nullable();

            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('repair_order_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->string('jenis_pekerjaan', 500);
            $table->decimal('unit', 10, 2)->default(1);
            $table->string('satuan', 40)->default('Unit');
            $table->date('target_date');
            $table->decimal('realisasi', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('repair_order_spareparts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->string('nama_sparepart', 255);
            $table->decimal('jumlah', 10, 2)->default(1);
            $table->string('satuan', 40)->default('Pcs');
            $table->timestamps();
        });

        Schema::create('repair_order_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->string('category', 80)->default('Kondisi Awal (Before)');
            $table->string('caption', 255)->nullable();
            $table->string('file_path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('repair_order_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->unsignedTinyInteger('slot');
            $table->string('nama', 120)->nullable();
            $table->boolean('signed')->default(false);
            $table->string('signature_path')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();

            $table->unique(['repair_order_id', 'slot']);
        });

        Schema::create('repair_order_reschedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->date('old_date');
            $table->date('new_date');
            $table->string('category', 120);
            $table->text('reason');
            $table->string('evidence_photo_path')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('proposed_by_name', 120);
            $table->timestamp('proposed_at');
            $table->string('status', 20)->default('Pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decided_by_name', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });

        // Tabel audit_logs dibuat oleh migrasi KPI (sudah mendukung kolom ERP).
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_order_reschedules');
        Schema::dropIfExists('repair_order_workers');
        Schema::dropIfExists('repair_order_photos');
        Schema::dropIfExists('repair_order_spareparts');
        Schema::dropIfExists('repair_order_jobs');
        Schema::dropIfExists('repair_orders');
    }
};
