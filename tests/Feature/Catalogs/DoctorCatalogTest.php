<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->specialty = Specialty::factory()->create(['name' => 'Pediatría']);
    $this->branch = Branch::factory()->create();
});

function internalDoctorPayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => '  Ana  María ',
        'last_name' => 'Pérez',
        'type' => 'internal',
        'specialty_id' => test()->specialty->id,
        'license_number' => ' jvpm-1234 ',
        'phone' => '7777-8888',
        'email' => ' Ana.Perez@Example.com ',
        'branch_ids' => [test()->branch->id],
    ], $overrides);
}

// ---- Read ----------------------------------------------------------------------------------

it('lists doctors with filters for any authenticated user', function () {
    $other = Branch::factory()->create();
    Doctor::factory()->create(['last_name' => 'Alvarado', 'specialty_id' => $this->specialty->id])->branches()->attach($this->branch);
    Doctor::factory()->create(['last_name' => 'Bonilla'])->branches()->attach($other);
    Doctor::factory()->external()->create(['last_name' => 'Castro']);
    Doctor::factory()->inactive()->create(['last_name' => 'Duarte']);

    $token = tokenForRole('recepcion');

    $this->withToken($token)->getJson('/api/v1/doctors')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.last_name', 'Alvarado')
        ->assertJsonPath('data.0.specialty.name', 'Pediatría')
        ->assertJsonPath('data.0.branches.0.id', $this->branch->id);

    $this->withToken($token)->getJson('/api/v1/doctors?q=castro')->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'external');
    $this->withToken($token)->getJson('/api/v1/doctors?type=external')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("/api/v1/doctors?specialty_id={$this->specialty->id}")->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("/api/v1/doctors?branch_id={$other->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_name', 'Bonilla');
    $this->withToken($token)->getJson('/api/v1/doctors?status=inactive')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/doctors/options')->assertJsonCount(3, 'data');
    $this->withToken($token)->getJson('/api/v1/doctors/options?type=external')->assertJsonCount(1, 'data');
});

it('does not expose doctor endpoints to guests', function () {
    $this->getJson('/api/v1/doctors')->assertUnauthorized();
    $this->postJson('/api/v1/doctors/external', ['first_name' => 'Ana', 'last_name' => 'Ruiz'])->assertUnauthorized();
});

// ---- Write ---------------------------------------------------------------------------------

it('rejects doctor changes from users without catalogs.manage', function () {
    $doctor = Doctor::factory()->create();
    $token = tokenForRole('recepcion');

    $this->withToken($token)->postJson('/api/v1/doctors', internalDoctorPayload())->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/doctors/{$doctor->id}", internalDoctorPayload(['is_active' => false]))->assertForbidden();
    $this->withToken($token)->getJson('/api/v1/doctors/linkable-users')->assertForbidden();

    expect(Doctor::query()->count())->toBe(1);
});

it('creates an internal doctor, normalizing the data', function () {
    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/doctors', internalDoctorPayload())
        ->assertCreated()
        ->assertJsonPath('data.full_name', 'Ana María Pérez')
        ->assertJsonPath('data.license_number', 'JVPM-1234')
        ->assertJsonPath('data.email', 'ana.perez@example.com')
        ->assertJsonPath('data.branches.0.id', $this->branch->id)
        ->assertJsonPath('data.is_active', true);
});

it('creates an external doctor without specialty, branches or user', function () {
    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/doctors', [
        'first_name' => 'Luis', 'last_name' => 'Gómez', 'type' => 'external',
    ])
        ->assertCreated()
        ->assertJsonPath('data.type', 'external')
        ->assertJsonPath('data.specialty', null)
        ->assertJsonCount(0, 'data.branches');
});

