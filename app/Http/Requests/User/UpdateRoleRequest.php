<?php

namespace App\Http\Requests\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UpdateRoleRequest extends FormRequest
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
        /** @var Role|null $role */
        $role = $this->route('role');
        $isSystemRole = $role && in_array($role->name, User::SYSTEM_ROLES, true);

        return [
            'display_name' => [
                $isSystemRole ? 'nullable' : 'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($role) {
                    if ($role && $role->name === 'super_admin') {
                        $fail('Super Admin cannot be modified.');

                        return;
                    }
                    if (! filled($value)) {
                        return;
                    }
                    $duplicate = Role::where('guard_name', 'web')
                        ->where('id', '!=', $role?->id)
                        ->whereRaw('LOWER(display_name) = ?', [strtolower(trim((string) $value))])
                        ->exists();
                    if ($duplicate) {
                        $fail('Another user type already uses this name.');
                    }
                },
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ];
    }
}
