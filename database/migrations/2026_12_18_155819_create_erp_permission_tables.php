<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel RBAC ERP (spatie/laravel-permission) dengan awalan erp_.
 *
 * Database ini dipakai bersama eaisy-v2, yang sudah memiliki tabel roles, permissions,
 * dan model_has_*. Tabel di sini dipisah agar identitas hak akses ERP tidak tercampur,
 * dan setiap tabel dijaga hasTable agar aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('erp_permissions')) {
            Schema::create('erp_permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (! Schema::hasTable('erp_roles')) {
            Schema::create('erp_roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (! Schema::hasTable('erp_model_has_permissions')) {
            Schema::create('erp_model_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type'], 'erp_model_has_permissions_model_id_model_type_index');
                $table->foreign('permission_id', 'erp_mhp_permission_fk')
                    ->references('id')
                    ->on('erp_permissions')
                    ->cascadeOnDelete();
                $table->primary(['permission_id', 'model_id', 'model_type'], 'erp_model_has_permissions_primary');
            });
        }

        if (! Schema::hasTable('erp_model_has_roles')) {
            Schema::create('erp_model_has_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type'], 'erp_model_has_roles_model_id_model_type_index');
                $table->foreign('role_id', 'erp_mhr_role_fk')
                    ->references('id')
                    ->on('erp_roles')
                    ->cascadeOnDelete();
                $table->primary(['role_id', 'model_id', 'model_type'], 'erp_model_has_roles_primary');
            });
        }

        if (! Schema::hasTable('erp_role_has_permissions')) {
            Schema::create('erp_role_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
                $table->foreign('permission_id', 'erp_rhp_permission_fk')
                    ->references('id')
                    ->on('erp_permissions')
                    ->cascadeOnDelete();
                $table->foreign('role_id', 'erp_rhp_role_fk')
                    ->references('id')
                    ->on('erp_roles')
                    ->cascadeOnDelete();
                $table->primary(['permission_id', 'role_id'], 'erp_role_has_permissions_primary');
            });
        }
    }

    public function down(): void
    {
        // Rollback dilarang di production (database dipakai bersama). Tidak ada aksi.
    }
};
