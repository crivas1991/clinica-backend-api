<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Catalogs\Concerns\CatalogRules;
use App\Models\DocumentType;
use App\Rules\UniqueIgnoringCase;
use App\Rules\ValidPattern;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create and update a document type (catalogs.manage).
 */
class DocumentTypeRequest extends FormRequest
{
    use CatalogRules;

    public function authorize(): bool
    {
        return $this->user()?->can('catalogs.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        $format = $this->input('format');
        $example = $this->input('format_example');

        $this->merge([
            'code' => is_string($code) ? mb_strtoupper(trim($code)) : $code,
            'name' => self::cleanText($this->input('name')),
            // Spaces may be meaningful inside a pattern: only trim.
            'format' => is_string($format) ? (trim($format) ?: null) : $format,
            'format_example' => is_string($example) ? (trim($example) ?: null) : $example,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DocumentType|null $type */
        $type = $this->route('document_type');

        return [
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9-]+$/', Rule::unique('document_types', 'code')->ignore($type)],
            'name' => ['required', 'string', 'min:2', 'max:60', new UniqueIgnoringCase(
                'document_types', ignoreId: $type?->id, message: 'Ya existe un tipo de documento con ese nombre.',
            )],
            'format' => ['nullable', 'string', 'max:100', new ValidPattern],
            'format_example' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_active' => [$type ? 'required' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * The example must follow the format, so the hint shown to reception is right.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $format = $this->input('format');
            $example = $this->input('format_example');

            if ($validator->errors()->isEmpty() && is_string($format) && is_string($example)
                && preg_match(ValidPattern::delimit($format), $example) !== 1) {
                $validator->errors()->add('format_example', 'El ejemplo no cumple el formato.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.regex' => 'El código solo puede tener letras, números y guiones (sin espacios).'];
    }
}
