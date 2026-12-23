<?php

use App\Models\ClinicalAuditLog;
use App\Models\Patient;
use Database\Seeders\RoleSeeder;

/*
 * Antecedentes: one per patient, shared by every doctor.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->patient = Patient::factory()->create();
    $this->url = "/api/v1/patients/{$this->patient->id}/medical-background";
});

it('starts empty and lists the conditions', function () {
    $this->withToken(tokenForRole('medico'))->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.conditions', [])
        ->assertJsonPath('data.notes', null)
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonCount(12, 'data.options')
        ->assertJsonPath('data.options.0', ['value' => 'hypertension', 'label' => 'HTA']);
});

it('is shared: a doctor saves it and another doctor sees it', function () {
    $this->withToken(tokenForRole('medico'))->putJson($this->url, ['conditions' => ['drug_allergy', 'diabetes'], 'notes' => "  Alérgica a penicilina\r\nControlada  "])
        ->assertOk()
        ->assertJsonPath('data.conditions', ['diabetes', 'drug_allergy'])
        ->assertJsonPath('data.notes', "Alérgica a penicilina\nControlada");

    app('auth')->forgetGuards();
    $this->withToken(tokenForRole('medico'))->getJson($this->url)
        ->assertJsonPath('data.conditions', ['diabetes', 'drug_allergy']);
});

it('records the changes in the bitácora, and nothing when unchanged', function () {
    $token = tokenForRole('admin');
    $this->withToken($token)->putJson($this->url, ['conditions' => ['smoker'], 'notes' => null])->assertOk();
    $this->withToken($token)->putJson($this->url, ['conditions' => ['smoker', 'cancer'], 'notes' => 'Nota'])->assertOk();
    $this->withToken($token)->putJson($this->url, ['conditions' => ['cancer', 'smoker'], 'notes' => 'Nota'])->assertOk();

    expect(ClinicalAuditLog::query()->count())->toBe(2)
        ->and(ClinicalAuditLog::query()->latest('id')->first()->changes)->toEqual([
            'conditions' => ['added' => ['cancer'], 'removed' => []],
            'notes' => ['old' => null, 'new' => 'Nota'],
        ])
        ->and(ClinicalAuditLog::query()->latest('id')->value('doctor_id'))->toBeNull();
});

it('validates the antecedentes', function () {
    $this->withToken(tokenForRole('medico'))->putJson($this->url, ['conditions' => ['covid', 'smoker', 'smoker'], 'notes' => str_repeat('a', 2001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['conditions.0', 'conditions.1', 'notes']);
});

it('hides the antecedentes from reception', function () {
    $token = tokenForRole('recepcion');
    $this->withToken($token)->getJson($this->url)->assertForbidden();
    $this->withToken($token)->putJson($this->url, ['conditions' => [], 'notes' => null])->assertForbidden();
});
