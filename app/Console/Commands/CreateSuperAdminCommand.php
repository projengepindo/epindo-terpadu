<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'epindo:create-admin';

    protected $description = 'Membuat akun Super Admin baru untuk login pertama di production';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Nama lengkap'));
        $email = trim((string) $this->ask('Email'));
        $password = (string) $this->secret('Password (minimal 8 karakter)');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
            'is_active' => true,
        ]);

        $this->info("Akun Super Admin {$email} berhasil dibuat.");

        return self::SUCCESS;
    }
}
