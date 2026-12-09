<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20)->default('erp');
            $table->string('base_url')->nullable();
            $table->string('auth_type', 20)->default('bearer');
            $table->text('credentials')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->json('mapping')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_source_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('direction', 10)->default('push');
            $table->string('status', 20)->default('success');
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedInteger('records_affected')->default(0);
            $table->timestamps();
        });

        // Tabel audit gabungan KPI + ERP (SPP/ISO 9001).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_label', 150)->nullable();
            $table->unsignedBigInteger('repair_order_id')->nullable()->index();
            $table->string('action', 500);
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integration_sources');
    }
};
