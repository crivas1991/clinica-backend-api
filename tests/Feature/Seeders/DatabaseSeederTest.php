<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config([
        'clinic.admin.email' => 'Admin@Clinica.test',
        'clinic.admin.password' => 'Clave-inicial-2027',
    ]);
});

it('seeds roles, the administrator and the location catalogs', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', 'admin@clinica.test')->firstOrFail();

    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue()
        ->and(DB::table('departments')->count())->toBe(14)
        ->and(DB::table('districts')->count())->toBe(262)
        ->and(DB::table('districts')->where('name', 'Soyapango')->value('municipality'))->toBe('San Salvador Este');
});

it('can run twice without duplicating data', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(1)
        ->and(DB::table('districts')->count())->toBe(262);
});

it('refuses to create the administrator without credentials', function () {
    config(['clinic.admin.password' => null]);

    $this->seed(DatabaseSeeder::class);
})->throws(RuntimeException::class, 'ADMIN_EMAIL and ADMIN_PASSWORD');
