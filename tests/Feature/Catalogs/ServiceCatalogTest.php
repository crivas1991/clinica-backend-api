<?php

use App\Models\Service;
use App\Models\Specialty;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\SpecialtySeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->dental = Specialty::factory()->create(['name' => 'Odontología']);
});

function servicePayload(array $overrides = []): array
{
    return array_merge([
        'name' => '  Profilaxis   Adulto ',
        'specialty_id' => test()->dental->id,
        'description' => "Limpieza dental.\nIncluye pulido.",
        'price' => '35.5',
        'duration_minutes' => 45,
    ], $overrides);
}

it('lists services with specialty, price as string and filters', function () {
    $other = Specialty::factory()->create(['name' => 'Pediatría']);
    Service::factory()->create(['code' => 'ODO-01', 'name' => 'Profilaxis Adulto', 'specialty_id' => $this->dental->id, 'price' => 35]);
    Service::factory()->create(['code' => 'PED-01', 'name' => 'Consulta Pediátrica', 'specialty_id' => $other->id]);
    Service::factory()->inactive()->create(['code' => 'GEN-01', 'name' => 'Certificado médico']);

    $token = tokenForRole('recepcion');

    $this->withToken($token)->getJson('/api/v1/services')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.2.name', 'Profilaxis Adulto')
        ->assertJsonPath('data.2.price', '35.00')
        ->assertJsonPath('data.2.specialty.name', 'Odontología');

    $this->withToken($token)->getJson('/api/v1/services?q=odo-01')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/services?q=consulta')->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("/api/v1/services?specialty_id={$other->id}")->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson('/api/v1/services?status=inactive')->assertJsonCount(1, 'data');
});

it('offers the services of a specialty plus the general ones', function () {
    Service::factory()->create(['name' => 'Profilaxis', 'specialty_id' => $this->dental->id]);
    Service::factory()->create(['name' => 'Consulta Pediátrica', 'specialty_id' => Specialty::factory()->create()->id]);
    Service::factory()->create(['name' => 'Curación', 'specialty_id' => null]);
    Service::factory()->inactive()->create(['name' => 'Inactivo', 'specialty_id' => $this->dental->id]);
    $token = tokenForRole('medico');

    $this->withToken($token)->getJson('/api/v1/services/options')->assertJsonCount(3, 'data');
    $this->withToken($token)->getJson("/api/v1/services/options?specialty_id={$this->dental->id}")
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Curación')
        ->assertJsonPath('data.1.name', 'Profilaxis');
});

it('requires authentication and catalogs.manage', function () {
    $service = Service::factory()->create();
    $this->getJson('/api/v1/services')->assertUnauthorized();

    $token = tokenForRole('recepcion');
    $this->withToken($token)->postJson('/api/v1/services', servicePayload())->assertForbidden();
    $this->withToken($token)->putJson("/api/v1/services/{$service->id}", servicePayload(['is_active' => false]))->assertForbidden();
});

it('creates a service, normalizing name and price', function () {
    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/services', servicePayload())
        ->assertCreated()
        ->assertJsonPath('data.name', 'Profilaxis Adulto')
        ->assertJsonPath('data.description', "Limpieza dental.\nIncluye pulido.")
        ->assertJsonPath('data.price', '35.50')
        ->assertJsonPath('data.duration_minutes', 45)
        ->assertJsonPath('data.is_active', true);
});

it('assigns consecutive 4-digit codes from 1000 and ignores a code sent by the client', function () {
    $token = tokenForRole('admin');

    $first = $this->withToken($token)->postJson('/api/v1/services', servicePayload(['code' => 'HACK-1']))
        ->assertCreated()
        ->json('data.code');
    $second = $this->withToken($token)->postJson('/api/v1/services', servicePayload(['name' => 'Corona Porcelana']))
        ->assertCreated()
        ->json('data.code');

    // The sequence is not rolled back between tests, so only the format and the order are checked.
    expect($first)->toMatch('/^\d{4,}$/')
        ->and((int) $first)->toBeGreaterThanOrEqual(1000)
        ->and((int) $second)->toBe((int) $first + 1)
        ->and(Service::query()->where('code', 'HACK-1')->exists())->toBeFalse();
});

it('starts the code sequence at 1000', function () {
    $sequence = DB::selectOne("select start_value, min_value from pg_sequences where sequencename = 'services_code_seq'");

    expect((int) $sequence->start_value)->toBe(1000)->and((int) $sequence->min_value)->toBe(1000);
});

it('does not let the code be changed', function () {
    $service = Service::factory()->create()->refresh();
    $code = $service->code;

    $this->withToken(tokenForRole('admin'))->putJson("/api/v1/services/{$service->id}", servicePayload(['code' => '9999', 'is_active' => true]))
        ->assertOk()
        ->assertJsonPath('data.code', $code);
});

it('updates and deactivates a service, keeping its inactive specialty', function () {
    $service = Service::factory()->create(['specialty_id' => $this->dental->id]);
    $this->dental->update(['is_active' => false]);

    $this->withToken(tokenForRole('admin'))->putJson("/api/v1/services/{$service->id}", servicePayload(['price' => 40, 'is_active' => false]))
        ->assertOk()
        ->assertJsonPath('data.price', '40.00')
        ->assertJsonPath('data.specialty.id', $this->dental->id)
        ->assertJsonPath('data.is_active', false);
});

it('validates the service', function (array|Closure $overrides, string $field) {
    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/services', servicePayload($overrides instanceof Closure ? $overrides() : $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'inactive specialty' => [fn () => ['specialty_id' => Specialty::factory()->inactive()->create()->id], 'specialty_id'],
    'missing price' => [['price' => ''], 'price'],
    'negative price' => [['price' => -1], 'price'],
    'three decimals' => [['price' => '10.999'], 'price'],
    'price as text' => [['price' => 'diez'], 'price'],
    'duration too short' => [['duration_minutes' => 2], 'duration_minutes'],
    'duration too long' => [['duration_minutes' => 600], 'duration_minutes'],
    'long description' => [['description' => str_repeat('a', 1001)], 'description'],
    'is_active on create' => [['is_active' => true], 'is_active'],
]);

it('seeds the reference service catalog idempotently, keeping admin edits', function () {
    $this->seed(SpecialtySeeder::class);
    $this->seed(ServiceSeeder::class);

    $crown = Service::query()->where('name', 'Corona de Porcelana')->sole();
    expect(Service::query()->count())->toBe(53)
        ->and($crown->price)->toBe('143.44')
        ->and($crown->specialty->name)->toBe('Odontología')
        ->and(Service::query()->where('name', 'Control de Ortodoncia')->sole()->specialty->name)->toBe('Ortodoncia');

    $crown->update(['price' => 150]);
    $this->seed(ServiceSeeder::class);

    expect(Service::query()->count())->toBe(53)
        ->and($crown->fresh()->price)->toBe('150.00');
});
