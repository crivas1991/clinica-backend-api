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

beforeEach(function () {
    $this->seed([RoleSeeder::class, DocumentTypeSeeder::class, ReferralSourceSeeder::class]);
    $this->branch = Branch::factory()->create();
    $this->dui = DocumentType::query()->where('code', 'DUI')->sole();
    // Every optional section on: these tests cover the full record (see PatientSettingsTest).
    PatientFormSettings::save(array_map(fn () => true, PatientFormSettings::DEFAULTS), User::factory()->create()->id);
});

/** Receptionist assigned to the test branch. */
function patientDeskToken(?Branch $branch = null): string
{
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('recepcion');
    $user->branches()->sync([($branch ?? test()->branch)->id]);

    return loginAs($user->email, UserFactory::PASSWORD);
}

/** Minimum valid body for an adult. */
function adultPayload(array $overrides = []): array
{
    return [
        'first_name' => 'Carmen Elena',
        'last_name' => 'López Acosta',
        'birth_date' => '1990-05-14',
        'sex' => 'F',
        'document_type_id' => test()->dui->id,
        'document_number' => '01234567-8',
        'mobile_phone' => '7000-0000',
        'registered_branch_id' => test()->branch->id,
        'primary_doctors' => [],
        'referral_source_ids' => [],
        ...$overrides,
    ];
}

function minorPayload(array $overrides = []): array
{
    return adultPayload([
        'first_name' => 'Sofía',
        'birth_date' => now()->subYears(6)->format('Y-m-d'),
        'document_type_id' => null,
        'document_number' => null,
        'guardians' => [[
            'relationship' => 'mother', 'full_name' => 'Carmen López', 'document_number' => '01234567-8', 'mobile_phone' => '7000-1111',
        ]],
        ...$overrides,
    ]);
}

// ---- Register ------------------------------------------------------------------------------

it('registers an adult with every section and correlative record numbers', function () {
    $specialty = Specialty::factory()->primaryCare()->create();
    $doctor = Doctor::factory()->create(['type' => DoctorType::Internal, 'specialty_id' => $specialty->id]);
    $referrer = Doctor::factory()->create(['type' => DoctorType::External, 'specialty_id' => null]);
    $insurer = Insurer::factory()->create();
    $others = ReferralSource::query()->where('name', 'Otros')->sole();
    $family = ReferralSource::query()->where('name', 'Referencia Familiar')->sole();
    $token = patientDeskToken();

    $response = $this->withToken($token)->postJson('/api/v1/patients', adultPayload([
        'first_name' => '  Carmen   Elena ',
        'document_number' => '01234567-8 ',
        'email' => 'Carmen@Example.COM',
        'referred_by_doctor_id' => $referrer->id,
        'primary_doctors' => [['specialty_id' => $specialty->id, 'doctor_id' => $doctor->id]],
        'billing' => ['nit' => '0614-010190-101-1', 'nrc' => '123456-7', 'business_name' => 'Carmen SA de CV', 'economic_activity' => null, 'address' => null],
        'insurance' => ['insurer_id' => $insurer->id, 'policy_number' => 'P-1', 'card_number' => null, 'policyholder' => null],
        'referral_source_ids' => [$family->id, $others->id],
        'referral_source_detail' => 'Feria de salud',
    ]))->assertCreated();

    // The sequence is not rolled back between tests: compare relative numbers.
    $first = $response->json('data.record_number');
    expect($first)->toBeInt()->toBeGreaterThan(0);

    $response->assertJsonPath('data.first_name', 'CARMEN ELENA')
        ->assertJsonPath('data.email', 'carmen@example.com')
        ->assertJsonPath('data.is_minor', false)
        ->assertJsonPath('data.document_type.code', 'DUI')
        ->assertJsonPath('data.referred_by.id', $referrer->id)
        ->assertJsonPath('data.primary_doctors.0.doctor.id', $doctor->id)
        ->assertJsonPath('data.billing.nrc', '123456-7')
        ->assertJsonPath('data.insurance.insurer.id', $insurer->id)
        ->assertJsonCount(2, 'data.referral_sources')
        ->assertJsonPath('data.referral_source_detail', 'Feria de salud')
        ->assertJsonPath('data.registered_branch.id', $this->branch->id)
        ->assertJsonCount(0, 'data.guardians');

    $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['document_number' => '76543210-1']))
        ->assertCreated()
        ->assertJsonPath('data.record_number', $first + 1);
});

