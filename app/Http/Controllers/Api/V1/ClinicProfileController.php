<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateClinicProfileRequest;
use App\Models\ClinicProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Configuración → Datos de la clínica. Everyone reads it (printed recetas and presupuestos use
 * it); only settings.manage (admin) changes it, and every change is logged with old → new.
 */
class ClinicProfileController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload(ClinicProfile::current())]);
    }

    public function update(UpdateClinicProfileRequest $request): JsonResponse
    {
        $profile = DB::transaction(function () use ($request) {
            $profile = ClinicProfile::query()->lockForUpdate()->orderBy('id')->first() ?? new ClinicProfile;
            $before = $profile->only(ClinicProfile::FIELDS);
            $profile->fill([...$request->validated(), 'updated_by' => $request->user()->id]);
            $changes = [];
            foreach (ClinicProfile::FIELDS as $field) {
                if (($before[$field] ?? null) !== $profile->{$field}) {
                    $changes[$field] = ['old' => $before[$field] ?? null, 'new' => $profile->{$field}];
                }
            }
            $profile->save();

            if ($changes !== []) {
                // Company data, not personal data: the values go to the log as the bitácora.
                Log::channel('security')->info('clinic_profile.updated', ['actor_id' => $request->user()->id, 'changes' => $changes]);
            }

            return $profile;
        });

        return response()->json(['data' => $this->payload($profile->refresh()->load('updater:id,name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ClinicProfile $profile): array
    {
        return [
            ...$profile->only(ClinicProfile::FIELDS),
            'is_configured' => $profile->exists,
            'updated_at' => $profile->updated_at?->toIso8601String(),
            'updated_by' => $profile->exists ? $profile->updater?->name : null,
        ];
    }
}
