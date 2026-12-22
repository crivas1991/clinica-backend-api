<?php

use App\Enums\DoctorType;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DocumentType;
use App\Models\Insurer;
use App\Models\Patient;
use App\Models\ReferralSource;
use App\Models\Specialty;
use App\Models\User;
use App\Support\PatientFormSettings;
use Database\Factories\UserFactory;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\ReferralSourceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SpecialtySeeder;

/*
 * Configuración → Pacientes: optional sections of the patient record.
 */

beforeEach(function () {
    $this->seed([RoleSeeder::class, SpecialtySeeder::class, DocumentTypeSeeder::class, ReferralSourceSeeder::class]);
});

function allOptions(bool $value): array
{
    return array_map(fn () => $value, PatientFormSettings::DEFAULTS);
}

it('starts as a dental clinic', function () {
    $this->withToken(tokenForRole('recepcion'))->getJson('/api/v1/settings/patients')
        ->assertOk()
        ->assertJsonPath('data.referred_by', true)
        ->assertJsonPath('data.primary_doctors', true)
        ->assertJsonPath('data.work_phone', false)
        ->assertJsonPath('data.insurance', false)
        ->assertJsonPath('data.billing', true)
        ->assertJsonPath('data.referral_sources', false)
        ->assertJsonPath('data.primary_care_specialty_ids', [Specialty::query()->where('name', 'Odontología')->value('id')]);
});

it('lets the admin change the options and the primary care specialties', function () {
    $pediatrics = Specialty::query()->where('name', 'Pediatría')->value('id');
    $token = tokenForRole('admin');

    $this->withToken($token)->putJson('/api/v1/settings/patients', [...allOptions(true), 'billing' => false, 'primary_care_specialty_ids' => [$pediatrics]])
        ->assertOk()
        ->assertJsonPath('data.insurance', true)
        ->assertJsonPath('data.billing', false)
        ->assertJsonPath('data.primary_care_specialty_ids', [$pediatrics]);

    $this->withToken($token)->getJson('/api/v1/catalog-options')
        ->assertJsonPath('data.patient_form.billing', false)
        ->assertJsonPath('data.primary_care_specialties.0.id', $pediatrics)
        ->assertJsonCount(1, 'data.primary_care_specialties');
});

it('validates the settings', function () {
    $this->withToken(tokenForRole('admin'))->putJson('/api/v1/settings/patients', ['insurance' => 'quizás', 'primary_care_specialty_ids' => [999999]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['insurance', 'billing', 'primary_care_specialty_ids.0']);
});

it('only lets the admin change the settings', function (string $role) {
    $this->withToken(tokenForRole($role))->putJson('/api/v1/settings/patients', [...allOptions(true), 'primary_care_specialty_ids' => []])
        ->assertForbidden();
})->with(['recepcion', 'medico']);

it('requires authentication', function () {
    $this->getJson('/api/v1/settings/patients')->assertUnauthorized();
});

it('ignores disabled sections and keeps their stored data', function () {
    $branch = Branch::factory()->create();
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('recepcion');
    $user->branches()->sync([$branch->id]);
    $token = loginAs($user->email, UserFactory::PASSWORD);

    $dentistry = Specialty::query()->where('name', 'Odontología')->sole();
    $dentist = Doctor::factory()->create(['type' => DoctorType::Internal, 'specialty_id' => $dentistry->id]);
    $insurer = Insurer::factory()->create();
    $family = ReferralSource::query()->where('name', 'Referencia Familiar')->value('id');

    // Registered while every section was on.
    PatientFormSettings::save(allOptions(true), $user->id);
    $body = [
        'first_name' => 'Ana', 'last_name' => 'Ruiz', 'birth_date' => '1985-01-01', 'sex' => 'F',
        'document_type_id' => DocumentType::query()->where('code', 'DUI')->value('id'), 'document_number' => '01234567-8',
        'mobile_phone' => '7000-0000', 'work_phone' => '2222-0000',
        'primary_doctors' => [['specialty_id' => $dentistry->id, 'doctor_id' => $dentist->id]],
        'insurance' => ['insurer_id' => $insurer->id, 'policy_number' => 'P-1'],
        'billing' => ['nrc' => '123456-7'],
        'referral_source_ids' => [$family],
    ];
    $id = $this->withToken($token)->postJson('/api/v1/patients', [...$body, 'registered_branch_id' => $branch->id])->assertCreated()->json('data.id');

    // Everything off: the form no longer sends those sections, and nothing is lost.
    PatientFormSettings::save(allOptions(false), $user->id);
    $this->withToken($token)->putJson("/api/v1/patients/{$id}", [
        ...collect($body)->except(['work_phone', 'primary_doctors', 'insurance', 'billing', 'referral_source_ids'])->all(),
        'last_name' => 'Ruiz Paz',
        // Even if sent, disabled sections are ignored (not validated, not stored).
        'insurance' => ['insurer_id' => 'no-válido'],
        'work_phone' => '<b>',
    ])->assertOk()
        ->assertJsonPath('data.last_name', 'Ruiz Paz')
        ->assertJsonPath('data.work_phone', '2222-0000')
        ->assertJsonPath('data.insurance.insurer.id', $insurer->id)
        ->assertJsonPath('data.billing.nrc', '123456-7')
        ->assertJsonPath('data.primary_doctors.0.doctor.id', $dentist->id)
        ->assertJsonCount(1, 'data.referral_sources');

    expect(Patient::query()->count())->toBe(1);
});
