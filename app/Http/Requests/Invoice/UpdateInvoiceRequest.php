<?php

namespace App\Http\Requests\Invoice;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Edit a tax invoice from the project page: dates, client details, line items, discount, VAT and terms.
 * The new total may not drop below what the client has already paid.
 */
class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice && ($this->user()?->can('update', $invoice) ?? false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'client_trn' => ['nullable', 'string', 'max:50'],
            'client_address' => ['nullable', 'string', 'max:300'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['required', 'numeric', 'in:0.05,0'],
            'payment_terms' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:2000'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $invoice = $this->route('invoice');
                $subtotal = collect($this->input('items'))
                    ->sum(fn (array $item) => round((float) $item['quantity'] * (float) $item['unit_price'], 2));
                $taxable = max(0, $subtotal - (float) $this->input('discount_amount', 0));
                $grandTotal = $taxable + round($taxable * (float) $this->input('vat_rate'), 2);
                $paid = (float) $invoice->payments()->sum('amount');

                if ($grandTotal + 0.001 < $paid) {
                    $validator->errors()->add('items', 'The new total (AED '.number_format($grandTotal, 2).') is less than the AED '.number_format($paid, 2).' already paid.');
                }
            },
        ];
    }
}