it('adds the hyphens when only the digits are typed', function () {
    $token = patientDeskToken();

    $this->withToken($token)->postJson('/api/v1/patients', adultPayload([
        'document_number' => '01234567 8', 'billing' => ['nit' => '06140101901011'],
    ]))->assertCreated()
        ->assertJsonPath('data.document_number', '01234567-8')
        ->assertJsonPath('data.billing.nit', '0614-010190-101-1');

    // Same DUI typed without hyphen: still detected as a duplicate.
    $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['document_number' => '012345678']))->assertConflict();

    $this->withToken($token)->postJson('/api/v1/patients', minorPayload([
        'guardians' => [['relationship' => 'mother', 'full_name' => 'Ana Pérez', 'document_number' => '765432109', 'mobile_phone' => '7000-1111']],
    ]))->assertCreated()->assertJsonPath('data.guardians.0.document_number', '76543210-9');

    // Wrong number of digits: not masked, so the format error explains it.
    $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['document_number' => '12345']))->assertJsonValidationErrors('document_number');
});

it('masks numbers with the example of the document type', function () {
    $type = DocumentType::factory()->create(['format' => '^\\d{4}-\\d{6}-\\d{3}-\\d$', 'format_example' => '0614-010190-101-1']);

    expect($type->normalize('06140101901011'))->toBe('0614-010190-101-1')
        ->and($type->normalize('0614-010190-101-1'))->toBe('0614-010190-101-1')
        ->and($type->normalize('123'))->toBe('123')
        ->and($this->dui->normalize(' 012345678 '))->toBe('01234567-8');
});

it('drops the referral detail when no chosen source requires it', function () {
    $family = ReferralSource::query()->where('name', 'Referencia Familiar')->sole();

    $this->withToken(patientDeskToken())->postJson('/api/v1/patients', adultPayload([
        'referral_source_ids' => [$family->id], 'referral_source_detail' => 'texto suelto',
    ]))->assertCreated()->assertJsonPath('data.referral_source_detail', null);
});

it('registers a minor without document but with a guardian', function () {
    $this->withToken(patientDeskToken())->postJson('/api/v1/patients', minorPayload())
        ->assertCreated()
        ->assertJsonPath('data.is_minor', true)
        ->assertJsonPath('data.document_number', null)
        ->assertJsonPath('data.guardians.0.relationship_label', 'Madre');
});

