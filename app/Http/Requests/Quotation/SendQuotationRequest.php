<?php

namespace App\Http\Requests\Quotation;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('send', $this->route('quotation'));
    }

    /**
     * The Send Quotation popup: how it was shared (Mode of Share), the optional recipient email and message.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'share_mode' => ['nullable', 'string', Rule::in(Quotation::SHARE_MODES)],
            'output_mode' => ['nullable', 'string', 'max:40'],
            'recipient' => ['nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'share_mode.in' => 'Please choose how the quotation was shared.',
            'recipient.email' => 'Please enter a valid email address, or leave it empty.',
        ];
    }
}
