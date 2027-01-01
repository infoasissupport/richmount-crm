<?php

namespace App\Http\Requests\Expense;

use App\Models\Expense;
use App\Support\ExpenseCategory;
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
        $category = (string) $this->input('category');

        return [
            // Vehicle Fuel & Vehicle Parking are charged to a vehicle only: any project sent with them is ignored
            'project_id' => ['exclude_if:category,'.ExpenseCategory::Fuel->value.','.ExpenseCategory::Parking->value, 'nullable', 'exists:projects,id'],
            // Vehicle Fuel & Vehicle Parking always require selecting an active vehicle
            'vehicle_id' => [
                'exclude_unless:category,'.ExpenseCategory::Fuel->value.','.ExpenseCategory::Parking->value,
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where('is_active', true),
            ],
            'wages_party' => [
                'exclude_unless:category,'.ExpenseCategory::Wages->value.','.ExpenseCategory::Travelling->value,
                ($category === ExpenseCategory::Wages->value && $this->canUseVendorList())
                    ? 'required_without:vendor_id'
                    : 'required',
                'nullable',
                'string',
                'max:150',
            ],
            'travel_mode' => [
                'exclude_unless:category,'.ExpenseCategory::Travelling->value,
                'required',
                'string',
                Rule::in(array_keys(Expense::TRAVEL_MODES)),
            ],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'category' => ['required', 'string', Rule::enum(ExpenseCategory::class)],
            // Accounts pick the vendor from the vendor list, or add a new one; other users type it in
            'vendor_id' => [
                Rule::prohibitedIf(fn () => ! $this->canUseVendorList() || $this->boolean('create_vendor')),
                'nullable',
                'integer',
                Rule::exists('vendors', 'id'),
            ],
            'create_vendor' => [Rule::prohibitedIf(fn () => ! $this->canUseVendorList()), 'nullable', 'boolean'],
            'vendor_name' => [
                'nullable',
                'string',
                'max:150',
                Rule::when($this->boolean('create_vendor'), ['required', Rule::unique('vendors', 'name')]),
                // a credit bill is owed to someone: typed in, or picked from the vendor list
                Rule::when($this->input('type') === Expense::TYPE_CREDIT_BILL && ! $this->filled('vendor_id'), ['required']),
            ],
            'vendor_trn' => ['nullable', 'string', 'max:50'],
            'vendor_address' => ['nullable', 'string', 'max:500'],
            'bill_number' => ['nullable', 'string', 'max:100'],
            'lpo_number' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'job_reference' => ['nullable', 'string', 'max:100'],
            'date' => [
                'nullable',
                'date',
                'after_or_equal:'.now()->startOfYear()->toDateString(),
                'before_or_equal:'.now()->toDateString(),
            ],
            'type' => ['required', Rule::in(array_keys(Expense::PAYMENT_TYPES))],
            'payment_due_date' => [
                'exclude_unless:type,'.Expense::TYPE_CREDIT_BILL,
                'nullable',
                'date',
                Rule::when($this->filled('date'), ['after_or_equal:date']),
            ],
            'company_card_id' => ['exclude_unless:type,card', 'required', Rule::exists('company_cards', 'id')->where('is_active', true)],
            'subtotal' => ['required_without_all:items,grand_total', 'nullable', 'numeric', 'min:0.01'],
            'grand_total' => ['required_without_all:items,subtotal', 'nullable', 'numeric', 'min:0.01'],
            // invoice lines; gross / VAT / amount are calculated server-side
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.description' => ['required_with:items.*.rate', 'nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:999999'],
            'items.*.rate' => ['required_with:items.*.description', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'vat_rate' => ['nullable', 'numeric', 'in:0.05,0'],
            'receipt' => ['required', 'file', 'max:20480'],
            'ocr_data' => ['nullable', 'string', 'max:20000'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $isParking = $this->input('category') === ExpenseCategory::Parking->value;
        $isTravelling = $this->input('category') === ExpenseCategory::Travelling->value;

        return [
            'receipt.required' => 'Attach the receipt or bill for this expense.',
            'vehicle_id.required' => $isParking
                ? 'Select the vehicle for this parking expense.'
                : 'Select the vehicle for this fuel expense.',
            'company_card_id.required' => 'Select the company card used for this expense.',
            'wages_party.required' => $isTravelling
                ? 'Enter the party name for this travelling expense.'
                : 'Enter the party name for these wages.',
            'wages_party.required_without' => 'Select a party from Zoho or enter the party name for these wages.',
            'travel_mode.required' => 'Select the travel mode (Air, Metro, Taxi, or Others).',
            'travel_mode.in' => 'Travel mode must be Air, Metro, Taxi, or Others.',
            'vendor_name.required' => $this->boolean('create_vendor') ? "Enter the new vendor's name." : 'Enter the vendor this credit bill is owed to.',
            'payment_due_date.after_or_equal' => 'The payment due date cannot be before the invoice date.',
            'vendor_name.unique' => 'This vendor is already in the vendor list. Select it from the list instead.',
            'date.after_or_equal' => 'Invoice date must be within the current year ('.now()->year.').',
            'date.before_or_equal' => 'Invoice date cannot be a future date.',
            'vendor_id.prohibited' => 'Only Accounts can link an expense to the vendor list.',
            'create_vendor.prohibited' => 'Only Accounts can add vendors to the vendor list.',
        ];
    }

    /**
     * Expense approvers (Accounts) work with the vendor list; everyone else types the vendor in.
     */
    protected function canUseVendorList(): bool
    {
        return (bool) $this->user()?->can('expenses.approve');
    }
}
