<?php

return [
    /*
    | Initial administrator created by AdminSeeder. Values come from .env and are
    | never written in code. The admin must change the password on first login.
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
