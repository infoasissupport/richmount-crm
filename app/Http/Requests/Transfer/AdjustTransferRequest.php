<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Accountant adjustment of an already approved transfer.
 */
class AdjustTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('adjust', $this->route('transfer')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'adjustment_reason' => ['required', 'string', 'max:500'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'adjustment_reason.required' => 'Enter the reason for adjusting this approved transfer.',
            'confirm.accepted' => 'Confirm the adjustment before saving.',
        ];
    }
}
