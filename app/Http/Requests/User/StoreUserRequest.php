<?php

namespace App\Http\Requests\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.edit') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role_name' => [
                'required',
                'string',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === 'super_admin' && User::where('role_name', 'super_admin')->exists()) {
                        $fail('A Super Admin account already exists. Only one Super Admin is allowed.');
                    }
                },
            ],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'all_branches' => ['nullable', 'boolean'],
            'phone' => ['nullable', 'string', 'max:30'],
            'engineer_code' => ['nullable', 'string', 'max:20'],
            'zoho_petty_cash_account_id' => ['nullable', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
