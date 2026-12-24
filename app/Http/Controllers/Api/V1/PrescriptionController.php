<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AdministrationRoute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Prescriptions\StorePrescriptionRequest;
use App\Models\ClinicProfile;
use App\Models\Medication;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recetas (decision 22-12-2026): doctors and admin read them (clinical.view); only a doctor
 * issues them, in their own name. A receta is not edited once issued.
 */
class PrescriptionController extends Controller
{
    public function index(Request $request, Patient $patient): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $own = $user->doctor;
        $prescriptions = Prescription::query()->with(['doctor:id,first_name,last_name', 'branch:id,name', 'items'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(200)->get();

        return response()->json(['data' => [
            'can_create' => $user->can('prescriptions.manage') && $own !== null,
            'routes' => AdministrationRoute::options(),
            'prescriptions' => $prescriptions->map(fn (Prescription $prescription) => [
                'id' => $prescription->id,
                'created_at' => $prescription->created_at->toIso8601String(),
                'doctor' => ['id' => $prescription->doctor->id, 'full_name' => $prescription->doctor->full_name],
                'branch' => $prescription->branch?->name,
                'medications' => $prescription->items->pluck('medication_name')->values(),
                'next_visit_date' => $prescription->next_visit_date?->format('Y-m-d'),
                'is_mine' => $prescription->doctor_id === $own?->id,
            ]),
        ]]);
    }

    public function store(StorePrescriptionRequest $request, Patient $patient): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $doctor = $user->doctor;

        $prescription = DB::transaction(function () use ($request, $patient, $user, $doctor) {
            $prescription = Prescription::query()->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'branch_id' => $request->validated('branch_id'),
                'next_visit_date' => $request->validated('next_visit_date'),
                'created_by' => $user->id,
            ]);
            $medications = Medication::query()->whereIn('id', collect($request->validated('items'))->pluck('medication_id'))->get()->keyBy('id');
            foreach (array_values($request->validated('items')) as $position => $item) {
                $prescription->items()->create([
                    'medication_id' => $item['medication_id'],
                    'medication_name' => $medications[$item['medication_id']]->displayName(),
                    'route' => $item['route'],
                    'indications' => $item['indications'],
                    'position' => $position + 1,
                ]);
            }

            return $prescription;
        });

        // Only ids: no patient or medication data in the application log.
        Log::channel('security')->info('prescription.created', ['actor_id' => $user->id, 'prescription_id' => $prescription->id]);

        return response()->json(['data' => $this->payload($prescription)], 201);
    }

    /** Everything the printed receta needs. */
    public function show(Prescription $prescription): JsonResponse
    {
        return response()->json(['data' => $this->payload($prescription)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Prescription $prescription): array
    {
        $prescription->load(['patient', 'doctor.specialty:id,name', 'branch', 'items']);
        $clinic = ClinicProfile::current();

        return [
            'id' => $prescription->id,
            'created_at' => $prescription->created_at->toIso8601String(),
            'next_visit_date' => $prescription->next_visit_date?->format('Y-m-d'),
            'clinic' => ['trade_name' => $clinic->trade_name, 'phone' => $clinic->phone, 'email' => $clinic->email, 'address' => $clinic->address],
            'branch' => $prescription->branch ? ['name' => $prescription->branch->name, 'address' => $prescription->branch->address, 'phone' => $prescription->branch->phone] : null,
            'doctor' => [
                'id' => $prescription->doctor->id,
                'full_name' => $prescription->doctor->full_name,
                'license_number' => $prescription->doctor->license_number,
                'specialty' => $prescription->doctor->specialty?->name,
            ],
            'patient' => [
                'id' => $prescription->patient->id,
                'full_name' => $prescription->patient->full_name,
                'record_number' => $prescription->patient->record_number,
            ],
            'items' => $prescription->items->map(fn (PrescriptionItem $item) => [
                'medication' => $item->medication_name,
                'route' => $item->route->value,
                'route_label' => $item->route->label(),
                'indications' => $item->indications,
            ])->values(),
        ];
    }
}
