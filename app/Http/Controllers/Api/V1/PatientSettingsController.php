<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePatientSettingsRequest;
use App\Models\Specialty;
use App\Support\PatientFormSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Configuración → Pacientes. Everyone may read it (the patient form depends on it); only
 * settings.manage (admin) may change it.
 */
class PatientSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    public function update(UpdatePatientSettingsRequest $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            PatientFormSettings::save($request->options(), $request->user()->id);

            // "Médicos de cabecera": only the chosen active specialties.
            $ids = $request->primaryCareSpecialtyIds();
            Specialty::query()->whereIn('id', $ids)->update(['is_primary_care' => true]);
            Specialty::query()->whereNotIn('id', $ids)->where('is_active', true)->update(['is_primary_care' => false]);
        });

        Log::channel('security')->info('settings.updated', [
            'actor_id' => $request->user()->id, 'key' => PatientFormSettings::KEY, 'values' => $request->options(),
        ]);

        return response()->json(['data' => $this->payload()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            ...PatientFormSettings::all(),
            'primary_care_specialty_ids' => Specialty::query()->active()->where('is_primary_care', true)->orderBy('sort_order')->pluck('id')->all(),
        ];
    }
}
