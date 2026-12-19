<?php

use App\Models\Branch;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->admin = User::factory()->create(['name' => 'Administrador Prueba', 'email' => 'admin@test.local', 'must_change_password' => false]);
    $this->admin->assignRole('admin');
    $this->branch = Branch::factory()->create();
});

function adminToken(): string
{
    return loginAs('admin@test.local', UserFactory::PASSWORD);
}

function newUserPayload(array $overrides = []): array
{
    return array_merge([
        'name' => '  María   López ',
        'email' => 'Maria.Lopez@Test.Local',
        'role' => 'recepcion',
        'branch_ids' => [test()->branch->id],
        'password' => 'Temporal-12345',
        'password_confirmation' => 'Temporal-12345',
    ], $overrides);
}

// ---- Access control -------------------------------------------------------------------------

it('rejects users without the users.manage permission', function (string $method, string $uri) {
    $receptionist = User::factory()->create(['email' => 'recepcion@test.local', 'must_change_password' => false]);
    $receptionist->assignRole('recepcion');
    $token = loginAs('recepcion@test.local', UserFactory::PASSWORD);

    $uri = str_replace('{id}', (string) $this->admin->id, $uri);

    $this->withToken($token)->json($method, $uri, newUserPayload())
        ->assertForbidden()
        ->assertExactJson(['message' => 'No tiene permiso para realizar esta acción.']);
})->with([
    'list' => ['GET', '/api/v1/users'],
    'create' => ['POST', '/api/v1/users'],
    'show' => ['GET', '/api/v1/users/{id}'],
    'update' => ['PUT', '/api/v1/users/{id}'],
    'reset password' => ['PUT', '/api/v1/users/{id}/password'],
]);

it('requires authentication', function () {
    $this->getJson('/api/v1/users')->assertUnauthorized();
});

it('requires the admin to have changed their own password first', function () {
    $this->admin->forceFill(['must_change_password' => true])->save();

    $this->withToken(adminToken())->getJson('/api/v1/users')
        ->assertForbidden()
        ->assertJsonPath('code', 'password_change_required');
});

// ---- Create ---------------------------------------------------------------------------------

it('creates a user with a temporary password, role and branches', function () {
    $response = $this->withToken(adminToken())->postJson('/api/v1/users', newUserPayload());

    $response->assertCreated()
        ->assertJsonPath('data.name', 'María López')
        ->assertJsonPath('data.email', 'maria.lopez@test.local')
        ->assertJsonPath('data.role', 'recepcion')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.branches.0.id', $this->branch->id)
        ->assertJsonMissingPath('data.password');

    $user = User::query()->where('email', 'maria.lopez@test.local')->firstOrFail();
    expect(Hash::check('Temporal-12345', $user->password))->toBeTrue()
        ->and($user->hasRole('recepcion'))->toBeTrue();
});

it('validates the new user', function (array $overrides, string $field) {
    $this->withToken(adminToken())->postJson('/api/v1/users', newUserPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'invalid email' => [['email' => 'no-es-correo'], 'email'],
    'duplicate email (any case)' => [['email' => 'ADMIN@test.local'], 'email'],
    'unknown role' => [['role' => 'superuser'], 'role'],
    'no branch for a non-admin' => [['branch_ids' => []], 'branch_ids'],
    'unknown branch' => [['branch_ids' => [999999]], 'branch_ids.0'],
    'weak password' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password'],
    'confirmation mismatch' => [['password_confirmation' => 'Otra-12345678'], 'password'],
]);

it('does not accept an inactive branch', function () {
    $inactive = Branch::factory()->inactive()->create();

    $this->withToken(adminToken())->postJson('/api/v1/users', newUserPayload(['branch_ids' => [$inactive->id]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('branch_ids.0');
});

it('creates an admin without branches (admins see every branch)', function () {
    $this->withToken(adminToken())
        ->postJson('/api/v1/users', newUserPayload(['role' => 'admin', 'branch_ids' => [$this->branch->id]]))
        ->assertCreated()
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonCount(0, 'data.branches');
});

it('lets the new user log in and forces the password change', function () {
    $this->withToken(adminToken())->postJson('/api/v1/users', newUserPayload())->assertCreated();
    app('auth')->forgetGuards();

    $this->postJson('/api/v1/auth/login', ['email' => 'maria.lopez@test.local', 'password' => 'Temporal-12345'])
        ->assertOk()
        ->assertJsonPath('user.must_change_password', true)
        ->assertJsonPath('user.branches.0.id', $this->branch->id);
});

// ---- List & show ----------------------------------------------------------------------------

it('lists users paginated with search and filters', function () {
    User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@test.local'])->assignRole('medico');
    User::factory()->inactive()->create(['name' => 'Bruno Díaz', 'email' => 'bruno@test.local'])->assignRole('recepcion');

    $token = adminToken();

    $this->withToken($token)->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'total']]);

    $this->withToken($token)->getJson('/api/v1/users?q=ANA')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'ana@test.local');

    $this->withToken($token)->getJson('/api/v1/users?role=medico')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.role', 'medico');

    $this->withToken($token)->getJson('/api/v1/users?status=inactive')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'bruno@test.local');
});

