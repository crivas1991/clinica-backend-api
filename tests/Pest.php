<?php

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
