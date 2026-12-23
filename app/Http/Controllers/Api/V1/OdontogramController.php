<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DoctorType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Odontogram\UpdateOdontogramRequest;
use App\Models\ClinicalAuditLog;
use App\Models\Doctor;
use App\Models\OdontogramMark;
use App\Models\OralAssessment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Odontograms of a patient: one per doctor (decision 22-12-2026), each updated over time, plus a
 * read-only view of how it was on the first visit. Doctors and admin read them all (clinical.view,
 * reception does not); a doctor edits only their own and the admin any. Every change is written to
 * the bitácora (clinical_audit_logs).
 */
class OdontogramController extends Controller
{
    private const ASSESSMENT_FIELDS = ['teeth_count', 'tartar_level', 'periodontal_condition', 'presumptive_diagnosis', 'treatment_plan'];

    /** Doctors that have an odontogram of the patient, plus the current user's own. */
    public function index(Request $request, Patient $patient): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $own = $user->doctor?->type === DoctorType::Internal ? $user->doctor : null;

        $ids = $patient->odontogramMarks()->distinct()->pluck('doctor_id')
            ->merge($patient->oralAssessments()->pluck('doctor_id'))
            ->when($own, fn ($ids) => $ids->push($own->id))
            ->unique();

        $doctors = Doctor::query()->with('specialty:id,name')->whereIn('id', $ids)->get()
            ->sortBy(fn (Doctor $doctor) => [$doctor->id === $own?->id ? 0 : 1, $doctor->full_name])
            ->values();

        $withData = $patient->odontogramMarks()->distinct()->pluck('doctor_id')
            ->merge($patient->oralAssessments()->pluck('doctor_id'))->unique()->all();

