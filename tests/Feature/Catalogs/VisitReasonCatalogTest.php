<?php

use App\Models\VisitReason;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VisitReasonSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('seeds the initial visit reasons idempotently', function () {
    $this->seed(VisitReasonSeeder::class);
    VisitReason::query()->where('name', 'CONTROL')->update(['is_active' => false]);
    $this->seed(VisitReasonSeeder::class);

    expect(VisitReason::query()->count())->toBe(4)
        ->and(VisitReason::query()->where('name', 'CONTROL')->value('is_active'))->toBeFalse();
});

it('lists visit reasons with filters and options', function () {
    VisitReason::factory()->create(['name' => 'CONSULTA', 'sort_order' => 1]);
    VisitReason::factory()->create(['name' => 'CURACION', 'sort_order' => 2]);
    VisitReason::factory()->inactive()->create(['name' => 'EMERGENCIA', 'sort_order' => 3]);
    $token = tokenForRole('medico');

    $this->withToken($token)->getJson('/api/v1/visit-reasons')->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.name', 'CONSULTA');
    $this->withToken($token)->getJson('/api/v1/visit-reasons?q=cura')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/visit-reasons?status=inactive')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/visit-reasons/options')->assertJsonCount(2, 'data');
});

it('requires authentication and catalogs.manage', function () {
    $reason = VisitReason::factory()->create();
    $this->getJson('/api/v1/visit-reasons')->assertUnauthorized();

    $token = tokenForRole('recepcion');
    $this->withToken($token)->postJson('/api/v1/visit-reasons', ['name' => 'CURACION', 'sort_order' => 1])->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/visit-reasons/{$reason->id}", ['name' => 'X', 'sort_order' => 1, 'is_active' => false])->assertForbidden();
});

it('creates in upper case, updates and deactivates a visit reason', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/visit-reasons', ['name' => '  curación  de heridas ', 'sort_order' => 5])
        ->assertCreated()
        ->assertJsonPath('data.name', 'CURACIÓN DE HERIDAS')
        ->json('data.id');

    $this->withToken($token)->putJson("/api/v1/visit-reasons/{$id}", ['name' => 'Curación', 'sort_order' => 6, 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'CURACIÓN')
        ->assertJsonPath('data.is_active', false);
});

it('validates the visit reason', function (array $payload, string $field) {
    VisitReason::factory()->create(['name' => 'CONSULTA']);

    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/visit-reasons', [...['name' => 'NUEVA', 'sort_order' => 1], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'duplicate name' => [['name' => 'consulta'], 'name'],
    'missing order' => [['sort_order' => null], 'sort_order'],
    'is_active on create' => [['is_active' => true], 'is_active'],
]);
