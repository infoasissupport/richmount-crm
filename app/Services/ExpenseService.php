<?php

namespace App\Services;

use App\Jobs\SyncExpenseToZohoJob;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    /**
     * Create new expense.
     */
    public function createExpense(array $data, User $author): Expense
    {
        $expense = DB::transaction(function () use ($data, $author) {
            $vatRate = (float) ($data['vat_rate'] ?? 0.05);
            $lines = $this->buildLineItems($data['items'] ?? [], $vatRate);

            if ($lines) {
                // invoice lines are the source of truth for the totals
                [$subtotal, $vatAmount, $grandTotal] = $this->sumLineItems($lines);
            } else {
                $subtotal = $this->requirePositiveSubtotal($data);
                $vatAmount = (float) ($data['vat_amount'] ?? round($subtotal * $vatRate, 2));
                $grandTotal = (float) ($data['grand_total'] ?? ($subtotal + $vatAmount));
            }

            $isAccountant = $author->isSuperAdmin() || $author->isAccountant();
            $status = $isAccountant && ($data['auto_approve'] ?? false) ? 'approved' : 'pending';

            $expense = Expense::create([
                'expense_number' => Expense::nextExpenseNumber(),
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? $author->branch_id,
                'user_id' => $data['user_id'] ?? $author->id,
                'category' => $data['category'] ?? 'materials',
                'vendor_name' => $data['vendor_name'] ?? null,
                'vendor_trn' => $data['vendor_trn'] ?? null,
                'vendor_address' => $data['vendor_address'] ?? null,
                'bill_number' => $data['bill_number'] ?? null,
                'lpo_number' => $data['lpo_number'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'job_reference' => $data['job_reference'] ?? null,
                'date' => $data['date'] ?? now()->toDateString(),
                'type' => $data['type'] ?? 'cash',
                'company_card_id' => ($data['type'] ?? 'cash') === 'card' ? ($data['company_card_id'] ?? null) : null,
                'subtotal' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'grand_total' => $grandTotal,
                'receipt_file' => $data['receipt_file'] ?? null,
                'ocr_data' => $data['ocr_data'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => $status,
                'approved_by_id' => $status === 'approved' ? $author->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
            ]);

            $expense->items()->createMany($lines);

            // If auto-approved and paid via cash, decrement user's cash balance
            if ($status === 'approved' && $expense->type === 'cash') {
                $user = User::find($expense->user_id);
                if ($user) {
                    $user->decrement('cash_balance', $expense->grand_total);
                }
            }

            if ($expense->project) {
                $expense->project->activities()->create([
                    'user_id' => $author->id,
                    'kind' => 'expense',
                    'text' => "Expense {$expense->expense_number} recorded for {$expense->grand_total} AED ({$expense->category})",
                ]);
            }

            AuditService::log('created', $expense, "Recorded expense {$expense->expense_number} for AED {$expense->grand_total}");

            return $expense;
        });

        if (! empty($expense->vendor_name)) {
            ZohoService::syncVendorIfConnected($expense->vendor_name, $expense->id);
        }

        if ($expense->status === 'approved') {
            ZohoService::dispatchEntitySync(SyncExpenseToZohoJob::class, $expense);
        }

        return $expense;
    }

    /**
     * Turn submitted invoice lines into stored rows: blank rows are dropped,
     * gross = qty × rate, VAT = gross × the expense VAT rate, amount = gross + VAT.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function buildLineItems(array $items, float $vatRate): array
    {
        $lines = [];

        foreach (array_values($items) as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            $rate = (float) ($item['rate'] ?? 0);
            if ($description === '' && $rate <= 0) {
                continue;
            }

            $quantity = (float) ($item['quantity'] ?? 1) ?: 1.0;
            $gross = round($quantity * $rate, 2);
            $vat = round($gross * $vatRate, 2);

            $lines[] = [
                'description' => $description !== '' ? $description : 'Item',
                'quantity' => $quantity,
                'rate' => $rate,
                'gross' => $gross,
                'vat_amount' => $vat,
                'amount' => $gross + $vat,
                'sort_order' => count($lines),
            ];
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{0: float, 1: float, 2: float} subtotal, VAT, grand total
     */
    protected function sumLineItems(array $lines): array
    {
        $subtotal = round(array_sum(array_column($lines, 'gross')), 2);
        $vat = round(array_sum(array_column($lines, 'vat_amount')), 2);

        if ($subtotal <= 0) {
            throw ValidationException::withMessages(['items' => 'The line items must add up to more than AED 0.00.']);
        }

        return [$subtotal, $vat, round($subtotal + $vat, 2)];
    }

    protected function requirePositiveSubtotal(array $data): float
    {
        $subtotal = (float) ($data['subtotal'] ?? 0);
        if ($subtotal <= 0) {
            throw ValidationException::withMessages(['subtotal' => 'Enter the amount or add at least one line item.']);
        }

        return $subtotal;
    }

    /**
     * Update a pending expense. Totals are recalculated from the new subtotal.
     */
    public function updateExpense(Expense $expense, array $data, User $editor): Expense
    {
        $expense = DB::transaction(function () use ($expense, $data, $editor) {
            $vatRate = (float) ($data['vat_rate'] ?? $expense->vat_rate ?? 0.05);
            $lines = $this->buildLineItems($data['items'] ?? [], $vatRate);

            if ($lines) {
                [$subtotal, $vatAmount, $grandTotal] = $this->sumLineItems($lines);
            } else {
                $subtotal = $this->requirePositiveSubtotal($data);
                $vatAmount = round($subtotal * $vatRate, 2);
                $grandTotal = $subtotal + $vatAmount;
            }
            $type = $data['type'] ?? $expense->type;

            $expense->update([
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'category' => $data['category'],
                'vendor_name' => $data['vendor_name'] ?? null,
                'vendor_trn' => $data['vendor_trn'] ?? null,
                'vendor_address' => $data['vendor_address'] ?? null,
                'bill_number' => $data['bill_number'] ?? null,
                'lpo_number' => $data['lpo_number'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'job_reference' => $data['job_reference'] ?? null,
                'date' => $data['date'] ?? $expense->date,
                'type' => $type,
                'company_card_id' => $type === 'card' ? ($data['company_card_id'] ?? null) : null,
                'subtotal' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'grand_total' => $grandTotal,
                'receipt_file' => $data['receipt_file'] ?? $expense->receipt_file,
                'ocr_data' => $data['ocr_data'] ?? $expense->ocr_data,
                'description' => $data['description'] ?? null,
            ]);

            // the form always sends the full set of lines, so replace them
            $expense->items()->delete();
            $expense->items()->createMany($lines);

            AuditService::log('updated', $expense, "Edited expense {$expense->expense_number} (AED {$expense->grand_total}) by {$editor->name}");

            return $expense;
        });

        if (! empty($expense->vendor_name)) {
            ZohoService::syncVendorIfConnected($expense->vendor_name, $expense->id);
        }

        return $expense;
    }

    /**
     * Approve expense (by Accountant/Admin).
     */
    public function approveExpense(Expense $expense, User $approver): Expense
    {
        $expense = DB::transaction(function () use ($expense, $approver) {
            $expense->update([
                'status' => 'approved',
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            // Deduct from engineer's cash balance if it was a cash expense
            if ($expense->type === 'cash') {
                $user = User::find($expense->user_id);
                if ($user) {
                    $user->decrement('cash_balance', $expense->grand_total);
                }
            }

            if ($expense->project) {
                $expense->project->activities()->create([
                    'user_id' => $approver->id,
                    'kind' => 'expense_approved',
                    'text' => "Expense {$expense->expense_number} approved by Accountant ({$expense->grand_total} AED)",
                ]);
            }

            AuditService::log('approved', $expense, "Approved expense {$expense->expense_number} of AED {$expense->grand_total}");

            return $expense;
        });

        ZohoService::dispatchEntitySync(SyncExpenseToZohoJob::class, $expense);

        return $expense;
    }

    /**
     * Reject expense with reason.
     */
    public function rejectExpense(Expense $expense, string $reason, User $approver): Expense
    {
        return DB::transaction(function () use ($expense, $reason, $approver) {
            $expense->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
            ]);

            AuditService::log('rejected', $expense, "Rejected expense {$expense->expense_number}: {$reason}");

            return $expense;
        });
    }

    /**
     * Attach the scanned physical bill, replacing any earlier scan.
     */
    public function attachPhysicalBill(Expense $expense, UploadedFile $file): Expense
    {
        $previousFile = $expense->physical_bill_file;

        $expense->update([
            'physical_bill_file' => $file->store('physical-bills', 'public'),
        ]);

        if ($previousFile) {
            Storage::disk('public')->delete($previousFile);
        }

        AuditService::log('updated', $expense, "Attached physical bill to expense {$expense->expense_number}");

        return $expense;
    }

    /**
     * Confirm that Accounts has checked the bill after approval or rejection.
     */
    public function verifyExpense(Expense $expense, User $verifier): Expense
    {
        $expense->update([
            'verified_by_id' => $verifier->id,
            'verified_at' => now(),
        ]);

        AuditService::log('verified', $expense, "Confirmed and verified bill for expense {$expense->expense_number}");

        return $expense;
    }
}
