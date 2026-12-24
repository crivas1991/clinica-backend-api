<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DoctorType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budgets\BudgetItemRequest;
use App\Models\Budget;
use App\Models\BudgetItem;
use App\Models\BudgetPayment;
use App\Models\ClinicalAuditLog;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * "Presupuesto – tratamiento largo" (decisions 22/23-12-2026): per patient and doctor, with
 * history (closed budgets are read-only). Everyone with budgets.view reads them (reception too);
 * the doctor who owns it and the admin edit the lines and close it; only the owner doctor
 * registers abonos; the owner doctor and the admin void them (with a reason). Every change goes
 * to the bitácora.
 */
class BudgetController extends Controller
{
    /** Budgets of the patient (all doctors), open first, then newest. */
    public function index(Request $request, Patient $patient): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $own = ClinicalAccess::ownDoctor($user);

        $budgets = Budget::query()->with(['doctor:id,first_name,last_name', 'items', 'payments'])
            ->where('patient_id', $patient->id)
            ->orderByRaw("status = 'open' DESC")->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        return response()->json(['data' => [
            'own_doctor' => $own ? ['id' => $own->id, 'full_name' => $own->full_name] : null,
            'budgets' => $budgets->map(fn (Budget $budget) => [
                'id' => $budget->id,
                'doctor' => ['id' => $budget->doctor->id, 'full_name' => $budget->doctor->full_name],
                'status' => $budget->status,
                'created_at' => $budget->created_at->toIso8601String(),
                'closed_at' => $budget->closed_at?->toIso8601String(),
                ...$this->totals($budget),
                'is_mine' => $budget->doctor_id === $own?->id,
                'can_edit' => $budget->isOpen() && ClinicalAccess::canEdit($user, $budget->doctor),
            ]),
        ]]);
    }

    /** Opens a new budget (only if that doctor has none open for the patient). */
    public function store(Request $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);
        abort_unless(ClinicalAccess::canEdit($request->user(), $doctor), 403);

        $budget = DB::transaction(function () use ($request, $patient, $doctor) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();
            $open = Budget::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->where('status', Budget::OPEN)->first();
            if ($open) {
                return null;
            }

            $budget = Budget::query()->create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'created_by' => $request->user()->id]);
            $this->audit($request, $budget, 'created');

            return $budget;
        });

        if (! $budget) {
            return response()->json(['message' => 'Ya hay un presupuesto abierto de este médico para el paciente. Ciérrelo antes de abrir otro.'], 409);
        }

        return response()->json(['data' => $this->payload($request->user(), $budget)], 201);
    }

    public function show(Request $request, Budget $budget): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user(), $budget)]);
    }

    public function addItem(BudgetItemRequest $request, Budget $budget): JsonResponse
    {
        $this->ensureOpen($budget);
        $item = DB::transaction(function () use ($request, $budget) {
            $item = $budget->items()->create([...$request->validated(), 'performed' => (bool) $request->validated('performed', false), 'created_by' => $request->user()->id]);
            $this->audit($request, $budget, 'item_added', ['item' => $this->describeItem($item)]);

            return $item;
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())], 201);
    }

    public function updateItem(BudgetItemRequest $request, Budget $budget, BudgetItem $item): JsonResponse
    {
        $this->ensureOpen($budget);
        DB::transaction(function () use ($request, $budget, $item) {
            $before = $this->describeItem($item);
            $item->update([...$request->validated(), 'performed' => (bool) $request->validated('performed', $item->performed)]);
            $after = $this->describeItem($item->refresh());
            if ($before != $after) {
                $this->audit($request, $budget, 'item_updated', ['old' => $before, 'new' => $after]);
            }
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())]);
    }

    public function removeItem(Request $request, Budget $budget, BudgetItem $item): JsonResponse
    {
        abort_unless(ClinicalAccess::canEdit($request->user(), $budget->doctor), 403);
        $this->ensureOpen($budget);
        DB::transaction(function () use ($request, $budget, $item) {
            $this->audit($request, $budget, 'item_removed', ['item' => $this->describeItem($item)]);
            $item->delete();
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())]);
    }

    /** Abono: only the doctor who owns the budget (decision 22-12-2026), up to the balance. */
    public function addPayment(Request $request, Budget $budget): JsonResponse
    {
        abort_unless(ClinicalAccess::isOwner($request->user(), $budget->doctor), 403);
        $this->ensureOpen($budget);
        $amount = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
        ])['amount'];

        DB::transaction(function () use ($request, $budget, $amount) {
            Budget::query()->whereKey($budget->id)->lockForUpdate()->first();
            $budget->load(['items', 'payments']);
            $balance = $budget->totalsInCents()['balance'];
            if (Budget::cents($amount) > $balance) {
                throw ValidationException::withMessages(['amount' => 'El abono supera el saldo pendiente ($'.Budget::money(max($balance, 0)).').']);
            }

            $payment = $budget->payments()->create(['amount' => $amount, 'created_by' => $request->user()->id, 'created_at' => now()]);
            $this->audit($request, $budget, 'payment_added', ['payment' => ['id' => $payment->id, 'amount' => Budget::money(Budget::cents($amount))]]);
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())], 201);
    }

    /** Voids an abono (owner doctor or admin), with a reason. Never deleted. */
    public function voidPayment(Request $request, Budget $budget, BudgetPayment $payment): JsonResponse
    {
        abort_unless(ClinicalAccess::canEdit($request->user(), $budget->doctor), 403);
        $this->ensureOpen($budget);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']])['reason'];
        if ($payment->voided_at) {
            throw ValidationException::withMessages(['reason' => 'Este abono ya está anulado.']);
        }

        DB::transaction(function () use ($request, $budget, $payment, $reason) {
            $reason = preg_replace('/\s+/u', ' ', trim($reason));
            $payment->update(['voided_at' => now(), 'voided_by' => $request->user()->id, 'void_reason' => $reason]);
            $this->audit($request, $budget, 'payment_voided', ['payment' => ['id' => $payment->id, 'amount' => $payment->amount], 'reason' => $reason]);
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())]);
    }

    /** Closes the budget: it becomes read-only and a new one can be opened. */
    public function close(Request $request, Budget $budget): JsonResponse
    {
        abort_unless(ClinicalAccess::canEdit($request->user(), $budget->doctor), 403);
        $this->ensureOpen($budget);
        DB::transaction(function () use ($request, $budget) {
            $budget->update(['status' => Budget::CLOSED, 'closed_at' => now(), 'closed_by' => $request->user()->id]);
            $this->audit($request, $budget, 'closed');
        });

        return response()->json(['data' => $this->payload($request->user(), $budget->refresh())]);
    }

    private function ensureOpen(Budget $budget): void
    {
        if (! $budget->isOpen()) {
            throw ValidationException::withMessages(['budget' => 'El presupuesto está cerrado: ya no se puede modificar.']);
        }
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function audit(Request $request, Budget $budget, string $event, array $detail = []): void
    {
        ClinicalAuditLog::query()->create([
            'patient_id' => $budget->patient_id,
            'doctor_id' => $budget->doctor_id,
            'user_id' => $request->user()->id,
            'action' => 'budget.'.$event,
            'changes' => ['budget' => ['id' => $budget->id, 'event' => $event, ...$detail]],
            'ip_address' => $request->ip(),
        ]);
        // Only ids in the application log.
        Log::channel('security')->info('budget.'.$event, ['actor_id' => $request->user()->id, 'budget_id' => $budget->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describeItem(BudgetItem $item): array
    {
        $item->loadMissing('service:id,name');

        return [
            'service' => $item->service?->name,
            'quantity' => $item->quantity,
            'description' => $item->description,
            'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
            'performed' => $item->performed,
        ];
    }

    /**
     * @return array{subtotal: string, paid: string, balance: string}
     */
    private function totals(Budget $budget): array
    {
        $totals = $budget->totalsInCents();

        return ['subtotal' => Budget::money($totals['subtotal']), 'paid' => Budget::money($totals['paid']), 'balance' => Budget::money($totals['balance'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, Budget $budget): array
    {
        $budget->load(['doctor.specialty:id,name', 'items.service:id,name', 'payments.creator:id,name', 'payments.voider:id,name', 'creator:id,name', 'closer:id,name']);
        $open = $budget->isOpen();
        $canEdit = ClinicalAccess::canEdit($user, $budget->doctor);

        return [
            'id' => $budget->id,
            'patient_id' => $budget->patient_id,
            'doctor' => ['id' => $budget->doctor->id, 'full_name' => $budget->doctor->full_name, 'specialty_id' => $budget->doctor->specialty_id],
            'status' => $budget->status,
            'created_at' => $budget->created_at->toIso8601String(),
            'created_by' => $budget->creator?->name,
            'closed_at' => $budget->closed_at?->toIso8601String(),
            'closed_by' => $budget->closer?->name,
            ...$this->totals($budget),
            'items' => $budget->items->map(fn (BudgetItem $item) => [
                'id' => $item->id,
                'service' => ['id' => $item->service_id, 'name' => $item->service?->name],
                'quantity' => $item->quantity,
                'description' => $item->description,
                'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
                'subtotal' => Budget::money($item->quantity * Budget::cents($item->unit_price)),
                'performed' => $item->performed,
            ])->values(),
            'payments' => $budget->payments->map(fn (BudgetPayment $payment) => [
                'id' => $payment->id,
                'amount' => number_format((float) $payment->amount, 2, '.', ''),
                'created_at' => $payment->created_at->toIso8601String(),
                'created_by' => $payment->creator?->name,
                'voided_at' => $payment->voided_at?->toIso8601String(),
                'voided_by' => $payment->voider?->name,
                'void_reason' => $payment->void_reason,
            ])->values(),
            'can_edit' => $open && $canEdit,
            'can_add_payment' => $open && ClinicalAccess::isOwner($user, $budget->doctor),
            'can_void_payment' => $open && $canEdit,
        ];
    }
}
