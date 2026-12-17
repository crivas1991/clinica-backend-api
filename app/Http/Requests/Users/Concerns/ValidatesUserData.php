<?php

namespace App\Http\Requests\Users\Concerns;

use App\Enums\RoleName;
use Illuminate\Validation\Rule;

/**
 * Rules shared by StoreUserRequest and UpdateUserRequest.
 */
trait ValidatesUserData
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function userRules(?int $ignoreUserId = null): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'email' => [
                'required', 'string', 'email:rfc', 'max:255',
                Rule::unique('users', 'email')->ignore($ignoreUserId),
            ],
            'role' => ['required', 'string', Rule::enum(RoleName::class)],
            // Admins see every branch; the other roles need at least one.
            'branch_ids' => [
                Rule::requiredIf(fn () => $this->roleRequiresBranches()),
                'array', 'max:50',
            ],
            'branch_ids.*' => [
                'integer', 'distinct',
                Rule::exists('branches', 'id')->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_ids.required' => 'Asigne al menos una sucursal para este rol.',
        ];
    }

    private function roleRequiresBranches(): bool
    {
        return RoleName::tryFrom((string) $this->input('role'))?->requiresBranches() ?? false;
    }

    /**
     * Branches to store: none for an admin (they see every branch).
     *
     * @return list<int>
     */
    public function branchIds(): array
    {
        return $this->roleRequiresBranches() ? array_map('intval', $this->validated('branch_ids', [])) : [];
    }
}
