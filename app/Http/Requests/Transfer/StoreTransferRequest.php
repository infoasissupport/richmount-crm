<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('transfers.create') ?? false;
    }

    public function rules(): array
    {
        $user = $this->user();

        return [
            'from_user_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('role_name', 'engineer'),
                'different:to_user_id',
                // An engineer may only send their own cash, never another engineer's.
                Rule::when($user?->isEngineer(), [Rule::in([$user?->id])]),
            ],
            'to_user_id' => ['required', Rule::exists('users', 'id')->where('role_name', 'engineer')->where('is_active', true)],
            'amount' => ['required', 'numeric', 'min:1'],
            'date' => ['nullable', 'date'],
            'payment_method' => ['required', 'in:cash,cheque,bank_transfer'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from_user_id.different' => 'The sending engineer and the receiving engineer must be different people.',
            'from_user_id.in' => 'You can only transfer your own petty cash.',
            'to_user_id.exists' => 'Select an active Project Engineer to receive the cash.',
        ];
    }
}