it('treats LIKE wildcards in the search as plain text', function () {
    $this->withToken(adminToken())->getJson('/api/v1/users?q=%25')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('returns a generic 404 for an unknown user', function () {
    $this->withToken(adminToken())->getJson('/api/v1/users/999999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso no encontrado.']);
});

// ---- Update ---------------------------------------------------------------------------------

it('updates name, email, role and branches', function () {
    $user = User::factory()->create(['email' => 'medico@test.local']);
    $user->assignRole('medico');
    $other = Branch::factory()->create();

    $this->withToken(adminToken())->putJson("/api/v1/users/{$user->id}", [
        'name' => 'Dr. Juan Pérez',
        'email' => 'juan.perez@test.local',
        'role' => 'recepcion',
        'branch_ids' => [$this->branch->id, $other->id],
        'is_active' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.role', 'recepcion')
        ->assertJsonCount(2, 'data.branches');

    expect($user->fresh()->getRoleNames()->all())->toBe(['recepcion']);
});

it('signs a user out everywhere when deactivated, and blocks the login', function () {
    $user = User::factory()->create(['email' => 'saliente@test.local', 'must_change_password' => false]);
    $user->assignRole('recepcion');
    $user->branches()->attach($this->branch);
    loginAs('saliente@test.local', UserFactory::PASSWORD);
    expect($user->tokens()->count())->toBe(1);

    $this->withToken(adminToken())->putJson("/api/v1/users/{$user->id}", [
        'name' => $user->name,
        'email' => $user->email,
        'role' => 'recepcion',
        'branch_ids' => [$this->branch->id],
        'is_active' => false,
    ])->assertOk()->assertJsonPath('data.is_active', false);

    expect($user->tokens()->count())->toBe(0);

    $this->postJson('/api/v1/auth/login', ['email' => 'saliente@test.local', 'password' => UserFactory::PASSWORD])
        ->assertUnprocessable();
});

it('does not let an admin deactivate themselves or drop their own admin role', function () {
    $token = adminToken();
    $payload = ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'admin', 'is_active' => true];

    $this->withToken($token)->putJson("/api/v1/users/{$this->admin->id}", [...$payload, 'is_active' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');

    $this->withToken($token)->putJson("/api/v1/users/{$this->admin->id}", [
        ...$payload, 'role' => 'recepcion', 'branch_ids' => [$this->branch->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('role');

    expect($this->admin->fresh()->is_active)->toBeTrue()
        ->and($this->admin->fresh()->isAdmin())->toBeTrue();
});

// ---- Reset password -------------------------------------------------------------------------

it('resets a password: forces the change and closes every session', function () {
    $user = User::factory()->create(['email' => 'olvido@test.local', 'must_change_password' => false]);
    $user->assignRole('medico');
    loginAs('olvido@test.local', UserFactory::PASSWORD);

    $this->withToken(adminToken())->putJson("/api/v1/users/{$user->id}/password", [
        'password' => 'Restablecida-2026',
        'password_confirmation' => 'Restablecida-2026',
    ])->assertNoContent();

    $user->refresh();
    expect($user->must_change_password)->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(Hash::check('Restablecida-2026', $user->password))->toBeTrue();
});

it('does not reset the admin\'s own password through the users module', function () {
    $this->withToken(adminToken())->putJson("/api/v1/users/{$this->admin->id}/password", [
        'password' => 'Restablecida-2026',
        'password_confirmation' => 'Restablecida-2026',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

// ---- Branches -------------------------------------------------------------------------------

it('lists only active branches as options', function () {
    Branch::factory()->inactive()->create();

    $this->withToken(adminToken())->getJson('/api/v1/branches/options')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->branch->id);
});

it('returns every branch to an admin and only the assigned ones to other roles in /auth/me', function () {
    $other = Branch::factory()->create();
    $user = User::factory()->create(['email' => 'sucursal@test.local', 'must_change_password' => false]);
    $user->assignRole('recepcion');
    $user->branches()->attach($this->branch);

    $this->withToken(adminToken())->getJson('/api/v1/auth/me')->assertJsonCount(2, 'data.branches');
    app('auth')->forgetGuards();

    $this->withToken(loginAs('sucursal@test.local', UserFactory::PASSWORD))->getJson('/api/v1/auth/me')
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.id', $this->branch->id);

    expect($other->exists)->toBeTrue();
});
