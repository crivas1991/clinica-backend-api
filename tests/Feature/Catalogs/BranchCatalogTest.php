<?php

use App\Models\Branch;
use App\Models\Department;
use App\Models\District;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->admin = User::factory()->create(['email' => 'admin@test.local', 'must_change_password' => false]);
    $this->admin->assignRole('admin');

    $department = Department::query()->create(['code' => '06', 'name' => 'San Salvador']);
    $this->district = District::query()->create(['department_id' => $department->id, 'name' => 'San Salvador', 'municipality' => 'San Salvador Centro']);
});

function catalogAdminToken(): string
{
    return loginAs('admin@test.local', UserFactory::PASSWORD);
}

function receptionToken(): string
{
    $user = User::factory()->create(['email' => 'recepcion@test.local', 'must_change_password' => false]);
    $user->assignRole('recepcion');

    return loginAs('recepcion@test.local', UserFactory::PASSWORD);
}

function branchPayload(array $overrides = []): array
{
    return array_merge([
        'code' => ' cen-01 ',
        'name' => '  Sucursal   Centro ',
        'address' => 'Calle Arce 123',
        'district_id' => test()->district->id,
        'phone' => '2222-3333',
    ], $overrides);
}

// ---- Read (any authenticated user) ----------------------------------------------------------

it('lists branches with location, search, status filter and pagination', function () {
    Branch::factory()->create(['code' => 'NOR', 'name' => 'Sucursal Norte', 'district_id' => $this->district->id]);
    Branch::factory()->inactive()->create(['code' => 'SUR', 'name' => 'Sucursal Sur', 'district_id' => $this->district->id]);

    $token = receptionToken();

    $this->withToken($token)->getJson('/api/v1/branches')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.district.department.name', 'San Salvador')
        ->assertJsonStructure(['data' => [['id', 'code', 'name', 'address', 'phone', 'is_active', 'district', 'users_count']], 'meta']);

    $this->withToken($token)->getJson('/api/v1/branches?q=norte')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'NOR');
    $this->withToken($token)->getJson('/api/v1/branches?q=sur')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/branches?status=inactive')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SUR');
    $this->withToken($token)->getJson('/api/v1/branches?status=active')->assertJsonCount(1, 'data');
});

it('returns only active branches as options', function () {
    Branch::factory()->create(['district_id' => $this->district->id]);
    Branch::factory()->inactive()->create(['district_id' => $this->district->id]);

    $this->withToken(receptionToken())->getJson('/api/v1/branches/options')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [['id', 'code', 'name']]]);
});

it('returns departments with their districts', function () {
    $this->withToken(receptionToken())->getJson('/api/v1/departments')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'San Salvador')
        ->assertJsonPath('data.0.districts.0.name', 'San Salvador');
});

it('requires authentication to read catalogs', function () {
    $this->getJson('/api/v1/branches')->assertUnauthorized();
    $this->getJson('/api/v1/departments')->assertUnauthorized();
});

// ---- Write (catalogs.manage) ----------------------------------------------------------------

it('rejects changes from users without catalogs.manage', function () {
    $branch = Branch::factory()->create(['district_id' => $this->district->id]);
    $token = receptionToken();

    $this->withToken($token)->postJson('/api/v1/branches', branchPayload())->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/branches/{$branch->id}", branchPayload(['is_active' => false]))->assertForbidden();

    expect(Branch::query()->count())->toBe(1)->and($branch->fresh()->is_active)->toBeTrue();
});

it('creates a branch, normalizing code and spaces', function () {
    $this->withToken(catalogAdminToken())->postJson('/api/v1/branches', branchPayload())
        ->assertCreated()
        ->assertJsonPath('data.code', 'CEN-01')
        ->assertJsonPath('data.name', 'Sucursal Centro')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.district.id', $this->district->id);
});

it('validates the branch', function (array $overrides, string $field) {
    Branch::factory()->create(['code' => 'DUP', 'name' => 'Sucursal Duplicada', 'district_id' => $this->district->id]);

    $this->withToken(catalogAdminToken())->postJson('/api/v1/branches', branchPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing code' => [['code' => ''], 'code'],
    'code with spaces' => [['code' => 'C E N'], 'code'],
    'duplicate code (any case)' => [['code' => 'dup'], 'code'],
    'missing name' => [['name' => ''], 'name'],
    'duplicate name' => [['name' => 'Sucursal Duplicada'], 'name'],
    'unknown district' => [['district_id' => 999999], 'district_id'],
    'invalid phone' => [['phone' => 'llamar <script>'], 'phone'],
    'is_active on create' => [['is_active' => false], 'is_active'],
]);

it('updates and deactivates a branch', function () {
    $branch = Branch::factory()->create(['code' => 'OLD', 'district_id' => $this->district->id]);

    $this->withToken(catalogAdminToken())->putJson("/api/v1/branches/{$branch->id}", branchPayload([
        'code' => 'OLD', 'name' => 'Sucursal Renombrada', 'is_active' => false,
    ]))
        ->assertOk()
        ->assertJsonPath('data.name', 'Sucursal Renombrada')
        ->assertJsonPath('data.is_active', false);
});

it('keeps its own code and name when updating (unique ignores itself)', function () {
    $branch = Branch::factory()->create(['code' => 'CEN-01', 'name' => 'Sucursal Centro', 'district_id' => $this->district->id]);

    $this->withToken(catalogAdminToken())->putJson("/api/v1/branches/{$branch->id}", branchPayload(['is_active' => true]))
        ->assertOk();
});

it('requires is_active on update', function () {
    $branch = Branch::factory()->create(['district_id' => $this->district->id]);

    $this->withToken(catalogAdminToken())->putJson("/api/v1/branches/{$branch->id}", branchPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_active');
});

it('hides a deactivated branch from its users', function () {
    $branch = Branch::factory()->create(['district_id' => $this->district->id]);
    $user = User::factory()->create(['email' => 'cajera@test.local', 'must_change_password' => false]);
    $user->assignRole('recepcion');
    $user->branches()->attach($branch);

    $this->withToken(catalogAdminToken())->putJson("/api/v1/branches/{$branch->id}", branchPayload([
        'code' => $branch->code, 'name' => $branch->name, 'is_active' => false,
    ]))->assertOk();
    app('auth')->forgetGuards();

    $this->withToken(loginAs('cajera@test.local', UserFactory::PASSWORD))->getJson('/api/v1/auth/me')
        ->assertJsonCount(0, 'data.branches');
});
