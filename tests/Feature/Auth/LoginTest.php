<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->user = User::factory()->create(['email' => 'recepcion@clinica.test']);
    $this->user->assignRole('recepcion');
});

it('returns a token and the user profile with valid credentials', function () {
    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'RECEPCION@clinica.test ', // e-mail is normalized
        'password' => UserFactory::PASSWORD,
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email', 'must_change_password', 'roles', 'permissions']])
        ->assertJsonPath('user.roles', ['recepcion'])
        ->assertJsonMissingPath('user.password');

    expect($this->user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects wrong credentials with the same generic message', function (string $email, string $password) {
    $this->postJson('/api/v1/auth/login', compact('email', 'password'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Credenciales incorrectas.');
})->with([
    'wrong password' => ['recepcion@clinica.test', 'otra-clave-123'],
    'unknown e-mail' => ['nadie@clinica.test', UserFactory::PASSWORD],
]);

it('does not let an inactive user log in and gives the same generic message', function () {
    User::factory()->inactive()->create(['email' => 'inactivo@clinica.test']);

    $this->postJson('/api/v1/auth/login', ['email' => 'inactivo@clinica.test', 'password' => UserFactory::PASSWORD])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'Credenciales incorrectas.');
});

it('validates the request body', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'no-es-correo'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

it('blocks the sixth attempt in a minute with 429', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => 'recepcion@clinica.test', 'password' => 'mala-clave-1'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'recepcion@clinica.test', 'password' => UserFactory::PASSWORD])
        ->assertTooManyRequests();
});

it('limits by client IP taken from X-Forwarded-For sent by the trusted frontend', function () {
    foreach (range(1, 5) as $attempt) {
        $this->withHeader('X-Forwarded-For', '203.0.113.10')
            ->postJson('/api/v1/auth/login', ['email' => 'recepcion@clinica.test', 'password' => 'mala-clave-1']);
    }

    // Another person (another IP) behind the same frontend can still log in.
    $this->withHeader('X-Forwarded-For', '203.0.113.20')
        ->postJson('/api/v1/auth/login', ['email' => 'recepcion@clinica.test', 'password' => UserFactory::PASSWORD])
        ->assertOk();
});

it('never returns the password hash', function () {
    $token = loginAs('recepcion@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonMissingPath('password');
});
