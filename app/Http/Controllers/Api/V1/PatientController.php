<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\PatientListRequest;
use App\Http\Requests\Patients\PatientRequest;
use App\Http\Resources\PatientListResource;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Patient records. Every authenticated user may search and read them; patients.manage
 * (admin, recepcion) may register and edit. Records are never deleted.
 */
class PatientController extends Controller
{
    private const PER_PAGE = 15;

    public function index(PatientListRequest $request): AnonymousResourceCollection
    {
        $term = $request->validated('q');

        $patients = Patient::query()
            ->with(['documentType:id,code', 'registeredBranch:id,name'])
            ->search($term)
            // Without a search, the most recent records first.
            ->when(blank($term), fn ($query) => $query->orderByDesc('record_number'))
            // Typing a record number shows that record first.
            ->when(filled($term) && ctype_digit((string) $term) && strlen((string) $term) <= 9, fn ($query) => $query->orderByRaw('record_number = ? DESC', [(int) $term]))
            ->when(filled($term), fn ($query) => $query->orderBy('last_name')->orderBy('first_name'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return PatientListResource::collection($patients);
    }

    public function show(Patient $patient): PatientResource
    {
        return new PatientResource($patient->load(PatientResource::RELATIONS));
    }

    public function store(PatientRequest $request): JsonResponse
    {
        if ($duplicate = $this->duplicateResponse($request)) {
            return $duplicate;
        }

        $userId = $request->user()->id;

        try {
            $patient = DB::transaction(function () use ($request, $userId) {
                $patient = Patient::query()->create([...$request->patientData(), 'created_by' => $userId, 'updated_by' => $userId]);
                $this->saveSections($patient, $request);

                return $patient;
            });
        } catch (UniqueConstraintViolationException) {
            // Two receptionists registered the same document at the same moment.
            return $this->duplicateResponse($request) ?? abort(409);
        }

        $this->log('patient.created', $request, $patient);

        return (new PatientResource($patient->refresh()->load(PatientResource::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(PatientRequest $request, Patient $patient): JsonResponse|PatientResource
    {
        if ($duplicate = $this->duplicateResponse($request, $patient)) {
            return $duplicate;
        }

        try {
            DB::transaction(function () use ($request, $patient) {
                $patient->update([...$request->patientData(), 'updated_by' => $request->user()->id]);
                $this->saveSections($patient, $request);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateResponse($request, $patient) ?? abort(409);
        }

        $this->log('patient.updated', $request, $patient);

        return new PatientResource($patient->refresh()->load(PatientResource::RELATIONS));
    }

    /** Child tables: replaced with what the form sent (inside the caller's transaction). */
    private function saveSections(Patient $patient, PatientRequest $request): void
    {
        // Sections disabled in Configuración → Pacientes keep what they had.
        if ($request->sectionEnabled('primary_doctors')) {
            $patient->primaryDoctors()->delete();
            foreach ($request->primaryDoctors() as $specialtyId => $doctorId) {
                $patient->primaryDoctors()->create(['specialty_id' => $specialtyId, 'doctor_id' => $doctorId]);
            }
        }

        // null = adult: the guardians stored while they were a minor are kept as history.
        $guardians = $request->guardians();
        if ($guardians !== null) {
            // With the work phone disabled, the one already stored is kept.
            $workPhones = $patient->guardians()->pluck('work_phone', 'relationship')->all();
            $patient->guardians()->delete();
            foreach ($guardians as $guardian) {
                if (! $request->sectionEnabled('work_phone')) {
                    $guardian['work_phone'] = $workPhones[$guardian['relationship']] ?? null;
                }
                $patient->guardians()->create($guardian);
            }
        }

        if ($request->sectionEnabled('billing')) {
            $billing = $request->billing();
            $billing === null
                ? $patient->billingInfo()->delete()
                : $patient->billingInfo()->updateOrCreate([], $billing);
        }

        if ($request->sectionEnabled('insurance')) {
            $insurance = $request->insurance();
            $insurance === null
                ? $patient->insurance()->delete()
                : $patient->insurance()->updateOrCreate([], $insurance);
        }

        if ($request->sectionEnabled('referral_sources')) {
            $patient->referralSources()->sync($request->referralSourceIds());
        }
    }

    /**
     * 409 with the existing record when the document already belongs to another patient, so the
     * form can offer to open it.
     */
    private function duplicateResponse(PatientRequest $request, ?Patient $current = null): ?JsonResponse
    {
        $data = $request->patientData();
        if (empty($data['document_number'])) {
            return null;
        }

        $existing = Patient::query()
            ->where('document_type_id', $data['document_type_id'])
            ->where('document_number', $data['document_number'])
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->first(['id', 'record_number', 'first_name', 'last_name']);

        if (! $existing) {
            return null;
        }

        $message = "Ya existe un paciente con ese documento: Exp# {$existing->record_number}.";

        return response()->json([
            'message' => $message,
            'code' => 'duplicate_document',
            'errors' => ['document_number' => [$message]],
            'existing_patient' => ['id' => $existing->id, 'record_number' => $existing->record_number, 'full_name' => $existing->full_name],
        ], 409);
    }

    /** Only ids: no patient data in the application logs. */
    private function log(string $event, PatientRequest $request, Patient $patient): void
    {
        Log::channel('security')->info($event, ['actor_id' => $request->user()->id, 'patient_id' => $patient->id]);
    }
}
