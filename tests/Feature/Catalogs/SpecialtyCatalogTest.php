<?php

use App\Models\Doctor;
use App\Models\Specialty;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SpecialtySeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('seeds the initial specialties idempotently, keeping admin edits', function () {
    $this->seed(SpecialtySeeder::class);
    Specialty::query()->where('name', 'Pediatría')->update(['sort_order' => 50]);
    $this->seed(SpecialtySeeder::class);

    expect(Specialty::query()->count())->toBe(9)
        ->and(Specialty::query()->where('is_primary_care', true)->pluck('name')->all())->toBe(['Odontología'])
        ->and(Specialty::query()->where('name', 'Pediatría')->value('sort_order'))->toBe(50);
});

it('lists specialties in form order with search, status and doctor count', function () {
    $second = Specialty::factory()->create(['name' => 'Pediatría', 'sort_order' => 2]);
    Specialty::factory()->create(['name' => 'Medicina General', 'sort_order' => 1]);
    Specialty::factory()->inactive()->create(['name' => 'Ortodoncia', 'sort_order' => 3]);
    Doctor::factory()->create(['specialty_id' => $second->id]);

    $token = tokenForRole('medico');

    $this->withToken($token)->getJson('/api/v1/specialties')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.name', 'Medicina General')
        ->assertJsonPath('data.1.doctors_count', 1);

    $this->withToken($token)->getJson('/api/v1/specialties?q=pedia')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/specialties?status=inactive')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/specialties/options')->assertJsonCount(2, 'data');
});

it('rejects specialty changes from users without catalogs.manage', function () {
    $specialty = Specialty::factory()->create();
    $token = tokenForRole('recepcion');

    $this->withToken($token)->postJson('/api/v1/specialties', ['name' => 'Dermatología', 'is_primary_care' => false, 'sort_order' => 10])->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/specialties/{$specialty->id}", ['name' => 'X', 'is_primary_care' => false, 'sort_order' => 1, 'is_active' => false])->assertForbidden();
});

it('requires authentication to read specialties', function () {
    $this->getJson('/api/v1/specialties')->assertUnauthorized();
});

it('creates, updates and deactivates a specialty', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/specialties', ['name' => '  Dermatología ', 'is_primary_care' => true, 'sort_order' => 8])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Dermatología')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $this->withToken($token)->putJson("/api/v1/specialties/{$id}", ['name' => 'Dermatología', 'is_primary_care' => false, 'sort_order' => 9, 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_primary_care', false)
        ->assertJsonPath('data.is_active', false);
});

it('validates the specialty', function (array $payload, string $field) {
    Specialty::factory()->create(['name' => 'Pediatría']);

    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/specialties', [...['name' => 'Nueva', 'is_primary_care' => false, 'sort_order' => 1], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'duplicate name ignoring case' => [['name' => 'PEDIATRÍA'], 'name'],
    'negative order' => [['sort_order' => -1], 'sort_order'],
    'is_active on create' => [['is_active' => false], 'is_active'],
]);
