<?php

use App\Models\Branch;
use App\Models\Room;
use App\Models\Specialty;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create(['name' => 'Sucursal Norte']);
    $this->specialty = Specialty::factory()->create(['name' => 'Odontología']);
});

function roomPayload(array $overrides = []): array
{
    return array_merge([
        'branch_id' => test()->branch->id,
        'name' => '  Dental   1 ',
        'specialty_id' => test()->specialty->id,
        'icon' => 'tooth',
        'sort_order' => 1,
    ], $overrides);
}

it('lists rooms with branch, specialty and filters', function () {
    $other = Branch::factory()->create(['name' => 'Sucursal Sur']);
    Room::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Dental 1', 'specialty_id' => $this->specialty->id, 'sort_order' => 1]);
    Room::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Cardiología', 'sort_order' => 2]);
    Room::factory()->inactive()->create(['branch_id' => $other->id, 'name' => 'Ultrasonografía']);

    $token = tokenForRole('recepcion');

    $this->withToken($token)->getJson('/api/v1/rooms')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.name', 'Dental 1')
        ->assertJsonPath('data.0.branch.name', 'Sucursal Norte')
        ->assertJsonPath('data.0.specialty.name', 'Odontología')
        ->assertJsonPath('data.0.icon', 'stethoscope');

    $this->withToken($token)->getJson("/api/v1/rooms?branch_id={$other->id}")->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/rooms?q=dental')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/rooms?status=inactive')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("/api/v1/rooms/options?branch_id={$this->branch->id}")->assertJsonCount(2, 'data');
});

it('hides rooms of inactive branches from the options', function () {
    $closed = Branch::factory()->inactive()->create();
    Room::factory()->create(['branch_id' => $closed->id]);

    $this->withToken(tokenForRole('medico'))->getJson('/api/v1/rooms/options')->assertJsonCount(0, 'data');
});

it('requires authentication and catalogs.manage', function () {
    $room = Room::factory()->create(['branch_id' => $this->branch->id]);
    $this->getJson('/api/v1/rooms')->assertUnauthorized();

    $token = tokenForRole('recepcion');
    $this->withToken($token)->postJson('/api/v1/rooms', roomPayload())->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/rooms/{$room->id}", roomPayload(['is_active' => false]))->assertForbidden();
});

it('creates, updates and deactivates a room', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/rooms', roomPayload())
        ->assertCreated()
        ->assertJsonPath('data.name', 'Dental 1')
        ->assertJsonPath('data.icon', 'tooth')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $this->withToken($token)->putJson("/api/v1/rooms/{$id}", roomPayload(['name' => 'Dental 1', 'specialty_id' => null, 'icon' => 'bed', 'is_active' => false]))
        ->assertOk()
        ->assertJsonPath('data.specialty', null)
        ->assertJsonPath('data.icon', 'bed')
        ->assertJsonPath('data.is_active', false);
});

it('allows the same room name in another branch only', function () {
    Room::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Dental 1']);
    $other = Branch::factory()->create();
    $token = tokenForRole('admin');

    $this->withToken($token)->postJson('/api/v1/rooms', roomPayload(['name' => 'DENTAL 1']))->assertJsonValidationErrors('name');
    $this->withToken($token)->postJson('/api/v1/rooms', roomPayload(['branch_id' => $other->id]))->assertCreated();
});

it('validates the room', function (array|Closure $overrides, string $field) {
    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/rooms', roomPayload($overrides instanceof Closure ? $overrides() : $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'missing branch' => [['branch_id' => null], 'branch_id'],
    'inactive branch' => [fn () => ['branch_id' => Branch::factory()->inactive()->create()->id], 'branch_id'],
    'inactive specialty' => [fn () => ['specialty_id' => Specialty::factory()->inactive()->create()->id], 'specialty_id'],
    'unknown icon' => [['icon' => '<script>'], 'icon'],
    'order out of range' => [['sort_order' => 1000], 'sort_order'],
    'is_active on create' => [['is_active' => true], 'is_active'],
]);

it('keeps an inactive branch and specialty the room already has', function () {
    $room = Room::factory()->create(['branch_id' => $this->branch->id, 'specialty_id' => $this->specialty->id, 'name' => 'Dental 1']);
    $this->branch->update(['is_active' => false]);
    $this->specialty->update(['is_active' => false]);

    $this->withToken(tokenForRole('admin'))->putJson("/api/v1/rooms/{$room->id}", roomPayload(['sort_order' => 5, 'is_active' => true]))
        ->assertOk()
        ->assertJsonPath('data.sort_order', 5);
});
