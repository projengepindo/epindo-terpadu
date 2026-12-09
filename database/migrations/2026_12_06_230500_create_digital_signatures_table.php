<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_signatures', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 50)->index();
            $table->string('document_id', 100)->index();
            $table->string('document_label', 200);
            $table->string('slot_key', 40);
            $table->string('slot_label', 80);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_name', 120);
            $table->string('signer_title', 120)->nullable();
            $table->longText('signature_image')->nullable();
            $table->string('signature_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('signed_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id', 'slot_key'], 'dsig_doc_slot_idx');
        });

        if (! Schema::hasColumn('users', 'default_signature_image')) {
            Schema::table('users', function (Blueprint $table) {
                $table->longText('default_signature_image')->nullable()->after('role_title');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_signatures');

        if (Schema::hasColumn('users', 'default_signature_image')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('default_signature_image');
            });
        }
    }
};
