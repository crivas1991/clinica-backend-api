<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MedicalCondition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\UpdateMedicalBackgroundRequest;
use App\Models\ClinicalAuditLog;
use App\Models\MedicalBackground;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Antecedentes" of a patient, shared by every doctor (decision 22-12-2026). Doctors and admin
 * read (clinical.view) and edit them (medical_background.manage); every change goes to the bitácora.
 */
class MedicalBackgroundController extends Controller
{
    public function show(Request $request, Patient $patient): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user(), $patient)]);
    }

    public function update(UpdateMedicalBackgroundRequest $request, Patient $patient): JsonResponse
    {
        $userId = $request->user()->id;
        $changes = [];

        DB::transaction(function () use ($request, $patient, $userId, &$changes) {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            $current = MedicalBackground::query()->find($patient->id);
            $oldConditions = $current->conditions ?? [];
            $newConditions = $request->conditions();
            $notes = $request->validated('notes');

            $added = array_values(array_diff($newConditions, $oldConditions));
            $removed = array_values(array_diff($oldConditions, $newConditions));
            if ($added || $removed) {
                $changes['conditions'] = ['added' => $added, 'removed' => $removed];
            }
            if (($current->notes ?? null) !== $notes) {
                $changes['notes'] = ['old' => $current->notes ?? null, 'new' => $notes];
            }
            if (! $changes) {
                return;
            }

            MedicalBackground::query()->updateOrCreate(
                ['patient_id' => $patient->id],
                ['conditions' => $newConditions, 'notes' => $notes, 'updated_by' => $userId],
            );
            ClinicalAuditLog::query()->create([
                'patient_id' => $patient->id,
                'doctor_id' => null,
                'user_id' => $userId,
                'action' => 'medical_background.updated',
                'changes' => $changes,
                'ip_address' => $request->ip(),
            ]);
        });

        // Only ids in the application log: the clinical detail stays in the bitácora.
        Log::channel('security')->info('medical_background.updated', [
            'actor_id' => $userId, 'patient_id' => $patient->id, 'changed' => array_keys($changes),
        ]);

        return response()->json(['data' => $this->payload($request->user(), $patient)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, Patient $patient): array
    {
        $background = MedicalBackground::query()->with('updater:id,name')->find($patient->id);

        return [
            'patient_id' => $patient->id,
            'conditions' => $background->conditions ?? [],
            'notes' => $background?->notes,
            'updated_at' => $background?->updated_at?->toIso8601String(),
            'updated_by' => $background?->updater?->name,
            'can_edit' => $user->can('medical_background.manage'),
            'options' => array_map(fn (MedicalCondition $condition) => ['value' => $condition->value, 'label' => $condition->label()], MedicalCondition::cases()),
        ];
    }
}
