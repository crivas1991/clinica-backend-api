<?php

use App\Enums\DoctorType;
use App\Models\Branch;
use App\Models\ClinicProfile;
use App\Models\Doctor;
use App\Models\Medication;
use App\Models\Patient;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;

/*
 * Medication catalog and recetas.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->patient = Patient::factory()->create();
    $this->branch = Branch::factory()->create(['address' => 'Calle 1, San Salvador', 'phone' => '2222-0000']);
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('medico');
    $user->branches()->attach($this->branch->id);
    $this->doctor = Doctor::factory()->create(['type' => DoctorType::Internal, 'user_id' => $user->id, 'license_number' => 'JVPO-1234']);
    $this->tokenDoctor = loginAs($user->email, UserFactory::PASSWORD);
    $this->amoxicillin = Medication::query()->create(['name' => 'Amoxicilina', 'presentation' => 'Cápsulas 500 mg', 'created_by' => $user->id]);
    $this->ibuprofen = Medication::query()->create(['name' => 'Ibuprofeno', 'presentation' => 'Tabletas 400 mg', 'created_by' => $user->id]);
});

function rxAs(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function rxBody(array $overrides = []): array
{
    return [
        'branch_id' => test()->branch->id,
        'next_visit_date' => now()->addDays(7)->format('Y-m-d'),
        'items' => [
            ['medication_id' => test()->amoxicillin->id, 'route' => 'oral', 'indications' => "1 cápsula cada 8 horas\npor 7 días"],
            ['medication_id' => test()->ibuprofen->id, 'route' => 'oral', 'indications' => '1 tableta cada 8 horas si hay dolor'],
        ],
        ...$overrides,
    ];
}

it('lets a doctor issue a receta with everything the print needs', function () {
    ClinicProfile::query()->create(['trade_name' => 'Centro Médico San Francisco']);

    $id = rxAs($this->tokenDoctor)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody())
        ->assertCreated()
        ->assertJsonPath('data.clinic.trade_name', 'Centro Médico San Francisco')
        ->assertJsonPath('data.branch.address', 'Calle 1, San Salvador')
        ->assertJsonPath('data.doctor.license_number', 'JVPO-1234')
        ->assertJsonPath('data.items.0.medication', 'Amoxicilina · Cápsulas 500 mg')
        ->assertJsonPath('data.items.0.route_label', 'Oral')
        ->assertJsonPath('data.items.0.indications', "1 cápsula cada 8 horas\npor 7 días")
        ->json('data.id');

    // A later catalog correction does not change the issued receta.
    $this->amoxicillin->update(['name' => 'Amoxicilina corregida']);
    rxAs($this->tokenDoctor)->getJson("/api/v1/prescriptions/{$id}")->assertOk()->assertJsonPath('data.items.0.medication', 'Amoxicilina · Cápsulas 500 mg');

    rxAs($this->tokenDoctor)->getJson("/api/v1/patients/{$this->patient->id}/prescriptions")
        ->assertOk()
        ->assertJsonPath('data.can_create', true)
        ->assertJsonPath('data.prescriptions.0.is_mine', true)
        ->assertJsonCount(2, 'data.prescriptions.0.medications')
        ->assertJsonCount(9, 'data.routes');
});

it('validates the receta', function () {
    $inactive = Medication::query()->create(['name' => 'Retirado', 'is_active' => false, 'created_by' => $this->doctor->user_id]);

    rxAs($this->tokenDoctor)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody(['items' => []]))
        ->assertUnprocessable()->assertJsonValidationErrors(['items']);
    rxAs($this->tokenDoctor)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody([
        'next_visit_date' => now()->subDay()->format('Y-m-d'),
        'branch_id' => Branch::factory()->create()->id,
        'items' => [
            ['medication_id' => $inactive->id, 'route' => 'oral', 'indications' => 'x'],
            ['medication_id' => $this->ibuprofen->id, 'route' => 'rectal', 'indications' => str_repeat('a', 501)],
        ],
    ]))->assertUnprocessable()->assertJsonValidationErrors([
        'next_visit_date', 'branch_id', 'items.0.medication_id', 'items.0.indications', 'items.1.route', 'items.1.indications',
    ]);
});

it('lets only doctors issue recetas; the admin reads them and reception sees nothing', function () {
    rxAs($this->tokenDoctor)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody())->assertCreated();
    $admin = tokenForRole('admin');
    $reception = tokenForRole('recepcion');

    rxAs($admin)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody())->assertForbidden();
    rxAs($admin)->getJson("/api/v1/patients/{$this->patient->id}/prescriptions")->assertOk()->assertJsonPath('data.can_create', false);

    rxAs($reception)->getJson("/api/v1/patients/{$this->patient->id}/prescriptions")->assertForbidden();
    rxAs($reception)->postJson("/api/v1/patients/{$this->patient->id}/prescriptions", rxBody())->assertForbidden();
});

it('lets a doctor quick-register a medication but only the admin correct or deactivate it', function () {
    $id = rxAs($this->tokenDoctor)->postJson('/api/v1/medications', ['name' => '  Paracetamol ', 'presentation' => 'Tabletas  500 mg'])
        ->assertCreated()
        ->assertJsonPath('data.display_name', 'Paracetamol · Tabletas 500 mg')
        ->json('data.id');

    rxAs($this->tokenDoctor)->postJson('/api/v1/medications', ['name' => 'PARACETAMOL', 'presentation' => 'tabletas 500 mg'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    // Same name, another presentation: allowed.
    rxAs($this->tokenDoctor)->postJson('/api/v1/medications', ['name' => 'Paracetamol', 'presentation' => 'Jarabe 120 mg/5 ml'])->assertCreated();

    rxAs($this->tokenDoctor)->putJson("/api/v1/medications/{$id}", ['name' => 'Paracetamol', 'presentation' => null, 'is_active' => false])->assertForbidden();
    rxAs(tokenForRole('recepcion'))->postJson('/api/v1/medications', ['name' => 'Algo'])->assertForbidden();

    $admin = tokenForRole('admin');
    rxAs($admin)->putJson("/api/v1/medications/{$id}", ['name' => 'Acetaminofén', 'presentation' => 'Tabletas 500 mg', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);

    rxAs($this->tokenDoctor)->getJson('/api/v1/medications/options?q=acetamin')->assertOk()->assertJsonCount(0, 'data');
    rxAs($this->tokenDoctor)->getJson('/api/v1/medications/options?q=amoxi')->assertOk()->assertJsonPath('data.0.id', $this->amoxicillin->id);
    rxAs($admin)->getJson('/api/v1/medications?status=inactive')->assertOk()->assertJsonPath('meta.total', 1);
});
