<?php

namespace App\Http\Requests\PurchaseOrder;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('projects.edit') ?? false;
    }

    /**
     * The vendor is picked from the vendor list (its name and TRN are copied onto the PO),
     * or added to the list here with create_vendor.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $creatingVendor = $this->boolean('create_vendor');

        return [
            'vendor_id' => [Rule::requiredIf(! $creatingVendor), Rule::prohibitedIf($creatingVendor), 'nullable', 'integer', Rule::exists('vendors', 'id')],
            'create_vendor' => ['nullable', 'boolean'],
            'vendor_name' => [
                Rule::excludeIf(! $creatingVendor),
                'required',
                'string',
                'max:150',
                Rule::unique('vendors', 'name'),
            ],
            'vendor_trn' => ['nullable', 'string', 'max:50'],
            'vendor_contact' => ['nullable', 'string', 'max:100'],
            'po_date' => ['nullable', 'date'],
            'delivery_date' => ['nullable', 'date'],
            'vat_rate' => ['nullable', 'numeric', 'in:0.05,0'],
            'terms' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vendor_id.required' => 'Select the vendor from the vendor list, or add a new vendor.',
            'vendor_name.required' => "Enter the new vendor's name.",
            'vendor_name.unique' => 'This vendor is already in the vendor list. Select it from the list instead.',
        ];
    }
}
