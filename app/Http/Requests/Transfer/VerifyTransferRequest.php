<?php

namespace App\Http\Requests\Transfer;

use App\Models\Transfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Accountant verification of an engineer-to-engineer transfer, with an optional amount correction.
 */
class VerifyTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('verify', $this->route('transfer')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
            'verification_remarks' => ['nullable', 'string', 'max:1000'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * A changed amount must say why.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Transfer $transfer */
                $transfer = $this->route('transfer');

                if (round((float) $this->input('amount'), 2) !== round((float) $transfer->amount, 2)
                    && blank($this->input('correction_reason'))) {
                    $validator->errors()->add('correction_reason', 'Enter a correction reason when changing the transfer amount.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.accepted' => 'Confirm that you have verified the final amount before approving.',
        ];
    }
}
