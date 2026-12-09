<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionRequest extends FormRequest
{
    /**
     * Roles whose permissions can be changed from the matrix. Super Admin always keeps every permission.
     *
     * @var list<string>
     */
    public const EDITABLE_ROLES = ['estimation', 'engineer', 'accountant'];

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
            'role' => ['required', 'string', Rule::in(self::EDITABLE_ROLES), Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'permission' => ['required', 'string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
            'granted' => ['required', 'boolean'],
        ];
    }
}
