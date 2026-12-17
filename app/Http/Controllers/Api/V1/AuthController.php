<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Bcrypt hash of a random value nobody knows, used when the e-mail does not exist, so a failed login
     * takes the same time whether or not the account exists.
     */
    private const DUMMY_HASH = '$2y$12$cRYwI512Tn8DOWTfAp2TXOjSY5HIje8Z75HBxEVIaXNKJm8d4d4OW';

    public function login(LoginRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $user = User::query()->where('email', $email)->first();

        $passwordMatches = Hash::check(
            $request->validated('password'),
            $user?->password ?? self::DUMMY_HASH,
        );

        if (! $user || ! $passwordMatches || ! $user->is_active) {
            Log::channel('security')->warning('login.failed', [
                'email' => $email,
                'ip' => $request->ip(),
                'reason' => ! $user ? 'unknown_email' : (! $passwordMatches ? 'wrong_password' : 'inactive_user'),
            ]);

            // Always the same message: never reveal whether the e-mail exists or the user is inactive.
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));
        $token = $user->createToken('web', ['*'], $expiresAt);

        $user->forceFill(['last_login_at' => now()])->save();

        Log::channel('security')->info('login.succeeded', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new AuthUserResource($user),
        ]);
    }

    public function me(Request $request): AuthUserResource
    {
        return new AuthUserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function changePassword(ChangePasswordRequest $request): AuthUserResource
    {
        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()->getKey();

        DB::transaction(function () use ($user, $request, $currentTokenId) {
            $user->forceFill([
                'password' => $request->validated('password'),
                'must_change_password' => false,
            ])->save();

            // Any other open session (another browser or device) is closed.
            $user->tokens()->whereKeyNot($currentTokenId)->delete();
        });

        Log::channel('security')->info('password.changed', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return new AuthUserResource($user->refresh());
    }
}
