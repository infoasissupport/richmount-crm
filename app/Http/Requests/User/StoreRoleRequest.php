<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('roles.edit') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'display_name' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $slug = Str::slug((string) $value, '_');
                    if ($slug === '') {
                        $fail('Enter a valid user type name containing letters or numbers.');

                        return;
                    }
                    if ($slug === 'super_admin' || Role::where('guard_name', 'web')->where('name', $slug)->exists()) {
                        $fail('A user type with this name already exists.');
                    }
                },
            ],
            'copy_from' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ];
    }
}
