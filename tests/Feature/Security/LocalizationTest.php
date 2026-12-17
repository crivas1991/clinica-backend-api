<?php

it('returns validation messages in Spanish', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'no-es-correo'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'El campo correo electrónico debe ser un correo electrónico válido.')
        ->assertJsonPath('errors.password.0', 'El campo contraseña es obligatorio.');
});
