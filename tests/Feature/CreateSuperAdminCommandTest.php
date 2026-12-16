<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_super_admin_account(): void
    {
        $this->artisan('epindo:create-admin')
            ->expectsQuestion('Nama lengkap', 'Admin Produksi')
            ->expectsQuestion('Email', 'admin.produksi@example.test')
            ->expectsQuestion('Password (minimal 8 karakter)', 'rahasia-panjang')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'admin.produksi@example.test',
            'role' => Role::SuperAdmin->value,
            'level' => UserLevel::AdminIso->value,
            'is_active' => true,
        ]);
    }

    public function test_rejects_an_email_that_already_exists(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->artisan('epindo:create-admin')
            ->expectsQuestion('Nama lengkap', 'Admin Baru')
            ->expectsQuestion('Email', 'taken@example.test')
            ->expectsQuestion('Password (minimal 8 karakter)', 'rahasia-panjang')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_rejects_a_password_shorter_than_eight_characters(): void
    {
        $this->artisan('epindo:create-admin')
            ->expectsQuestion('Nama lengkap', 'Admin Baru')
            ->expectsQuestion('Email', 'admin.baru@example.test')
            ->expectsQuestion('Password (minimal 8 karakter)', 'pendek')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'admin.baru@example.test']);
    }
}
