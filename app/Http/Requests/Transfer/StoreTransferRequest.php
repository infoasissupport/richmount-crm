<?php

namespace App\Http\Requests\Transfer;

use App\Models\Transfer;
use App\Models\User;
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
        $isPersonalSender = $user && ($user->isEngineer() || $user->isEstimation() || ($user->isCustomRole() && ! $user->can('transfers.approve')));
        $pettyCashRoles = User::pettyCashRoleNames();
        $transferType = (string) $this->input('transfer_type', Transfer::TYPE_INTERNAL);
        $isCardBillPayment = $transferType === Transfer::TYPE_CARD_BILL_PAYMENT;

        return [
            'transfer_type' => ['nullable', Rule::in([Transfer::TYPE_INTERNAL, Transfer::TYPE_CARD_BILL_PAYMENT])],
            'company_card_id' => [
                'exclude_unless:transfer_type,card_bill_payment',
                'required',
                Rule::exists('company_cards', 'id')->where('is_active', true),
            ],
            'from_user_id' => [
                Rule::excludeIf($isCardBillPayment),
                'nullable',
                Rule::exists('users', 'id')->whereIn('role_name', $pettyCashRoles),
                'different:to_user_id',
                // Engineers and estimation users may only send their own cash, never another user's.
                Rule::when($isPersonalSender, [Rule::in([$user?->id])]),
                // Accountants sending from a specific user balance may only send their own petty cash.
                Rule::when($user?->isAccountant(), [Rule::in([$user?->id])]),
            ],
            'to_user_id' => [
                Rule::excludeIf($isCardBillPayment),
                'required',
                Rule::exists('users', 'id')->whereIn('role_name', $pettyCashRoles)->where('is_active', true),
                // Disbursing from Main Float / Company (no sender) cannot go to yourself (no maker-checker).
                Rule::when(! $isCardBillPayment && ! $this->filled('from_user_id') && ($user?->isAccountant() || $user?->isSuperAdmin()), [
                    Rule::notIn([$user?->id]),
                ]),
            ],
            'amount' => ['required', 'numeric', 'min:1'],
            'date' => [
                $isCardBillPayment ? 'required' : 'nullable',
                'date',
                'after_or_equal:'.now()->startOfYear()->toDateString(),
                'before_or_equal:'.now()->toDateString(),
            ],
            'payment_method' => [
                'required',
                $isCardBillPayment ? Rule::in(['cash']) : 'in:cash,bank_transfer,card,cheque',
            ],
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
            'company_card_id.required' => 'Select the company card for this bill payment.',
            'payment_method.in' => $this->input('transfer_type') === Transfer::TYPE_CARD_BILL_PAYMENT
                ? 'Credit card bill payment must use Cash payment method.'
                : 'The selected payment method is invalid.',
            'from_user_id.different' => 'The sending user and the receiving user must be different people.',
            'from_user_id.in' => 'You can only transfer your own petty cash.',
            'to_user_id.exists' => 'Select an active staff member with petty cash access to receive the cash.',
            'to_user_id.not_in' => 'You cannot allocate Main Float cash to yourself.',
        ];
    }
}
