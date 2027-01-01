<?php

namespace App\Http\Requests\Quotation;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('quotation')) {
            return $this->user()?->can('quotes.edit') ?? false;
        }

        return $this->user()?->can('quotes.create') ?? false;
    }

    public function rules(): array
    {
        return QuotationBuilderRules::rules() + [
            // needed to create a quotation; the edit form (PUT /quotations/{quotation}) doesn't send it — updates keep the lead
            'lead_id' => [$this->route('quotation') ? 'nullable' : 'required', 'exists:leads,id'],
            'quote_date' => ['nullable', 'date'],
            'validity_days' => ['required', 'integer', 'in:15,30,45,60,90'],
            'output_type' => ['required', 'in:tax,notax,tech'],
            'discount_type' => ['nullable', 'in:amt,pct'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            // VAT as a fraction (0.05 = 5%); the builder's VAT % box defaults to 5
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'technical_description' => ['nullable', 'string', 'max:5000'],
            'terms_conditions' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            // "Submit for Approval" / "Approve & Send" in the builder
            'submit_for_approval' => ['nullable', 'boolean'],
            'share_mode' => ['nullable', 'string', Rule::in(Quotation::SHARE_MODES)],
            'output_mode' => ['nullable', 'string', 'max:40'],
            'recipient' => ['nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            // Attachments card: the full current list (QuotationService::syncAttachments)
            'attachments_sync' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:30'],
            'attachments.*.path' => ['required', 'string', 'max:255'],
            'attachments.*.name' => ['nullable', 'string', 'max:255'],
            'attachments.*.size' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
