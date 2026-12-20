<?php

namespace App\Http\Resources;

use App\Models\Patient;
use App\Models\PatientGuardian;
use App\Models\PatientPrimaryDoctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full patient record with every section.
 *
 * @mixin Patient
 */
class PatientResource extends JsonResource
{
    public const RELATIONS = [
        'documentType', 'district.department', 'referredBy', 'registeredBranch', 'creator:id,name', 'updater:id,name',
        'primaryDoctors.specialty', 'primaryDoctors.doctor', 'guardians', 'billingInfo', 'insurance.insurer', 'referralSources',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $billing = $this->billingInfo;
        $insurance = $this->insurance;

        return [
            'id' => $this->id,
            'record_number' => $this->record_number,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'birth_date' => $this->birth_date->format('Y-m-d'),
            'age' => $this->age,
            'is_minor' => $this->age < Patient::ADULT_AGE,
            'sex' => $this->sex->value,
            'referred_by' => $this->referredBy ? [
                'id' => $this->referredBy->id,
                'full_name' => $this->referredBy->full_name,
                'type' => $this->referredBy->type->value,
                'is_active' => $this->referredBy->is_active,
            ] : null,
            'district' => $this->district ? [
                'id' => $this->district->id,
                'name' => $this->district->name,
                'municipality' => $this->district->municipality,
                'department' => ['id' => $this->district->department->id, 'name' => $this->district->department->name],
            ] : null,
            'address' => $this->address,
            'document_type' => $this->documentType ? [
                'id' => $this->documentType->id,
                'code' => $this->documentType->code,
                'name' => $this->documentType->name,
                'is_active' => $this->documentType->is_active,
            ] : null,
            'document_number' => $this->document_number,
            'email' => $this->email,
            'home_phone' => $this->home_phone,
            'mobile_phone' => $this->mobile_phone,
            'work_phone' => $this->work_phone,
            'registered_branch' => [
                'id' => $this->registeredBranch->id,
                'code' => $this->registeredBranch->code,
                'name' => $this->registeredBranch->name,
            ],
            'primary_doctors' => $this->primaryDoctors->sortBy(fn (PatientPrimaryDoctor $item) => $item->specialty->sort_order)->map(fn (PatientPrimaryDoctor $item) => [
                'specialty' => ['id' => $item->specialty->id, 'name' => $item->specialty->name],
                'doctor' => ['id' => $item->doctor->id, 'full_name' => $item->doctor->full_name, 'is_active' => $item->doctor->is_active],
            ])->values(),
            'guardians' => $this->guardians->sortBy(fn (PatientGuardian $guardian) => $guardian->relationship->value === 'guardian' ? 2 : ($guardian->relationship->value === 'father' ? 1 : 0))->map(fn (PatientGuardian $guardian) => [
                'relationship' => $guardian->relationship->value,
                'relationship_label' => $guardian->relationship->label(),
                'full_name' => $guardian->full_name,
                'document_number' => $guardian->document_number,
                'email' => $guardian->email,
                'home_phone' => $guardian->home_phone,
                'mobile_phone' => $guardian->mobile_phone,
                'work_phone' => $guardian->work_phone,
            ])->values(),
            'billing' => $billing ? [
                'nit' => $billing->nit,
                'nrc' => $billing->nrc,
                'business_name' => $billing->business_name,
                'economic_activity' => $billing->economic_activity,
                'address' => $billing->address,
            ] : null,
            'insurance' => $insurance ? [
                'insurer' => ['id' => $insurance->insurer->id, 'name' => $insurance->insurer->name, 'is_active' => $insurance->insurer->is_active],
                'policy_number' => $insurance->policy_number,
                'card_number' => $insurance->card_number,
                'policyholder' => $insurance->policyholder,
            ] : null,
            'referral_sources' => $this->referralSources->sortBy('sort_order')->map(fn ($source) => [
                'id' => $source->id,
                'name' => $source->name,
                'requires_detail' => $source->requires_detail,
                'is_active' => $source->is_active,
            ])->values(),
            'referral_source_detail' => $this->referral_source_detail,
            'created_by' => $this->creator?->name,
            'updated_by' => $this->updater?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