it('validates the patient record', function (Closure $payload, string|array $fields) {
    $this->withToken(patientDeskToken())->postJson('/api/v1/patients', $payload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors($fields);
})->with([
    'missing required data' => [fn () => adultPayload(['first_name' => '', 'birth_date' => null, 'sex' => 'X']), ['first_name', 'birth_date', 'sex']],
    'future birth date' => [fn () => adultPayload(['birth_date' => now()->addDay()->format('Y-m-d')]), 'birth_date'],
    'adult without document' => [fn () => adultPayload(['document_type_id' => null, 'document_number' => null]), ['document_type_id', 'document_number']],
    'wrong DUI format' => [fn () => adultPayload(['document_number' => '01234567']), 'document_number'],
    'adult with guardians' => [fn () => adultPayload(['guardians' => minorPayload()['guardians']]), 'guardians'],
    'minor without guardian' => [fn () => minorPayload(['guardians' => []]), 'guardians'],
    'guardian without phone' => [fn () => minorPayload(['guardians' => [['relationship' => 'father', 'full_name' => 'Juan Pérez', 'document_number' => '01234567-8']]]), 'guardians.0.mobile_phone'],
    'repeated relationship' => [fn () => minorPayload(['guardians' => [
        ['relationship' => 'mother', 'full_name' => 'Ana Uno', 'document_number' => '1', 'mobile_phone' => '7000'],
        ['relationship' => 'mother', 'full_name' => 'Ana Dos', 'document_number' => '2', 'mobile_phone' => '7000'],
    ]]), 'guardians.1.relationship'],
    'Otros without detail' => [fn () => adultPayload(['referral_source_ids' => [ReferralSource::query()->where('name', 'Otros')->value('id')]]), 'referral_source_detail'],
    'insurance without insurer' => [fn () => adultPayload(['insurance' => ['policy_number' => 'X']]), 'insurance.insurer_id'],
    'bad NIT' => [fn () => adultPayload(['billing' => ['nit' => '123']]), 'billing.nit'],
    'bad phone' => [fn () => adultPayload(['mobile_phone' => '<script>']), 'mobile_phone'],
    'branch not assigned to the user' => [fn () => adultPayload(['registered_branch_id' => Branch::factory()->create()->id]), 'registered_branch_id'],
]);

it('rejects a primary care doctor of another specialty or an external one', function () {
    $general = Specialty::factory()->primaryCare()->create();
    $pediatrics = Specialty::factory()->primaryCare()->create();
    $pediatrician = Doctor::factory()->create(['type' => DoctorType::Internal, 'specialty_id' => $pediatrics->id]);
    $token = patientDeskToken();

    $this->withToken($token)->postJson('/api/v1/patients', adultPayload([
        'primary_doctors' => [['specialty_id' => $general->id, 'doctor_id' => $pediatrician->id]],
    ]))->assertJsonValidationErrors('primary_doctors.0.doctor_id');

    $this->withToken($token)->postJson('/api/v1/patients', adultPayload([
        'primary_doctors' => [
            ['specialty_id' => $pediatrics->id, 'doctor_id' => $pediatrician->id],
            ['specialty_id' => $pediatrics->id, 'doctor_id' => $pediatrician->id],
        ],
    ]))->assertJsonValidationErrors('primary_doctors.1.specialty_id');
});

it('answers 409 with the existing record when the document is already registered', function () {
    $token = patientDeskToken();
    $first = $this->withToken($token)->postJson('/api/v1/patients', adultPayload())->assertCreated()->json('data');

    $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['first_name' => 'Otra']))
        ->assertConflict()
        ->assertJsonPath('code', 'duplicate_document')
        ->assertJsonPath('existing_patient.id', $first['id'])
        ->assertJsonPath('existing_patient.record_number', $first['record_number']);

    expect(Patient::query()->count())->toBe(1);
});

// ---- Edit ----------------------------------------------------------------------------------

it('edits a patient replacing its sections', function () {
    $insurer = Insurer::factory()->create();
    $token = patientDeskToken();
    ['id' => $id, 'record_number' => $number] = $this->withToken($token)->postJson('/api/v1/patients', adultPayload([
        'insurance' => ['insurer_id' => $insurer->id], 'billing' => ['nrc' => '123456-7'],
    ]))->json('data');

    $this->withToken($token)->putJson("/api/v1/patients/{$id}", collect(adultPayload([
        'last_name' => 'López de Pérez', 'insurance' => null, 'billing' => ['nrc' => null],
    ]))->except('registered_branch_id')->all())
        ->assertOk()
        ->assertJsonPath('data.last_name', 'LÓPEZ DE PÉREZ')
        ->assertJsonPath('data.insurance', null)
        ->assertJsonPath('data.billing', null)
        ->assertJsonPath('data.record_number', $number);

    $this->withToken($token)->putJson("/api/v1/patients/{$id}", adultPayload())
        ->assertJsonValidationErrors('registered_branch_id');
});

