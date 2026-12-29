<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionRequest extends FormRequest
{
    /**
     * Built-in editable roles kept for backwards compatibility; all non-super_admin roles are editable.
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
            'role' => ['required', 'string', Rule::notIn(['super_admin']), Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'permission' => ['required', 'string', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
            'granted' => ['required', 'boolean'],
        ];
    }
}
