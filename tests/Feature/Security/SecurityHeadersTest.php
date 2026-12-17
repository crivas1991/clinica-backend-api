<?php

it('sends security headers on API responses', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeaderMissing('X-Powered-By');
});

it('answers unknown routes with JSON, not HTML', function () {
    $this->get('/pacientes-secretos')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['message' => 'Recurso no encontrado.']);
});

it('does not expose debug details when APP_DEBUG is off', function () {
    config(['app.debug' => false]);

    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonMissingPath('exception')
        ->assertJsonMissingPath('trace');
});

it('keeps the health check available', function () {
    $this->get('/up')->assertOk();
});
