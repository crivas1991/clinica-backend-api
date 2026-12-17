<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Creates the first administrator from ADMIN_* variables (.env). Does nothing if it already exists.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower((string) config('clinic.admin.email'));
        $password = (string) config('clinic.admin.password');

        if ($email === '' || $password === '') {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env before seeding.');
        }

        if (app()->isProduction() && str_starts_with($password, 'change-me')) {
            throw new RuntimeException('ADMIN_PASSWORD still has the placeholder value from .env.example.');
        }

        $admin = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => config('clinic.admin.name'),
                'password' => $password,
                'is_active' => true,
                'must_change_password' => true,
            ],
        );

        $admin->assignRole('admin');

        $this->command?->info("Administrator ready: {$email} (must change the password on first login).");
    }
}
