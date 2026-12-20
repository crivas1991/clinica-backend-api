<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\ReferralSource;
use App\Rules\UniqueIgnoringCase;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create and update a referral source (catalogs.manage).
 */
class ReferralSourceRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => self::cleanText($this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ReferralSource|null $source */
        $source = $this->route('referral_source');

        return [
            'name' => ['required', 'string', 'min:2', 'max:60', new UniqueIgnoringCase(
                'referral_sources', ignoreId: $source?->id, message: 'Ya existe un medio de contacto con ese nombre.',
            )],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_default' => ['required', 'boolean'],
            'requires_detail' => ['required', 'boolean'],
            'is_active' => [$source ? 'required' : 'prohibited', 'boolean'],
        ];
    }
}
