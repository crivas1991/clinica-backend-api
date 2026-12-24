<?php

use App\Enums\DoctorType;
use App\Models\Budget;
use App\Models\ClinicalAuditLog;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;

/*
 * Presupuesto – tratamiento largo: per patient and doctor, with history and abonos.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->patient = Patient::factory()->create();
    [$this->doctorA, $this->tokenA] = budgetDoctor();
    [$this->doctorB, $this->tokenB] = budgetDoctor();
    $this->extraction = Service::factory()->create(['name' => 'Extracción simple', 'price' => 99]);
    $this->resin = Service::factory()->create(['name' => 'Obturación de resina']);
});

function budgetDoctor(): array
{
    $user = User::factory()->create(['must_change_password' => false]);
    $user->assignRole('medico');
    $doctor = Doctor::factory()->create(['type' => DoctorType::Internal, 'user_id' => $user->id]);

    return [$doctor, loginAs($user->email, UserFactory::PASSWORD)];
}

function as_(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function openBudget(Patient $patient, Doctor $doctor, string $token): int
{
    return as_($token)->postJson("/api/v1/patients/{$patient->id}/budgets/{$doctor->id}")->assertCreated()->json('data.id');
}

it('opens a budget, adds lines with the typed price and computes the totals', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);

    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->extraction->id, 'quantity' => 2, 'unit_price' => '30', 'description' => '  piezas 1-8 y 4-8 '])
        ->assertCreated()
        ->assertJsonPath('data.items.0.service.name', 'Extracción simple')
        ->assertJsonPath('data.items.0.unit_price', '30.00')
        ->assertJsonPath('data.items.0.subtotal', '60.00')
        ->assertJsonPath('data.items.0.description', 'piezas 1-8 y 4-8');

    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '25.50'])
        ->assertCreated()
        ->assertJsonPath('data.subtotal', '85.50')
        ->assertJsonPath('data.paid', '0.00')
        ->assertJsonPath('data.balance', '85.50')
        ->assertJsonPath('data.can_edit', true)
        ->assertJsonPath('data.can_add_payment', true);
});

it('registers abonos up to the balance and voids them with a reason', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);
    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '40'])->assertCreated();

    $paymentId = as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '25'])
        ->assertCreated()
        ->assertJsonPath('data.paid', '25.00')
        ->assertJsonPath('data.balance', '15.00')
        ->json('data.payments.0.id');

    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '15.01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['amount']);

    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/payments/{$paymentId}/void", ['reason' => 'Monto equivocado'])
        ->assertOk()
        ->assertJsonPath('data.paid', '0.00')
        ->assertJsonPath('data.payments.0.void_reason', 'Monto equivocado');
    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/payments/{$paymentId}/void", ['reason' => 'Otra vez'])
        ->assertUnprocessable();

    expect(ClinicalAuditLog::query()->where('action', 'budget.payment_voided')->count())->toBe(1);
});

it('only lets the owner doctor register abonos; the admin may void them', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);
    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '40'])->assertCreated();
    $admin = tokenForRole('admin');

    as_($admin)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '10'])->assertForbidden();
    as_($this->tokenB)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '10'])->assertForbidden();
    $paymentId = as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '10'])->assertCreated()->json('data.payments.0.id');

    as_($this->tokenB)->postJson("/api/v1/budgets/{$id}/payments/{$paymentId}/void", ['reason' => 'No es mío'])->assertForbidden();
    as_($admin)->postJson("/api/v1/budgets/{$id}/payments/{$paymentId}/void", ['reason' => 'Corrección de caja'])->assertOk();
});

it('lets the owner and the admin edit lines, not another doctor', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);
    $itemId = as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '40'])->json('data.items.0.id');

    as_($this->tokenB)->putJson("/api/v1/budgets/{$id}/items/{$itemId}", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '1'])->assertForbidden();
    as_($this->tokenB)->deleteJson("/api/v1/budgets/{$id}/items/{$itemId}")->assertForbidden();

    as_(tokenForRole('admin'))->putJson("/api/v1/budgets/{$id}/items/{$itemId}", ['service_id' => $this->resin->id, 'quantity' => 2, 'unit_price' => '35', 'performed' => true])
        ->assertOk()
        ->assertJsonPath('data.items.0.performed', true)
        ->assertJsonPath('data.subtotal', '70.00');

    $log = ClinicalAuditLog::query()->where('action', 'budget.item_updated')->sole();
    expect($log->changes['budget']['old']['unit_price'])->toBe('40.00')
        ->and($log->changes['budget']['new']['performed'])->toBeTrue();

    as_($this->tokenA)->deleteJson("/api/v1/budgets/{$id}/items/{$itemId}")->assertOk()->assertJsonPath('data.subtotal', '0.00');
});

it('keeps one open budget per doctor and a history of closed ones', function () {
    $first = openBudget($this->patient, $this->doctorA, $this->tokenA);
    as_($this->tokenA)->postJson("/api/v1/patients/{$this->patient->id}/budgets/{$this->doctorA->id}")->assertStatus(409);
    // Another doctor has their own.
    openBudget($this->patient, $this->doctorB, $this->tokenB);

    as_($this->tokenA)->postJson("/api/v1/budgets/{$first}/close")->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.can_edit', false);
    as_($this->tokenA)->postJson("/api/v1/budgets/{$first}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '1'])->assertUnprocessable();

    $second = openBudget($this->patient, $this->doctorA, $this->tokenA);

    as_($this->tokenA)->getJson("/api/v1/patients/{$this->patient->id}/budgets")
        ->assertOk()
        ->assertJsonCount(3, 'data.budgets')
        ->assertJsonPath('data.own_doctor.id', $this->doctorA->id)
        ->assertJsonPath('data.budgets.0.status', 'open')
        ->assertJsonPath('data.budgets.2.id', $first);
    expect($second)->not->toBe($first);
});

it('lets reception see budgets but not change them', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);
    $token = tokenForRole('recepcion');

    as_($token)->getJson("/api/v1/patients/{$this->patient->id}/budgets")->assertOk()->assertJsonPath('data.budgets.0.can_edit', false);
    as_($token)->getJson("/api/v1/budgets/{$id}")->assertOk()->assertJsonPath('data.can_add_payment', false);
    as_($token)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '1'])->assertForbidden();
    as_($token)->postJson("/api/v1/budgets/{$id}/payments", ['amount' => '1'])->assertForbidden();
    as_($token)->postJson("/api/v1/budgets/{$id}/close")->assertForbidden();
    as_($token)->postJson("/api/v1/patients/{$this->patient->id}/budgets/{$this->doctorA->id}")->assertForbidden();
});

it('validates the lines', function () {
    $id = openBudget($this->patient, $this->doctorA, $this->tokenA);
    $inactive = Service::factory()->create(['is_active' => false]);

    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $inactive->id, 'quantity' => 0, 'unit_price' => '-1', 'description' => str_repeat('a', 501)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['service_id', 'quantity', 'unit_price', 'description']);
    as_($this->tokenA)->postJson("/api/v1/budgets/{$id}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '10.555'])
        ->assertUnprocessable()->assertJsonValidationErrors(['unit_price']);
});

it('does not reach a line or abono of another budget', function () {
    $a = openBudget($this->patient, $this->doctorA, $this->tokenA);
    $b = openBudget($this->patient, $this->doctorB, $this->tokenB);
    $itemB = as_($this->tokenB)->postJson("/api/v1/budgets/{$b}/items", ['service_id' => $this->resin->id, 'quantity' => 1, 'unit_price' => '10'])->json('data.items.0.id');

    as_($this->tokenA)->deleteJson("/api/v1/budgets/{$a}/items/{$itemB}")->assertNotFound();
    expect(Budget::query()->find($b)->items()->count())->toBe(1);
});
