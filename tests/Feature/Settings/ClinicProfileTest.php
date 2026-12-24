<?php

use App\Models\ClinicProfile;
use Database\Seeders\RoleSeeder;

/*
 * Configuración → Datos de la clínica.
 */

beforeEach(fn () => $this->seed(RoleSeeder::class));

$body = [
    'trade_name' => ' Centro Médico  San Francisco ',
    'legal_name' => 'Centro Médico San Francisco, S.A. de C.V.',
    'nit' => '0614-010190-101-0',
    'phone' => '2222-3333',
    'email' => 'Contacto@Clinica.test',
    'address' => 'Av. Principal 123, San Salvador',
];

it('lets the admin save the clinic data, keeping a single row', function () use ($body) {
    $admin = tokenForRole('admin');

    $this->withToken($admin)->getJson('/api/v1/settings/clinic')->assertOk()->assertJsonPath('data.is_configured', false);

    $this->withToken($admin)->putJson('/api/v1/settings/clinic', $body)
        ->assertOk()
        ->assertJsonPath('data.trade_name', 'Centro Médico San Francisco')
        ->assertJsonPath('data.email', 'contacto@clinica.test')
        ->assertJsonPath('data.is_configured', true);
    $this->withToken($admin)->putJson('/api/v1/settings/clinic', [...$body, 'phone' => null])->assertOk()->assertJsonPath('data.phone', null);

    expect(ClinicProfile::query()->count())->toBe(1);
});

it('validates the clinic data', function () use ($body) {
    $this->withToken(tokenForRole('admin'))->putJson('/api/v1/settings/clinic', [...$body, 'trade_name' => '', 'nit' => '06 14', 'email' => 'no-es-correo'])
        ->assertUnprocessable()->assertJsonValidationErrors(['trade_name', 'nit', 'email']);
});

it('lets everyone read the clinic data but only the admin change it', function () use ($body) {
    foreach (['medico', 'recepcion'] as $role) {
        $token = tokenForRole($role);
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/settings/clinic')->assertOk();
        $this->withToken($token)->putJson('/api/v1/settings/clinic', $body)->assertForbidden();
    }
});
