<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Logs in through the real endpoint and returns the plain-text token.
 */
function loginAs(string $email, string $password): string
{
    $response = test()->postJson('/api/v1/auth/login', compact('email', 'password'));
    $response->assertOk();

    // Each HTTP call in a test must resolve the user again from its own token.
    app('auth')->forgetGuards();

    return $response->json('token');
}

/**
 * Creates an active user with the given role (password already changed) and returns a token.
 * Roles must be seeded first (RoleSeeder).
 */
function tokenForRole(string $role): string
{
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole($role);

    return loginAs($user->email, UserFactory::PASSWORD);
}
