<?php

namespace App\Models;

use App\Enums\Sex;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Patient record ("expediente"). Never deleted for real (soft deletes). The record number comes
 * from the patients_record_number_seq sequence, so it is not fillable.
 */
#[Fillable([
    'first_name', 'last_name', 'birth_date', 'sex', 'referred_by_doctor_id', 'district_id', 'address',
    'document_type_id', 'document_number', 'email', 'home_phone', 'mobile_phone', 'work_phone',
    'referral_source_detail', 'registered_branch_id', 'created_by', 'updated_by',
])]
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, SoftDeletes;

    /** Age (in years) from which a patient is an adult. */
    public const ADULT_AGE = 18;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'sex' => Sex::class,
        ];
    }

    public static function ageFrom(Carbon|string $birthDate): int
    {
        return Carbon::parse($birthDate)->age;
    }

    public static function isMinorBirthDate(Carbon|string $birthDate): bool
    {
        return self::ageFrom($birthDate) < self::ADULT_AGE;
    }

    /**
     * @return Attribute<int, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(fn () => self::ageFrom($this->birth_date));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    /** Uppercase, without spaces: "01234567-8", "A1234567". */
    public static function normalizeDocument(?string $number): ?string
    {
        if ($number === null) {
            return null;
        }

        return mb_strtoupper(preg_replace('/\s+/u', '', $number)) ?: null;
    }

    /**
     * Search by record number, name (accent and case insensitive, words in any order), document, phone or the
     * document or mobile phone of a guardian. Every value goes as a binding.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim(preg_replace('/\s+/u', ' ', (string) $term));
        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $compact = '%'.addcslashes((string) self::normalizeDocument($term), '%_\\').'%';

        $query->where(function (Builder $query) use ($term, $like, $compact) {
            if (ctype_digit($term) && strlen($term) <= 9) {
                $query->orWhere('record_number', (int) $term);
            }

            // Name: every word typed must appear, in any order ("maria nunez" finds "María José Núñez").
            $query->orWhere(function (Builder $query) use ($term) {
                foreach (array_slice(explode(' ', mb_strtolower($term)), 0, 6) as $word) {
                    $query->whereRaw(
                        "immutable_unaccent(lower(first_name || ' ' || last_name)) LIKE immutable_unaccent(?)",
                        ['%'.addcslashes($word, '%_\\').'%'],
                    );
                }
            });

            $query
                ->orWhereLike('document_number', $compact)
                ->orWhereLike('mobile_phone', $like)
                ->orWhereLike('home_phone', $like)
                // Minors: by the document or mobile phone of their mother, father or guardian.
                ->orWhereHas('guardians', fn (Builder $query) => $query
                    ->whereLike('document_number', $compact)
                    ->orWhereLike('mobile_phone', $like));
        });
    }

    /**
     * @return BelongsTo<DocumentType, $this>
     */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'referred_by_doctor_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function registeredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'registered_branch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return HasMany<PatientPrimaryDoctor, $this>
     */
    public function primaryDoctors(): HasMany
    {
        return $this->hasMany(PatientPrimaryDoctor::class);
    }

    /**
     * @return HasMany<PatientGuardian, $this>
     */
    public function guardians(): HasMany
    {
        return $this->hasMany(PatientGuardian::class);
    }

    /**
     * @return HasOne<PatientBillingInfo, $this>
     */
    public function billingInfo(): HasOne
    {
        return $this->hasOne(PatientBillingInfo::class);
    }

    /**
     * @return HasOne<PatientInsurance, $this>
     */
    public function insurance(): HasOne
    {
        return $this->hasOne(PatientInsurance::class);
    }

    /**
     * @return HasMany<OdontogramMark, $this>
     */
    public function odontogramMarks(): HasMany
    {
        return $this->hasMany(OdontogramMark::class);
    }

    /**
     * @return HasOne<MedicalBackground, $this>
     */
    public function medicalBackground(): HasOne
    {
        return $this->hasOne(MedicalBackground::class);
    }

    /**
     * @return HasMany<ClinicalRecord, $this>
     */
    public function clinicalRecords(): HasMany
    {
        return $this->hasMany(ClinicalRecord::class);
    }

    /**
     * @return HasMany<OralAssessment, $this>
     */
    public function oralAssessments(): HasMany
    {
        return $this->hasMany(OralAssessment::class);
    }

    /**
     * @return BelongsToMany<ReferralSource, $this>
     */
    public function referralSources(): BelongsToMany
    {
        return $this->belongsToMany(ReferralSource::class);
    }
}