it('validates the doctor', function (array $overrides, string $field) {
    Doctor::factory()->create(['license_number' => 'JVPM-0001']);

    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/doctors', internalDoctorPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing first name' => [['first_name' => ''], 'first_name'],
    'invalid type' => [['type' => 'otro'], 'type'],
    'internal without specialty' => [['specialty_id' => null], 'specialty_id'],
    'internal without branches' => [['branch_ids' => []], 'branch_ids'],
    'inactive specialty' => [fn () => ['specialty_id' => Specialty::factory()->inactive()->create()->id], 'specialty_id'],
    'inactive branch' => [fn () => ['branch_ids' => [Branch::factory()->inactive()->create()->id]], 'branch_ids.0'],
    'duplicate license' => [['license_number' => 'jvpm-0001'], 'license_number'],
    'invalid email' => [['email' => 'no-es-correo'], 'email'],
    'external with branches' => [['type' => 'external'], 'branch_ids'],
    'is_active on create' => [['is_active' => true], 'is_active'],
]);

it('links an internal doctor to a user with the medico role only', function () {
    $doctorUser = User::factory()->create();
    $doctorUser->assignRole('medico');
    $receptionist = User::factory()->create();
    $receptionist->assignRole('recepcion');
    $token = tokenForRole('admin');

    $this->withToken($token)->getJson('/api/v1/doctors/linkable-users')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $doctorUser->id);

    $this->withToken($token)->postJson('/api/v1/doctors', internalDoctorPayload(['user_id' => $receptionist->id]))
        ->assertJsonValidationErrors('user_id');

    $this->withToken($token)->postJson('/api/v1/doctors', internalDoctorPayload(['user_id' => $doctorUser->id]))
        ->assertCreated()
        ->assertJsonPath('data.user.id', $doctorUser->id);

    // Already linked: no longer offered and cannot be linked twice.
    $this->withToken($token)->getJson('/api/v1/doctors/linkable-users')->assertJsonCount(0, 'data');
    $this->withToken($token)->postJson('/api/v1/doctors', internalDoctorPayload(['user_id' => $doctorUser->id, 'license_number' => null]))
        ->assertJsonValidationErrors('user_id');
});

it('updates a doctor, keeping a specialty that was deactivated afterwards', function () {
    $doctor = Doctor::factory()->create(['specialty_id' => $this->specialty->id]);
    $doctor->branches()->attach($this->branch);
    $this->specialty->update(['is_active' => false]);
    $newBranch = Branch::factory()->create();

    $this->withToken(tokenForRole('admin'))->putJson("/api/v1/doctors/{$doctor->id}", internalDoctorPayload([
        'license_number' => $doctor->license_number,
        'branch_ids' => [$newBranch->id],
        'is_active' => false,
    ]))
        ->assertOk()
        ->assertJsonPath('data.specialty.id', $this->specialty->id)
        ->assertJsonPath('data.is_active', false)
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.id', $newBranch->id);
});

it('turning a doctor external drops branches and user', function () {
    $doctorUser = User::factory()->create();
    $doctorUser->assignRole('medico');
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
    $doctor->branches()->attach($this->branch);

    $this->withToken(tokenForRole('admin'))->putJson("/api/v1/doctors/{$doctor->id}", [
        'first_name' => $doctor->first_name, 'last_name' => $doctor->last_name, 'type' => 'external', 'is_active' => true,
    ])
        ->assertOk()
        ->assertJsonCount(0, 'data.branches')
        ->assertJsonPath('data.user', null);
});

// ---- Quick external doctor ("Referido por") ------------------------------------------------

it('lets reception quick-create an external doctor', function () {
    $this->withToken(tokenForRole('recepcion'))->postJson('/api/v1/doctors/external', [
        'first_name' => ' Carlos ', 'last_name' => 'Méndez', 'phone' => '2211-3344',
        // Extra fields are ignored: it is always external, without license or user.
        'type' => 'internal', 'user_id' => 1,
    ])
        ->assertCreated()
        ->assertJsonPath('data.full_name', 'Carlos Méndez')
        ->assertJsonPath('data.type', 'external');

    expect(Doctor::query()->sole())->user_id->toBeNull()->specialty_id->toBeNull();
});

it('validates the quick external doctor', function () {
    $this->withToken(tokenForRole('medico'))->postJson('/api/v1/doctors/external', ['first_name' => '', 'last_name' => 'X', 'phone' => 'abc'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'phone']);
});