        return response()->json(['data' => $doctors->map(fn (Doctor $doctor) => [
            'id' => $doctor->id,
            'full_name' => $doctor->full_name,
            'specialty' => $doctor->specialty?->name,
            'is_active' => $doctor->is_active,
            'is_mine' => $doctor->id === $own?->id,
            'has_data' => in_array($doctor->id, $withData, true),
            'can_edit' => UpdateOdontogramRequest::canEdit($user, $doctor),
        ])]);
    }

    public function show(Request $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);
        $view = $request->validate(['view' => ['nullable', Rule::in(['current', 'first'])]])['view'] ?? 'current';

        return response()->json(['data' => $this->payload($request->user(), $patient, $doctor, $view)]);
    }

    public function update(UpdateOdontogramRequest $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);
        $userId = $request->user()->id;
        $changes = [];

        DB::transaction(function () use ($request, $patient, $doctor, $userId, &$changes) {
            // Two people saving the same patient at once: one waits for the other.
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            $now = now();
            $wanted = $request->marks();
            $current = $this->marks($patient, $doctor)->current()->get()->keyBy(fn (OdontogramMark $mark) => $mark->slot());
            $added = [];
            $removed = [];

            foreach ($current as $slot => $mark) {
                $keep = isset($wanted[$slot])
                    && $wanted[$slot]['type'] === $mark->type->value
                    && $wanted[$slot]['status'] === $mark->status->value
                    && $wanted[$slot]['note'] === $mark->note;

                if ($keep) {
                    unset($wanted[$slot]);
                } else {
                    $mark->update(['removed_at' => $now, 'removed_by' => $userId]);
                    $removed[] = $this->describeMark($mark);
                }
            }

            foreach ($wanted as $mark) {
                $this->marks($patient, $doctor)->create([...$mark, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'created_by' => $userId, 'created_at' => $now]);
                $added[] = $mark;
            }

            if ($added || $removed) {
                $changes['marks'] = ['added' => $added, 'removed' => $removed];
            }

            $assessmentChanges = $this->saveAssessment($patient, $doctor, $request->assessment(), $userId);
            if ($assessmentChanges) {
                $changes['assessment'] = $assessmentChanges;
            }

            if ($changes) {
                ClinicalAuditLog::query()->create([
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'user_id' => $userId,
                    'action' => 'odontogram.updated',
                    'changes' => $changes,
                    'ip_address' => $request->ip(),
                ]);
            }
        });

        // Only ids and counts in the application log: the clinical detail stays in the bitácora.
        Log::channel('security')->info('odontogram.updated', [
            'actor_id' => $userId, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'added' => count($changes['marks']['added'] ?? []), 'removed' => count($changes['marks']['removed'] ?? []),
            'assessment_fields' => array_keys($changes['assessment'] ?? []),
        ]);

        return response()->json(['data' => $this->payload($request->user(), $patient, $doctor, 'current')]);
    }

    /** Bitácora of one odontogram: the admin and the doctor who owns it. */
    public function history(Request $request, Patient $patient, Doctor $doctor): JsonResponse
    {
        abort_unless($doctor->type === DoctorType::Internal, 404);
        abort_unless(UpdateOdontogramRequest::canEdit($request->user(), $doctor), 403);

        $page = ClinicalAuditLog::query()
            ->with('user:id,name')
            ->where('patient_id', $patient->id)
            ->where('doctor_id', $doctor->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (ClinicalAuditLog $log) => [
                'id' => $log->id,
                'created_at' => $log->created_at->toIso8601String(),
                'user' => $log->user?->name,
                'action' => $log->action,
                'changes' => $log->changes,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            ],
        ]);
    }

    /**
     * @return Builder<OdontogramMark>
     */
    private function marks(Patient $patient, Doctor $doctor)
    {
        return OdontogramMark::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id);
    }

    /**
     * @return array{tooth: int, surface: ?string, type: string, status: string, note: ?string}
     */
    private function describeMark(OdontogramMark $mark): array
    {
        return [
            'tooth' => $mark->tooth,
            'surface' => $mark->surface?->value,
            'type' => $mark->type->value,
            'status' => $mark->status->value,
            'note' => $mark->note,
        ];
    }

    /**
     * Saves the oral assessment when something changed.
     *
     * @param  array<string, mixed>|null  $input
     * @return array<string, array{old: mixed, new: mixed}> changed fields
     */
    private function saveAssessment(Patient $patient, Doctor $doctor, ?array $input, int $userId): array
    {
        $assessment = OralAssessment::query()->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->first();
        $old = $assessment ? $this->assessmentValues($assessment) : array_fill_keys(self::ASSESSMENT_FIELDS, null);
        $new = [];
        foreach (self::ASSESSMENT_FIELDS as $field) {
            $new[$field] = $input[$field] ?? null;
        }
        $new['teeth_count'] = $new['teeth_count'] === null ? null : (int) $new['teeth_count'];

        $changes = [];
        foreach (self::ASSESSMENT_FIELDS as $field) {
            if ($old[$field] !== $new[$field]) {
                $changes[$field] = ['old' => $old[$field], 'new' => $new[$field]];
            }
        }

        if ($changes) {
            OralAssessment::query()->updateOrCreate(
                ['patient_id' => $patient->id, 'doctor_id' => $doctor->id],
                [...$new, 'updated_by' => $userId],
            );
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private function assessmentValues(OralAssessment $assessment): array
    {
        return [
            'teeth_count' => $assessment->teeth_count,
            'tartar_level' => $assessment->tartar_level?->value,
            'periodontal_condition' => $assessment->periodontal_condition?->value,
            'presumptive_diagnosis' => $assessment->presumptive_diagnosis,
            'treatment_plan' => $assessment->treatment_plan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, Patient $patient, Doctor $doctor, string $view): array
    {
        $firstAt = $this->marks($patient, $doctor)->min('created_at');
        $firstDay = $firstAt ? Carbon::parse($firstAt)->endOfDay() : null;

        $marks = ($view === 'first' && $firstDay ? $this->marks($patient, $doctor)->asOf($firstDay) : $this->marks($patient, $doctor)->current())
            ->with('creator:id,name')->orderBy('tooth')->orderBy('surface')->get();

        $assessment = $view === 'current'
            ? OralAssessment::query()->with('updater:id,name')->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->first()
            : null;

        // Only the odontogram's own saves (the same bitácora also holds the cuadro clínico).
        $lastChange = ClinicalAuditLog::query()->with('user:id,name')
            ->where('patient_id', $patient->id)->where('doctor_id', $doctor->id)->where('action', 'odontogram.updated')
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        $canEdit = UpdateOdontogramRequest::canEdit($user, $doctor);

        return [
            'patient_id' => $patient->id,
            'doctor' => ['id' => $doctor->id, 'full_name' => $doctor->full_name],
            'view' => $view,
            'can_edit' => $canEdit,
            'can_view_history' => $canEdit,
            'first_visit_date' => $firstDay?->toDateString(),
            'marks' => $marks->map(fn (OdontogramMark $mark) => [
                ...$this->describeMark($mark),
                'created_at' => $mark->created_at->toIso8601String(),
                'created_by' => $mark->creator?->name,
            ])->values(),
            'assessment' => $assessment ? [
                ...$this->assessmentValues($assessment),
                'updated_at' => $assessment->updated_at?->toIso8601String(),
                'updated_by' => $assessment->updater?->name,
            ] : null,
            'updated_at' => $lastChange?->created_at->toIso8601String(),
            'updated_by' => $lastChange?->user?->name,
        ];
    }
}
