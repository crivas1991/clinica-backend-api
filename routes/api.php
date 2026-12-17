<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        // Allowed even when the user must still change the password.
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->name('auth.password');

        Route::middleware('password.changed')->group(function () {
            Route::get('branches', [BranchController::class, 'index'])->name('branches.index');

            // Users module: administrators only.
            Route::middleware('permission:users.manage')->group(function () {
                Route::apiResource('users', UserController::class)->except('destroy');
                Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
            });

            // Phase 1+: patients, catalogs, room assignments, etc.
        });
    });
});
