<?php

namespace App\Http\Requests\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('expenses.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'project_id' => ['nullable', 'exists:projects,id'],
            'vehicle_id' => [
                'exclude_unless:category,fuel',
                'required',
                Rule::exists('vehicles', 'id')->where('is_active', true),
            ],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'category' => ['required', 'string', 'in:materials,transport,labor,meals,tools,fuel,permits,miscellaneous'],
            'vendor_name' => ['nullable', 'string', 'max:150'],
            'vendor_trn' => ['nullable', 'string', 'max:50'],
            'vendor_address' => ['nullable', 'string', 'max:500'],
            'bill_number' => ['nullable', 'string', 'max:100'],
            'lpo_number' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'job_reference' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date'],
            'type' => ['required', 'in:cash,card'],
            'company_card_id' => ['exclude_unless:type,card', 'nullable', Rule::exists('company_cards', 'id')->where('is_active', true)],
            'subtotal' => ['required_without:items', 'nullable', 'numeric', 'min:0.01'],
            // invoice lines; gross / VAT / amount are calculated server-side
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.description' => ['required_with:items.*.rate', 'nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:999999'],
            'items.*.rate' => ['required_with:items.*.description', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'vat_rate' => ['nullable', 'numeric', 'in:0.05,0'],
            'receipt' => ['nullable', 'file', 'max:20480'],
            'ocr_data' => ['nullable', 'string', 'max:20000'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
