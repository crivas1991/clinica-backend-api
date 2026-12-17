<?php

namespace App\Http\Requests\Users;

use App\Enums\RoleName;
use App\Http\Requests\Users\Concerns\ValidatesUserData;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use ValidatesUserData;

    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->userRules($this->target()->id),
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * An admin cannot lock themselves out: no self-deactivation and no dropping their own admin role.
     * This also guarantees there is always at least one active admin.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->target()->is($this->user())) {
                    return;
                }

                if ($this->has('is_active') && ! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'No puede desactivar su propio usuario.');
                }

                if ($this->input('role') !== RoleName::Admin->value) {
                    $validator->errors()->add('role', 'No puede quitarse a sí mismo el rol de administrador.');
                }
            },
        ];
    }

    private function target(): User
    {
        return $this->route('user');
    }
}
