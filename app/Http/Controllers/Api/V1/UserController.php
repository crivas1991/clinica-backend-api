<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Requests\Users\ResetUserPasswordRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Users module (admin only, permission users.manage). There is no self-service sign-up and no
 * password recovery: an admin creates users and resets passwords.
 */
class UserController extends Controller
{
    private const PER_PAGE = 15;

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $term = trim((string) $request->validated('q'));

        $users = User::query()
            ->with(['roles:id,name', 'branches:id,code,name'])
            ->when($term !== '', function ($query) use ($term) {
                // Escape LIKE wildcards typed by the user; the value always goes as a binding.
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q
                    ->whereLike('name', $like, caseSensitive: false)
                    ->orWhereLike('email', $like, caseSensitive: false));
            })
            ->when($request->validated('role'), fn ($query, string $role) => $query->role($role))
            ->when($request->validated('status'), fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::query()->create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
                'is_active' => true,
                'must_change_password' => true,
            ]);

            $user->syncRoles([$request->validated('role')]);
            $user->branches()->sync($request->branchIds());

            return $user;
        });

        Log::channel('security')->info('user.created', [
            'actor_id' => $request->user()->id,
            'user_id' => $user->id,
            'role' => $request->validated('role'),
        ]);

        return (new UserResource($user->load(['roles:id,name', 'branches:id,code,name'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load(['roles:id,name', 'branches:id,code,name']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $wasActive = $user->is_active;
        $previousRole = $user->roles->first()?->name;

        DB::transaction(function () use ($request, $user) {
            $user->update($request->safe()->only(['name', 'email', 'is_active']));
            $user->syncRoles([$request->validated('role')]);
            $user->branches()->sync($request->branchIds());

            // A deactivated user is signed out everywhere at once.
            if (! $user->is_active) {
                $user->tokens()->delete();
            }
        });

        Log::channel('security')->info('user.updated', [
            'actor_id' => $request->user()->id,
            'user_id' => $user->id,
            'role_changed' => $previousRole !== $request->validated('role'),
            'deactivated' => $wasActive && ! $user->is_active,
            'reactivated' => ! $wasActive && $user->is_active,
        ]);

        return new UserResource($user->load(['roles:id,name', 'branches:id,code,name']));
    }

    /**
     * Sets a temporary password: the user must change it on the next login, and every open
     * session is closed.
     */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): Response
    {
        DB::transaction(function () use ($request, $user) {
            $user->forceFill([
                'password' => $request->validated('password'),
                'must_change_password' => true,
            ])->save();

            $user->tokens()->delete();
        });

        Log::channel('security')->info('user.password_reset', [
            'actor_id' => $request->user()->id,
            'user_id' => $user->id,
        ]);

        return response()->noContent();
    }
}
