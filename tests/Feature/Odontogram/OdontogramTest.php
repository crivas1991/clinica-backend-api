<?php

use App\Enums\DoctorType;
use App\Models\ClinicalAuditLog;
use App\Models\Doctor;
use App\Models\OdontogramMark;
use App\Models\Patient;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/*
 * Odontograms: one per doctor and patient, each updated over time, plus the first-visit view and
 * the bitácora of changes.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->patient = Patient::factory()->create();
    [$this->doctorA, $this->tokenA] = dentist();
    [$this->doctorB, $this->tokenB] = dentist();
});

/** A user with the medico role linked to an internal doctor. */
function dentist(): array
{
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('medico');
    $doctor = Doctor::factory()->create(['type' => DoctorType::Internal, 'user_id' => $user->id]);

    return [$doctor, loginAs($user->email, UserFactory::PASSWORD)];
}

/** Calls as the token's user (the auth guard would otherwise keep the previous request's user). */
function asUser(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function odontogramUrl(Patient $patient, Doctor $doctor, string $suffix = ''): string
{
    return "/api/v1/patients/{$patient->id}/odontograms/{$doctor->id}{$suffix}";
}

function filling(int $tooth, string $surface, string $status = 'required', ?string $note = null): array
{
    return ['tooth' => $tooth, 'surface' => $surface, 'type' => 'filling', 'status' => $status, 'note' => $note];
}

it('starts empty', function () {
    asUser($this->tokenA)->getJson(odontogramUrl($this->patient, $this->doctorA))
        ->assertOk()
        ->assertJsonPath('data.marks', [])
        ->assertJsonPath('data.assessment', null)
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.first_visit_date', null);
});

it('lets a doctor paint their odontogram and fill their oral assessment', function () {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [
            filling(36, 'occlusal', 'existing', '  Caries   profunda '),
            filling(36, 'mesial'),
            ['tooth' => 18, 'surface' => null, 'type' => 'extraction', 'status' => 'performed'],
            ['tooth' => 55, 'type' => 'crown', 'status' => 'other'],
        ],
        'assessment' => [
            'teeth_count' => 31, 'tartar_level' => 'moderate', 'periodontal_condition' => null,
            'presumptive_diagnosis' => '  Caries en 36 ', 'treatment_plan' => '',
        ],
    ])->assertOk()
        ->assertJsonCount(4, 'data.marks')
        ->assertJsonPath('data.marks.0.tooth', 18)
        ->assertJsonPath('data.marks.2.note', 'Caries profunda')
        ->assertJsonPath('data.assessment.teeth_count', 31)
        ->assertJsonPath('data.assessment.tartar_level', 'moderate')
        ->assertJsonPath('data.assessment.periodontal_condition', null)
        ->assertJsonPath('data.assessment.presumptive_diagnosis', 'Caries en 36')
        ->assertJsonPath('data.assessment.treatment_plan', null)
        ->assertJsonPath('data.first_visit_date', now()->toDateString());
});

it('keeps a separate odontogram per doctor', function () {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), ['marks' => [filling(36, 'occlusal')], 'assessment' => ['periodontal_condition' => 'gingivitis']])->assertOk();
    asUser($this->tokenB)->putJson(odontogramUrl($this->patient, $this->doctorB), ['marks' => [filling(11, 'vestibular'), filling(36, 'occlusal', 'performed')], 'assessment' => null])->assertOk();

    asUser($this->tokenB)->getJson(odontogramUrl($this->patient, $this->doctorA))
        ->assertOk()
        ->assertJsonCount(1, 'data.marks')
        ->assertJsonPath('data.marks.0.status', 'required')
        ->assertJsonPath('data.assessment.periodontal_condition', 'gingivitis')
        ->assertJsonPath('data.can_edit', false)
        ->assertJsonPath('data.can_view_history', false);

    asUser($this->tokenB)->getJson(odontogramUrl($this->patient, $this->doctorB))
        ->assertJsonCount(2, 'data.marks')
        ->assertJsonPath('data.assessment', null);

    // The list: own first, then the others that have data.
    asUser($this->tokenB)->getJson("/api/v1/patients/{$this->patient->id}/odontograms")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $this->doctorB->id)
        ->assertJsonPath('data.0.is_mine', true)
        ->assertJsonPath('data.0.can_edit', true)
        ->assertJsonPath('data.1.id', $this->doctorA->id)
        ->assertJsonPath('data.1.can_edit', false);
});

it('lists the own odontogram even when it is still empty', function () {
    asUser($this->tokenA)->getJson("/api/v1/patients/{$this->patient->id}/odontograms")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_mine', true)
        ->assertJsonPath('data.0.has_data', false);
});

it('does not let a doctor edit another doctor\'s odontogram', function () {
    asUser($this->tokenB)->putJson(odontogramUrl($this->patient, $this->doctorA), ['marks' => [filling(36, 'occlusal')], 'assessment' => null])
        ->assertForbidden();
    asUser($this->tokenB)->getJson(odontogramUrl($this->patient, $this->doctorA, '/history'))->assertForbidden();
    expect(OdontogramMark::query()->count())->toBe(0);
});

