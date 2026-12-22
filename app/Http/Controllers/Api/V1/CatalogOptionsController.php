<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentTypeResource;
use App\Http\Resources\InsurerResource;
use App\Http\Resources\ReferralSourceResource;
use App\Http\Resources\SpecialtyResource;
use App\Models\DocumentType;
use App\Models\Insurer;
use App\Models\ReferralSource;
use App\Models\Specialty;
use App\Support\PatientFormSettings;
use Illuminate\Http\JsonResponse;

/**
 * Every small catalog the patient form needs, in one request (active entries, in order).
 */
class CatalogOptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $ordered = fn (string $model) => $model::query()->active()->orderBy('sort_order')->orderBy('name')->get();

        return response()->json(['data' => [
            // Configuración → Pacientes: optional sections shown in the form.
            'patient_form' => PatientFormSettings::all(),
            'document_types' => DocumentTypeResource::collection($ordered(DocumentType::class)),
            'insurers' => InsurerResource::collection($ordered(Insurer::class)),
            'referral_sources' => ReferralSourceResource::collection($ordered(ReferralSource::class)),
            // One "primary care doctor" field per specialty in the patient record.
            'primary_care_specialties' => SpecialtyResource::collection(
                Specialty::query()->active()->where('is_primary_care', true)->orderBy('sort_order')->orderBy('name')->get(),
            ),
        ]]);
    }
}
