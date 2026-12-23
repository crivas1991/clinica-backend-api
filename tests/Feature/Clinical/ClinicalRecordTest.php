<?php

use App\Enums\DoctorType;
use App\Models\Branch;
use App\Models\ClinicalAuditLog;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;

/*
 * Cuadro clínico: one per patient and doctor; index() is the "Historial clínico".
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->branch = Branch::factory()->create(['name' => 'Sucursal Prueba']);
    $this->patient = Patient::factory()->create();
    [$this->doctorA, $this->tokenA] = recordDoctor($this->branch);
    [$this->doctorB, $this->tokenB] = recordDoctor($this->branch);
});

function recordDoctor(Branch $branch): array
{
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('medico');
    $user->branches()->sync([$branch->id]);
    $doctor = Doctor::factory()->create(['type' => DoctorType::Internal, 'user_id' => $user->id]);

    return [$doctor, loginAs($user->email, UserFactory::PASSWORD)];
}

function callAs(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function recordUrl(Patient $patient, ?Doctor $doctor = null): string
{
    return "/api/v1/patients/{$patient->id}/clinical-records".($doctor ? "/{$doctor->id}" : '');
}

function recordBody(array $overrides = []): array
{
    return [
        'consultation_reason' => 'Dolor en molar inferior',
        'anamnesis' => 'Sin antecedentes relevantes',
        'next_visit_date' => '2027-01-10',
        'planned_procedures' => "4-10-24 retx de endo 25*\n7-10-24 profi 25*",
        'additional_service' => null,
        ...$overrides,
    ];
}

it('starts empty', function () {
    callAs($this->tokenA)->getJson(recordUrl($this->patient, $this->doctorA))
        ->assertOk()
        ->assertJsonPath('data.exists', false)
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.limits.planned_procedures', 20000);
});

it('lets a doctor open and update their cuadro clínico', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), [...recordBody(), 'branch_id' => $this->branch->id, 'consultation_reason' => "  Dolor\r\nfuerte  "])
        ->assertOk()
        ->assertJsonPath('data.exists', true)
        ->assertJsonPath('data.branch', 'Sucursal Prueba')
        ->assertJsonPath('data.consultation_reason', "Dolor\nfuerte")
        ->assertJsonPath('data.next_visit_date', '2027-01-10')
        ->assertJsonPath('data.planned_procedures', "4-10-24 retx de endo 25*\n7-10-24 profi 25*");

    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody(['additional_service' => 'Blanqueamiento', 'next_visit_date' => null]))
        ->assertOk()
        ->assertJsonPath('data.additional_service', 'Blanqueamiento')
        ->assertJsonPath('data.next_visit_date', null);

    $log = ClinicalAuditLog::query()->latest('id')->first();
    expect(ClinicalAuditLog::query()->where('action', 'clinical_record.updated')->count())->toBe(2)
        ->and($log->changes['record'])->toEqual([
            'consultation_reason' => ['old' => "Dolor\nfuerte", 'new' => 'Dolor en molar inferior'],
            'next_visit_date' => ['old' => '2027-01-10', 'new' => null],
            'additional_service' => ['old' => null, 'new' => 'Blanqueamiento'],
        ]);
});

it('does not write the bitácora when nothing changed', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertOk();
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertOk();
    expect(ClinicalAuditLog::query()->count())->toBe(1);
});

it('keeps one per doctor and lets others only read it', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertOk();

    callAs($this->tokenB)->getJson(recordUrl($this->patient, $this->doctorA))
        ->assertOk()
        ->assertJsonPath('data.consultation_reason', 'Dolor en molar inferior')
        ->assertJsonPath('data.can_edit', false);
    callAs($this->tokenB)->putJson(recordUrl($this->patient, $this->doctorA), recordBody(['anamnesis' => 'Cambio']))->assertForbidden();
    callAs($this->tokenB)->getJson(recordUrl($this->patient, $this->doctorB))->assertJsonPath('data.exists', false);
});

it('lists the historial clínico: own first, then the others', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), [...recordBody(), 'branch_id' => $this->branch->id])->assertOk();

    callAs($this->tokenB)->getJson(recordUrl($this->patient))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.doctor.id', $this->doctorB->id)
        ->assertJsonPath('data.0.is_mine', true)
        ->assertJsonPath('data.0.has_data', false)
        ->assertJsonPath('data.1.doctor.id', $this->doctorA->id)
        ->assertJsonPath('data.1.branch', 'Sucursal Prueba')
        ->assertJsonPath('data.1.has_data', true)
        ->assertJsonPath('data.1.can_edit', false);
});

it('lets the admin edit any cuadro clínico', function () {
    callAs(tokenForRole('admin'))->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertOk()->assertJsonPath('data.can_edit', true);
});

it('validates the cuadro clínico', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), [
        'consultation_reason' => str_repeat('a', 1001),
        'anamnesis' => str_repeat('a', 5001),
        'planned_procedures' => str_repeat('a', 20001),
        'additional_service' => str_repeat('a', 2001),
        'next_visit_date' => '10-01-2027',
        'branch_id' => Branch::factory()->create()->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['consultation_reason', 'anamnesis', 'planned_procedures', 'additional_service', 'next_visit_date', 'branch_id']);
});

it('accepts the longest procedures log', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody(['planned_procedures' => str_repeat('a', 20000)]))->assertOk();
});

it('hides the cuadro clínico from reception', function () {
    $token = tokenForRole('recepcion');
    callAs($token)->getJson(recordUrl($this->patient))->assertForbidden();
    callAs($token)->getJson(recordUrl($this->patient, $this->doctorA))->assertForbidden();
    callAs($token)->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertForbidden();
});

it('only has cuadros clínicos for internal doctors', function () {
    callAs($this->tokenA)->getJson(recordUrl($this->patient, Doctor::factory()->external()->create()))->assertNotFound();
});

it('does not touch the odontogram\'s last change when saving the cuadro clínico', function () {
    callAs($this->tokenA)->putJson(recordUrl($this->patient, $this->doctorA), recordBody())->assertOk();

    callAs($this->tokenA)->getJson("/api/v1/patients/{$this->patient->id}/odontograms/{$this->doctorA->id}")
        ->assertOk()
        ->assertJsonPath('data.updated_at', null);

    // The doctor's bitácora shows the cuadro clínico change.
    callAs($this->tokenA)->getJson("/api/v1/patients/{$this->patient->id}/odontograms/{$this->doctorA->id}/history")
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.action', 'clinical_record.updated');
});
