<?php

namespace App\Http\Requests\Quotation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The builder form as it is now (saved or not), rendered as the quotation PDF for "Preview PDF",
 * "Download PDF" and "Print PDF".
 */
class PreviewQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('quotes.view') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return QuotationBuilderRules::rules() + [
            'quotation_id' => ['nullable', 'integer', 'exists:quotations,id'],
            'lead_id' => ['required_without:quotation_id', 'nullable', 'integer', 'exists:leads,id'],
            'preview_output' => ['nullable', 'in:tax,notax,tech'],
            'download' => ['nullable', 'boolean'],
            'on_screen' => ['nullable', 'boolean'],
            'quote_date' => ['nullable', 'date'],
            'validity_days' => ['nullable', 'integer'],
            'output_type' => ['nullable', 'in:tax,notax,tech'],
            'discount_type' => ['nullable', 'in:amt,pct'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'technical_description' => ['nullable', 'string'],
            'terms_conditions' => ['nullable', 'string'],
        ];
    }
}
