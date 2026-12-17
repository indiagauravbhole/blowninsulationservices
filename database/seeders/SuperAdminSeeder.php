<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SUPERADMIN_EMAIL') ?: 'superadmin@example.com';
        $password = env('SUPERADMIN_PASSWORD') ?: 'password';

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name'      => 'Super Admin',
                'password'  => Hash::make($password),
                'is_active' => true,
            ]
        );

        $user->assignRole('superadmin');

        $this->command->info("✅  Superadmin user ready: {$email}");
        if ($password === 'password') {
            $this->command->warn('    ⚠  Default password is in use! Set SUPERADMIN_PASSWORD or rotate it immediately before going live.');
        }
    }
}