it('lets the admin edit any odontogram and records it in the bitácora', function () {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [filling(36, 'occlusal', 'required', 'Caries')],
        'assessment' => ['tartar_level' => 'mild', 'presumptive_diagnosis' => 'Caries en 36'],
    ])->assertOk();

    $admin = User::factory()->create(['name' => 'Admin Bitácora', 'must_change_password' => false]);
    $admin->assignRole('admin');
    $adminToken = loginAs($admin->email, UserFactory::PASSWORD);

    asUser($adminToken)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [filling(36, 'occlusal', 'performed', 'Resina'), ['tooth' => 18, 'type' => 'extraction', 'status' => 'existing']],
        'assessment' => ['tartar_level' => 'severe', 'presumptive_diagnosis' => 'Caries en 36'],
    ])->assertOk()
        ->assertJsonPath('data.updated_by', 'Admin Bitácora')
        ->assertJsonPath('data.can_edit', true);

    $history = asUser($this->tokenA)->getJson(odontogramUrl($this->patient, $this->doctorA, '/history'))
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.user', 'Admin Bitácora')
        ->json('data.0.changes');

    expect($history['assessment'])->toEqual(['tartar_level' => ['old' => 'mild', 'new' => 'severe']])
        ->and($history['marks']['added'])->toHaveCount(2)
        ->and($history['marks']['removed'])->toEqual([['tooth' => 36, 'surface' => 'occlusal', 'type' => 'filling', 'status' => 'required', 'note' => 'Caries']])
        ->and(ClinicalAuditLog::query()->latest('id')->value('ip_address'))->not->toBeNull();
});

it('does not write the bitácora when nothing changed', function () {
    $body = ['marks' => [filling(36, 'occlusal', 'existing', 'Nota')], 'assessment' => ['tartar_level' => 'mild']];
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), $body)->assertOk();
    $id = OdontogramMark::query()->value('id');

    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), $body)->assertOk();
    expect(OdontogramMark::query()->count())->toBe(1)
        ->and(OdontogramMark::query()->current()->value('id'))->toBe($id)
        ->and(ClinicalAuditLog::query()->count())->toBe(1);
});

it('keeps the history and shows how it was on the first visit', function () {
    Carbon::setTestNow('2026-12-01 10:00:00');
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), ['marks' => [filling(36, 'occlusal'), filling(11, 'vestibular')], 'assessment' => null])->assertOk();

    // A week later: 36 was treated (blue → green), 11 erased, 21 new.
    Carbon::setTestNow('2026-12-08 10:00:00');
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [filling(36, 'occlusal', 'performed', 'Resina'), filling(21, 'distal')],
        'assessment' => null,
    ])->assertOk()
        ->assertJsonPath('data.marks.0.tooth', 21)
        ->assertJsonPath('data.marks.1.status', 'performed');

    asUser($this->tokenB)->getJson(odontogramUrl($this->patient, $this->doctorA, '?view=first'))
        ->assertOk()
        ->assertJsonPath('data.first_visit_date', '2026-12-01')
        ->assertJsonCount(2, 'data.marks')
        ->assertJsonPath('data.marks.0.tooth', 11)
        ->assertJsonPath('data.marks.1.status', 'required');

    expect(OdontogramMark::query()->count())->toBe(4)
        ->and(OdontogramMark::query()->current()->count())->toBe(2);
    Carbon::setTestNow();
});

it('validates the marks', function (array $mark, string $error) {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), ['marks' => [$mark], 'assessment' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$error]);
})->with([
    'tooth that does not exist' => [filling(19, 'occlusal'), 'marks.0.tooth'],
    'deciduous tooth that does not exist' => [filling(56, 'occlusal'), 'marks.0.tooth'],
    'unknown surface' => [filling(36, 'top'), 'marks.0.surface'],
    'unknown status' => [filling(36, 'occlusal', 'filtered'), 'marks.0.status'],
    'unknown type' => [['tooth' => 36, 'type' => 'implant', 'status' => 'required'], 'marks.0.type'],
    'filling without surface' => [['tooth' => 36, 'type' => 'filling', 'status' => 'required'], 'marks.0.surface'],
    'crown on a surface' => [['tooth' => 36, 'surface' => 'occlusal', 'type' => 'crown', 'status' => 'required'], 'marks.0.surface'],
    'note too long' => [filling(36, 'occlusal', 'required', str_repeat('a', 256)), 'marks.0.note'],
    'unknown key' => [[...filling(36, 'occlusal'), 'color' => 'red'], 'marks.0'],
]);

it('rejects two marks on the same position', function () {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [filling(36, 'occlusal'), filling(36, 'occlusal', 'performed')], 'assessment' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors(['marks.1.tooth']);
});

it('validates the oral assessment', function () {
    asUser($this->tokenA)->putJson(odontogramUrl($this->patient, $this->doctorA), [
        'marks' => [],
        'assessment' => ['teeth_count' => 53, 'tartar_level' => 'yes', 'periodontal_condition' => 'caries', 'presumptive_diagnosis' => str_repeat('a', 1001)],
    ])->assertUnprocessable()->assertJsonValidationErrors(['assessment.teeth_count', 'assessment.tartar_level', 'assessment.periodontal_condition', 'assessment.presumptive_diagnosis']);
});

it('hides the clinical part from reception', function () {
    $token = tokenForRole('recepcion');
    asUser($token)->getJson("/api/v1/patients/{$this->patient->id}/odontograms")->assertForbidden();
    asUser($token)->getJson(odontogramUrl($this->patient, $this->doctorA))->assertForbidden();
    asUser($token)->putJson(odontogramUrl($this->patient, $this->doctorA), ['marks' => [], 'assessment' => null])->assertForbidden();
});

it('only has odontograms for internal doctors', function () {
    $external = Doctor::factory()->external()->create();
    asUser($this->tokenA)->getJson(odontogramUrl($this->patient, $external))->assertNotFound();
});

it('requires authentication and an existing patient', function () {
    $this->getJson(odontogramUrl($this->patient, $this->doctorA))->assertUnauthorized();
    asUser($this->tokenA)->getJson("/api/v1/patients/999999/odontograms/{$this->doctorA->id}")->assertNotFound();
});
