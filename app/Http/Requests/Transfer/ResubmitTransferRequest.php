<?php

namespace App\Http\Requests\Transfer;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResubmitTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $transfer = $this->route('transfer');

        return $transfer && ($this->user()?->can('resubmit', $transfer) ?? false);
    }

    public function rules(): array
    {
        $transfer = $this->route('transfer');
        $pettyCashRoles = User::pettyCashRoleNames();
        $isCardPayment = $transfer?->isCardBillPayment() ?? false;

        return [
            'company_card_id' => [
                Rule::excludeIf(! $isCardPayment),
                'sometimes',
                'required',
                Rule::exists('company_cards', 'id')->where('is_active', true),
            ],
            'to_user_id' => [
                Rule::excludeIf($isCardPayment),
                'sometimes',
                Rule::exists('users', 'id')->whereIn('role_name', $pettyCashRoles)->where('is_active', true),
                Rule::when($transfer && $transfer->from_user_id, [Rule::notIn([$transfer->from_user_id])]),
                Rule::when($transfer && ! $transfer->from_user_id && $transfer->created_by_id, [Rule::notIn([$transfer->created_by_id])]),
            ],
            'amount' => ['required', 'numeric', 'min:1'],
            'date' => [
                'sometimes',
                'date',
                'after_or_equal:'.now()->startOfYear()->toDateString(),
                'before_or_equal:'.now()->toDateString(),
            ],
            'payment_method' => ['required', $isCardPayment ? 'in:cash' : 'in:cash,bank_transfer,card,cheque'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