it('keeps the guardians of a patient who is now an adult', function () {
    $patient = Patient::factory()->create(['birth_date' => now()->subYears(20)->format('Y-m-d'), 'registered_branch_id' => $this->branch->id]);
    $patient->guardians()->create(['relationship' => 'mother', 'full_name' => 'Madre Histórica', 'document_number' => '1']);

    $this->withToken(patientDeskToken())->putJson("/api/v1/patients/{$patient->id}", collect(adultPayload(['birth_date' => $patient->birth_date->format('Y-m-d')]))->except('registered_branch_id')->all())
        ->assertOk()
        ->assertJsonPath('data.guardians.0.full_name', 'Madre Histórica');
});

// ---- Search and access ---------------------------------------------------------------------

it('searches by name without accents, record number, document, phone and guardian document or phone', function () {
    $token = patientDeskToken();
    $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['first_name' => 'María José', 'last_name' => 'Núñez']))->assertCreated();
    $sofia = $this->withToken($token)->postJson('/api/v1/patients', minorPayload(['last_name' => 'Ramos', 'mobile_phone' => '7555-1234',
        'guardians' => [['relationship' => 'father', 'full_name' => 'Pedro Ramos', 'document_number' => '99999999-9', 'mobile_phone' => '7333-4444']]]))->assertCreated()->json('data.record_number');
    $luis = $this->withToken($token)->postJson('/api/v1/patients', adultPayload(['first_name' => 'Luis', 'last_name' => 'Gómez', 'document_number' => '11111111-1']))->assertCreated()->json('data.record_number');
    $doctor = tokenForRole('medico');

    $search = fn (string $q) => $this->withToken($doctor)->getJson('/api/v1/patients?q='.urlencode($q))->assertOk()->json('data.*.full_name');

    expect($this->withToken($doctor)->getJson('/api/v1/patients')->json('data.0.record_number'))->toBe($luis)
        ->and($search('maria nunez'))->toBe(['MARÍA JOSÉ NÚÑEZ'])
        ->and($search('NUNEZ MARIA'))->toBe(['MARÍA JOSÉ NÚÑEZ'])
        // An exact record number comes first (other rows may contain those digits in a document).
        ->and($search((string) $sofia)[0])->toBe('SOFÍA RAMOS')
        ->and($search('11111111-1'))->toBe(['LUIS GÓMEZ'])
        ->and($search('7555'))->toBe(['SOFÍA RAMOS'])
        ->and($search('99999999'))->toBe(['SOFÍA RAMOS'])
        ->and($search('7333-4444'))->toBe(['SOFÍA RAMOS'])
        ->and($search('100%'))->toBe([]);
});

it('lets every role read but only admin and recepcion write', function () {
    $patient = Patient::factory()->create();
    $doctor = tokenForRole('medico');

    $this->withToken($doctor)->getJson("/api/v1/patients/{$patient->id}")->assertOk()->assertJsonPath('data.id', $patient->id);
    $this->withToken($doctor)->postJson('/api/v1/patients', adultPayload())->assertForbidden();
    $this->withToken($doctor)->putJson("/api/v1/patients/{$patient->id}", adultPayload())->assertForbidden();
});

it('requires authentication', function () {
    $this->getJson('/api/v1/patients')->assertUnauthorized();
    $this->postJson('/api/v1/patients', [])->assertUnauthorized();
});

it('stores the patient names in capitals', function () {
    $this->withToken(patientDeskToken())->postJson('/api/v1/patients', adultPayload(['first_name' => '  maría josé ', 'last_name' => 'Núñez peña']))
        ->assertCreated()
        ->assertJsonPath('data.first_name', 'MARÍA JOSÉ')
        ->assertJsonPath('data.last_name', 'NÚÑEZ PEÑA')
        ->assertJsonPath('data.full_name', 'MARÍA JOSÉ NÚÑEZ PEÑA');
});
