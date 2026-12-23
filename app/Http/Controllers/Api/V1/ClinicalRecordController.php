<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DoctorType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\UpdateClinicalRecordRequest;
use App\Models\ClinicalAuditLog;
use App\Models\ClinicalRecord;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Cuadro clínico" (decision 22-12-2026): one per patient and doctor, updated over time, with the
 * same rules as the odontogram. index() is the "Historial clínico": every doctor that has a cuadro
 * clínico or an odontogram of the patient, plus the current doctor's own.
 */
class ClinicalRecordController extends Controller
{
    public function index(Request $request, Patient $patient): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $own = ClinicalAccess::ownDoctor($user);

        $records = ClinicalRecord::query()->with(['branch:id,name', 'updater:id,name'])
            ->where('patient_id', $patient->id)->get()->keyBy('doctor_id');
        $firstMarks = $patient->odontogramMarks()->groupBy('doctor_id')->selectRaw('doctor_id, MIN(created_at) AS first_at')->pluck('first_at', 'doctor_id');
        $lastChanges = ClinicalAuditLog::query()->with('user:id,name')
            ->where('patient_id', $patient->id)->whereNotNull('doctor_id')
            ->orderByDesc('created_at')->orderByDesc('id')->get()->unique('doctor_id')->keyBy('doctor_id');

        $ids = $records->keys()->merge($firstMarks->keys())->merge($lastChanges->keys())
            ->when($own, fn ($ids) => $ids->push($own->id))->unique();

        $rows = Doctor::query()->with('specialty:id,name')->whereIn('id', $ids)->get()->map(function (Doctor $doctor) use ($records, $firstMarks, $lastChanges, $own, $user) {
            $record = $records->get($doctor->id);
            $last = $lastChanges->get($doctor->id);
            $openedAt = collect([$record?->created_at, $firstMarks->get($doctor->id) ? Carbon::parse($firstMarks->get($doctor->id)) : null])->filter()->min();

            return [
                'doctor' => ['id' => $doctor->id, 'full_name' => $doctor->full_name, 'is_active' => $doctor->is_active],
                'specialty' => $doctor->specialty?->name,
                'branch' => $record?->branch?->name,
                'opened_at' => $openedAt?->toIso8601String(),
                'updated_at' => $last?->created_at->toIso8601String(),
                'updated_by' => $last?->user?->name,
                'has_data' => $openedAt !== null,
                'is_mine' => $doctor->id === $own?->id,
                'can_edit' => ClinicalAccess::canEdit($user, $doctor),
            ];
        })
            // Own first, then the most recently opened.
            ->sortBy(fn (array $row) => [$row['is_mine'] ? 0 : 1, -strtotime($row['opened_at'] ?? '1970-01-01')])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function show(Request $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);

        return response()->json(['data' => $this->payload($request->user(), $patient, $doctor)]);
    }

    public function update(UpdateClinicalRecordRequest $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);
        $userId = $request->user()->id;
        $changes = [];

        DB::transaction(function () use ($request, $patient, $doctor, $userId, &$changes) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            $record = ClinicalRecord::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->first();
            $values = $request->recordValues();

            foreach ($values as $field => $new) {
                $old = $record?->{$field};
                $old = $old instanceof Carbon ? $old->toDateString() : $old;
                if ($old !== $new) {
                    $changes['record'][$field] = ['old' => $old, 'new' => $new];
                }
            }
            if (! $changes) {
                return;
            }

            if ($record) {
                $record->update([...$values, 'updated_by' => $userId]);
            } else {
                ClinicalRecord::query()->create([
                    ...$values,
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'branch_id' => $request->validated('branch_id'),
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            ClinicalAuditLog::query()->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'user_id' => $userId,
                'action' => 'clinical_record.updated',
                'changes' => $changes,
                'ip_address' => $request->ip(),
            ]);
        });

        // Only ids in the application log: the clinical detail stays in the bitácora.
        Log::channel('security')->info('clinical_record.updated', [
            'actor_id' => $userId, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'changed' => array_keys($changes['record'] ?? []),
        ]);

        return response()->json(['data' => $this->payload($request->user(), $patient, $doctor)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, Patient $patient, Doctor $doctor): array
    {
        $record = ClinicalRecord::query()->with(['branch:id,name', 'updater:id,name'])
            ->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->first();

        return [
            'patient_id' => $patient->id,
            'doctor' => ['id' => $doctor->id, 'full_name' => $doctor->full_name],
            'can_edit' => ClinicalAccess::canEdit($user, $doctor),
            'exists' => $record !== null,
            'branch' => $record?->branch?->name,
            'consultation_reason' => $record?->consultation_reason,
            'anamnesis' => $record?->anamnesis,
            'next_visit_date' => $record?->next_visit_date?->toDateString(),
            'planned_procedures' => $record?->planned_procedures,
            'additional_service' => $record?->additional_service,
            'created_at' => $record?->created_at?->toIso8601String(),
            'updated_at' => $record?->updated_at?->toIso8601String(),
            'updated_by' => $record?->updater?->name,
            'limits' => ClinicalRecord::TEXT_LIMITS,
        ];
    }
}
