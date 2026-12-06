<?php

namespace App\Http\Requests\Quotation;

use App\Models\QuotationTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('quotes.create') || $this->user()?->can('quotes.edit');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(QuotationTemplate::KINDS)],
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }
}
