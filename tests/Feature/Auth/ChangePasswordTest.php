<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->user = User::factory()->mustChangePassword()->create(['email' => 'nuevo@clinica.test']);

    // A protected route like the ones the modules will add.
    Route::middleware(['api', 'auth:sanctum', 'password.changed'])
        ->get('/api/v1/_probe', fn () => ['ok' => true]);
});

it('blocks other endpoints until the password is changed', function () {
    $token = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->getJson('/api/v1/_probe')
        ->assertForbidden()
        ->assertJsonPath('code', 'password_change_required');

    // But it can still see its profile and log out.
    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true);
});

it('changes the password, clears the flag and closes other sessions', function () {
    $otherDevice = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);
    $token = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => 'Nueva-clave-2027',
        'password_confirmation' => 'Nueva-clave-2027',
    ])->assertOk()->assertJsonPath('data.must_change_password', false);
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/_probe')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($otherDevice)->getJson('/api/v1/auth/me')->assertUnauthorized();

    loginAs('nuevo@clinica.test', 'Nueva-clave-2027');
});

it('rejects a wrong current password', function () {
    $token = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => 'no-es-la-actual-1',
        'password' => 'Nueva-clave-2027',
        'password_confirmation' => 'Nueva-clave-2027',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
});

it('enforces the password policy', function (string $password) {
    $token = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
})->with([
    'too short' => ['Corta-1'],
    'no numbers' => ['SoloLetrasLargas'],
    'no letters' => ['1234567890123'],
    'same as current' => [UserFactory::PASSWORD],
]);

it('stores the new password hashed', function () {
    $token = loginAs('nuevo@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => 'Nueva-clave-2027',
        'password_confirmation' => 'Nueva-clave-2027',
    ])->assertOk();

    expect($this->user->fresh()->password)
        ->not->toBe('Nueva-clave-2027')
        ->toStartWith('$2y$');
});
