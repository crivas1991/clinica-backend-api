<?php

use App\Models\User;
use Database\Factories\UserFactory;

beforeEach(function () {
    User::factory()->create(['email' => 'medico@clinica.test']);
});

it('requires a token for protected endpoints', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('returns the authenticated user', function () {
    $token = loginAs('medico@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'medico@clinica.test');
});

it('revokes the token on logout', function () {
    $token = loginAs('medico@clinica.test', UserFactory::PASSWORD);

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('rejects an expired token', function () {
    $token = loginAs('medico@clinica.test', UserFactory::PASSWORD);

    $this->travel(config('sanctum.expiration') + 1)->minutes();

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('rejects a made-up token', function () {
    $this->withToken('1|token-inventado')->getJson('/api/v1/auth/me')->assertUnauthorized();
});
