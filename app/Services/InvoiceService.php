<?php

namespace App\Services;

use App\Jobs\SyncInvoiceToZohoJob;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    /**
     * Create progress or final tax invoice.
     */
    public function createInvoice(Project $project, array $data, User $author): Invoice
    {
        $invoice = DB::transaction(function () use ($project, $data, $author) {
            $isFinal = (bool) ($data['is_final'] ?? false);

            $invoice = Invoice::create([
                'invoice_number' => Invoice::nextInvoiceNumber(),
                'project_id' => $project->id,
                'quotation_id' => $project->quotation_id,
                'branch_id' => $project->branch_id,
                'created_by_id' => $author->id,
                'client_name' => $project->client_name,
                'client_trn' => $data['client_trn'] ?? null,
                'client_address' => $data['client_address'] ?? null,
                'client_po_number' => $project->client_po_number,
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? now()->addDays(30)->toDateString(),
                'is_final' => $isFinal,
                'discount_amount' => $data['discount_amount'] ?? 0.00,
                'vat_rate' => $data['vat_rate'] ?? 0.05,
                'status' => 'sent',
                'payment_terms' => $data['payment_terms'] ?? 'Payment within 30 days of invoice date via bank transfer.',
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $index => $item) {
                    $qty = (float) ($item['quantity'] ?? 1);
                    $price = (float) ($item['unit_price'] ?? 0);
                    $invoice->lineItems()->create([
                        'sort_order' => $index + 1,
                        'description' => $item['description'],
                        'quantity' => $qty,
                        'unit' => $item['unit'] ?? 'nos',
                        'unit_price' => $price,
                        'total_amount' => round($qty * $price, 2),
                    ]);
                }
            } else {
                // Default line item if none provided
                $invoice->lineItems()->create([
                    'sort_order' => 1,
                    'description' => $isFinal ? "Final Settlement - {$project->name}" : "Progress Milestone Claim - {$project->name}",
                    'quantity' => 1,
                    'unit' => 'lump sum',
                    'unit_price' => $data['amount'] ?? $project->contract_value,
                    'total_amount' => $data['amount'] ?? $project->contract_value,
                ]);
            }

            $invoice->recalculateTotals();

            // Update project status if final invoice
            if ($isFinal && $project->status === 'completed') {
                $project->update(['status' => 'invoicepending']);
            }

            $project->activities()->create([
                'user_id' => $author->id,
                'kind' => 'invoiced',
                'text' => "Tax Invoice {$invoice->invoice_number} raised for {$invoice->grand_total} AED (".($isFinal ? 'Final' : 'Progress').')',
            ]);

            AuditService::log('created', $invoice, "Created Tax Invoice {$invoice->invoice_number} on project {$project->project_number}");

            return $invoice;
        });

        ZohoService::dispatchEntitySync(SyncInvoiceToZohoJob::class, $invoice);

        return $invoice;
    }

    /**
     * Edit an invoice: header fields and the full list of line items, then recalculate totals, balance and
     * status against the payments already recorded. The Zoho Books copy is not changed (sync only creates invoices).
     *
     * @param  array{invoice_date: string, due_date: string, client_trn?: ?string, client_address?: ?string, discount_amount?: ?float, vat_rate: float, payment_terms?: ?string, notes?: ?string, items: list<array{description: string, quantity: float, unit?: ?string, unit_price: float}>}  $data
     */
    public function updateInvoice(Invoice $invoice, array $data, User $editor): Invoice
    {
        DB::transaction(function () use ($invoice, $data, $editor) {
            $invoice->update([
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'client_trn' => $data['client_trn'] ?? null,
                'client_address' => $data['client_address'] ?? null,
                'discount_amount' => $data['discount_amount'] ?? 0,
                'vat_rate' => $data['vat_rate'],
                'payment_terms' => $data['payment_terms'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->lineItems()->delete();
            foreach (array_values($data['items']) as $index => $item) {
                $qty = (float) $item['quantity'];
                $price = (float) $item['unit_price'];
                $invoice->lineItems()->create([
                    'sort_order' => $index + 1,
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit' => ($item['unit'] ?? null) ?: 'nos',
                    'unit_price' => $price,
                    'total_amount' => round($qty * $price, 2),
                ]);
            }

            $invoice->recalculateTotals();

            $invoice->project?->activities()->create([
                'user_id' => $editor->id,
                'kind' => 'invoiced',
                'text' => "Tax Invoice {$invoice->invoice_number} edited (total {$invoice->grand_total} AED)",
            ]);

            AuditService::log('updated', $invoice, "Edited Tax Invoice {$invoice->invoice_number}");
        });

        return $invoice->fresh(['lineItems']);
    }

    /**
     * The invoice as it would look with the Edit Tax Invoice form's values, for the PDF preview. Nothing is saved:
     * the attributes, line items and totals are set on the in-memory model only.
     *
     * @param  array{invoice_date: string, due_date: string, client_trn?: ?string, client_address?: ?string, discount_amount?: ?string, vat_rate: string, payment_terms?: ?string, notes?: ?string, items: array<int, array{description: string, quantity: string, unit?: ?string, unit_price: string}>}  $data
     */
    public function previewInvoice(Invoice $invoice, array $data): Invoice
    {
        $invoice->load(['project.branch', 'project.lead', 'project.quotation', 'quotation', 'payments', 'createdBy']);

        $items = collect(array_values($data['items']))->map(function (array $item, int $index): InvoiceItem {
            $qty = (float) $item['quantity'];
            $price = (float) $item['unit_price'];

            return new InvoiceItem([
                'sort_order' => $index + 1,
                'description' => $item['description'],
                'quantity' => $qty,
                'unit' => ($item['unit'] ?? null) ?: 'nos',
                'unit_price' => $price,
                'total_amount' => round($qty * $price, 2),
            ]);
        });

        $subtotal = (float) $items->sum('total_amount');
        $discount = (float) ($data['discount_amount'] ?? 0);
        $taxable = max(0, $subtotal - $discount);
        $vatAmount = round($taxable * (float) $data['vat_rate'], 2);
        $grandTotal = $taxable + $vatAmount;
        $paid = (float) $invoice->payments->sum('amount');

        $invoice->fill([
            'invoice_date' => $data['invoice_date'],
            'due_date' => $data['due_date'],
            'client_trn' => $data['client_trn'] ?? null,
            'client_address' => $data['client_address'] ?? null,
            'discount_amount' => $discount,
            'vat_rate' => $data['vat_rate'],
            'payment_terms' => $data['payment_terms'] ?? null,
            'notes' => $data['notes'] ?? null,
            'subtotal' => $subtotal,
            'taxable_amount' => $taxable,
            'vat_amount' => $vatAmount,
            'grand_total' => $grandTotal,
            'paid_amount' => $paid,
            'balance_due' => max(0, $grandTotal - $paid),
        ]);

        return $invoice->setRelation('lineItems', $items);
    }

    /**
     * Record client payment against invoice.
     */
    public function recordPayment(Invoice $invoice, array $data, User $author): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $data, $author) {
            $payment = $invoice->payments()->create([
                'recorded_by_id' => $author->id,
                'payment_reference' => $data['payment_reference'] ?? ('PAY-'.strtoupper(substr(uniqid(), -6))),
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'bank_reference' => $data['bank_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->recalculateTotals();

            // If project was invoicepending and final invoice is now paid, close project
            $project = $invoice->project;
            if ($invoice->is_final && $invoice->status === 'paid' && in_array($project->status, ['completed', 'invoicepending'])) {
                $project->update([
                    'status' => 'closed',
                    'closed_at' => now(),
                ]);

                $project->activities()->create([
                    'user_id' => $author->id,
                    'kind' => 'closed',
                    'text' => "Final invoice {$invoice->invoice_number} fully settled. Project officially closed.",
                ]);
            }

            $project->activities()->create([
                'user_id' => $author->id,
                'kind' => 'payment',
                'text' => "Payment of {$payment->amount} AED received for Invoice {$invoice->invoice_number}",
            ]);

            AuditService::log('payment_received', $invoice, "Recorded payment {$payment->amount} AED for invoice {$invoice->invoice_number}");

            return $payment;
        });
    }
}
