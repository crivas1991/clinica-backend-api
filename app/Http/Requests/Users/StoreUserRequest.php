<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\Users\Concerns\ValidatesUserData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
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
            ...$this->userRules(),
            // Temporary password typed by the admin; the user must change it on first login.
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
