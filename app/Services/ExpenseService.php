<?php

namespace App\Services;

use App\Jobs\SyncExpenseToZohoJob;
use App\Models\Expense;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\ExpenseRejectedNotification;
use App\Notifications\ExpenseSubmittedNotification;
use App\Support\ExpenseCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    /**
     * Expense bill cards shown per page in each Expense Bills tab.
     */
    public const BILL_CARDS_PER_PAGE = 3;

    /**
     * Rows per page in the Expense History table.
     */
    public const HISTORY_ROWS_PER_PAGE = 15;

    /**
     * Values the Expense History filter accepts.
     */
    public const HISTORY_TABS = ['all', 'pending', 'approved', 'rejected', 'void', 'cash', 'card', Expense::TYPE_CREDIT_BILL];

    /**
     * Status choices for the Expense Bills filter, keyed by the bill_status query value.
     *
     * @var array<string, string>
     */
    public const BILL_STATUS_FILTERS = [
        'all' => 'All Statuses',
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    /**
     * The Expense History table: expenses the user can see, filtered by tab, branch, search and date period, newest first.
     *
     * @param  array{tab?: ?string, branch_id?: mixed, search?: ?string, period?: ?string, expense_sort?: ?string}  $filters
     */
    public function expenseHistory(User $user, array $filters = []): LengthAwarePaginator
    {
        $tab = $filters['tab'] ?? 'all';
        $search = trim((string) ($filters['search'] ?? ''));
        $periodStart = match ($filters['period'] ?? 'all') {
            'month' => now()->startOfMonth(),
            '7' => now()->subDays(7)->startOfDay(),
            '30' => now()->subDays(30)->startOfDay(),
            'year' => now()->startOfYear(),
            default => null,
        };

        $dateDirection = ($filters['expense_sort'] ?? null) === 'asc' ? 'asc' : 'desc';

        return Expense::accessibleBy($user)
            ->with(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy'])
            ->when(array_key_exists((string) $tab, Expense::PAYMENT_TYPES), fn ($q) => $q->where('type', $tab))
            ->when(in_array($tab, ['pending', 'approved', 'rejected', 'void'], true), fn ($q) => $q->where('status', $tab))
            ->when(filled($filters['branch_id'] ?? null), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when($periodStart, fn ($q) => $q->whereDate('date', '>=', $periodStart->toDateString()))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.$search.'%';
                $q->where(function ($sq) use ($term) {
                    $sq->where('expense_number', 'like', $term)
                        ->orWhere('vendor_name', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->orderBy('date', $dateDirection)
            ->orderBy('id', $dateDirection)
            ->paginate(self::HISTORY_ROWS_PER_PAGE)
            ->withQueryString()
            ->fragment('expensesTable');
    }

    /**
     * The three Expense Bills stages Accounts works through: pending approval → awaiting confirmation → confirmed.
     *
     * @return array{pending: Builder, awaiting: Builder, confirmed: Builder}
     */
    public function billQueueQueries(): array
    {
        $relations = ['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy', 'verifiedBy'];

        return [
            'pending' => Expense::with($relations)
                ->where('status', 'pending')
                ->latest('date'),
            // approved bills waiting for Accounts to confirm, and the most recently confirmed ones
            'awaiting' => Expense::with($relations)
                ->awaitingVerification()
                ->latest('approved_at'),
            'confirmed' => Expense::with($relations)
                ->verified()
                ->latest('verified_at'),
        ];
    }

    /**
     * The Expense Bills tabs as pages, each on its own page parameter, jumping back to the section.
     * A search narrows all three tabs by expense number, vendor, bill number or the engineer's name,
     * and a status (pending, approved or rejected) narrows them to that status.
     *
     * @return array{pendingExpenses: LengthAwarePaginator, awaitingVerificationExpenses: LengthAwarePaginator, verifiedExpenses: LengthAwarePaginator}
     */
    public function paginatedBillQueues(?string $search = null, ?string $status = null): array
    {
        $queries = $this->billQueueQueries();
        $search = trim((string) $search);
        $status = $status !== 'all' && array_key_exists((string) $status, self::BILL_STATUS_FILTERS) ? $status : null;
        $page = fn (Builder $query, string $pageName) => $query
            ->when($search !== '', function (Builder $q) use ($search) {
                $term = '%'.$search.'%';
                $q->where(fn (Builder $sq) => $sq->where('expense_number', 'like', $term)
                    ->orWhere('vendor_name', 'like', $term)
                    ->orWhere('bill_number', 'like', $term)
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', $term)));
            })
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->paginate(self::BILL_CARDS_PER_PAGE, ['*'], $pageName)
            ->withQueryString()
            ->fragment('pendingExpensesTable');

        return [
            'pendingExpenses' => $page($queries['pending'], 'pending_page'),
            'awaitingVerificationExpenses' => $page($queries['awaiting'], 'awaiting_page'),
            'verifiedExpenses' => $page($queries['confirmed'], 'confirmed_page'),
        ];
    }

    /**
     * Vendor-list entries Accounts can pick in the expense form (empty for everyone else).
     * Automatically pulls active Zoho Books vendors when Zoho is connected.
     *
     * @return Collection<int, Vendor>
     */
    public function vendorOptionsFor(User $user, bool $forceZohoSync = false): Collection
    {
        if (! $user->can('expenses.approve')) {
            return new Collection;
        }

        $this->pullZohoVendorsSafely($forceZohoSync);

        return Vendor::orderBy('name')->get(['id', 'name', 'trn', 'address', 'zoho_contact_id']);
    }

    /**
     * Vendor-list entries for Project Purchase Orders.
     *
     * @return Collection<int, Vendor>
     */
    public function poVendorOptionsFor(User $user): Collection
    {
        if (! $user->can('projects.edit')) {
            return new Collection;
        }

        $this->pullZohoVendorsSafely();

        return Vendor::orderBy('name')->get(['id', 'name', 'trn', 'zoho_contact_id']);
    }

    /**
     * Pull vendors from Zoho Books when live-connected without interrupting the page on transient API errors.
     */
    public function pullZohoVendorsSafely(bool $force = false): void
    {
        try {
            $zoho = app(ZohoService::class);
            if ($zoho->isConnected() && ! $zoho->isMockMode()) {
                $zoho->pullVendorsFromZoho($force);
            }
        } catch (\Throwable $e) {
            Log::warning('Zoho vendor list sync skipped: '.$e->getMessage());
        }
    }

    /**
     * The vendor columns for a new or edited expense.
     * Accounts either link a vendor-list entry (its name, TRN and address are copied and cannot be changed
     * on the expense), add a new vendor to the list, or leave the typed vendor unlinked.
     * Anyone else's edit keeps an existing link untouched.
     *
     * @param  array<string, mixed>  $data
     * @return array{vendor_id: ?int, vendor_name: ?string, vendor_trn: ?string, vendor_address: ?string}
     */
    private function vendorFields(array $data, User $user, ?Expense $expense = null): array
    {
        $vendor = null;

        if ($user->can('expenses.approve')) {
            if (! empty($data['vendor_id'])) {
                $vendor = Vendor::findOrFail($data['vendor_id']);
            } elseif (! empty($data['create_vendor'])) {
                $vendor = Vendor::create([
                    'name' => trim((string) $data['vendor_name']),
                    'trn' => $data['vendor_trn'] ?? null,
                    'address' => $data['vendor_address'] ?? null,
                    'created_by_id' => $user->id,
                ]);
            }
        } elseif ($expense?->vendor_id) {
            $vendor = $expense->vendor;
        }

        if ($vendor) {
            return [
                'vendor_id' => $vendor->id,
                'vendor_name' => $vendor->name,
                'vendor_trn' => $vendor->trn,
                'vendor_address' => $vendor->address,
            ];
        }

        return [
            'vendor_id' => null,
            'vendor_name' => $data['vendor_name'] ?? null,
            'vendor_trn' => $data['vendor_trn'] ?? null,
            'vendor_address' => $data['vendor_address'] ?? null,
        ];
    }

    /**
     * Create new expense.
     */
    public function createExpense(array $data, User $author): Expense
    {
        $expense = DB::transaction(function () use ($data, $author) {
            $vatRate = (float) ($data['vat_rate'] ?? 0.05);
            $lines = $this->buildLineItems($data['items'] ?? [], $vatRate);
            [$subtotal, $vatAmount, $grandTotal] = $this->resolveExpenseTotals($data, $vatRate, $lines);

            $autoApprove = $author->isSuperAdmin() || $author->isAccountant() || $author->can('expenses.approve');
            $status = $autoApprove && ($data['auto_approve'] ?? true) ? 'approved' : 'pending';

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : $author->branch_id;
            $vendorFields = $this->vendorFields($data, $author);
            $category = $data['category'] ?? ExpenseCategory::Purchase->value;
            $wagesParty = $data['wages_party'] ?? null;
            if ($category === ExpenseCategory::Wages->value && empty($wagesParty) && ! empty($vendorFields['vendor_name'])) {
                $wagesParty = $vendorFields['vendor_name'];
            }

            $expense = Expense::create([
                'expense_number' => Expense::nextExpenseNumber($branchId),
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'branch_id' => $branchId,
                'user_id' => $data['user_id'] ?? $author->id,
                'category' => $category,
                'wages_party' => $wagesParty,
                'travel_mode' => $category === ExpenseCategory::Travelling->value ? ($data['travel_mode'] ?? null) : null,
                ...$vendorFields,
                'bill_number' => $data['bill_number'] ?? null,
                'lpo_number' => $data['lpo_number'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'job_reference' => $data['job_reference'] ?? null,
                'date' => $data['date'] ?? now()->toDateString(),
                'type' => $data['type'] ?? 'cash',
                'company_card_id' => ($data['type'] ?? 'cash') === 'card' ? ($data['company_card_id'] ?? null) : null,
                'payment_due_date' => ($data['type'] ?? 'cash') === Expense::TYPE_CREDIT_BILL ? ($data['payment_due_date'] ?? null) : null,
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
                'verified_by_id' => $status === 'approved' ? $author->id : null,
                'verified_at' => $status === 'approved' ? now() : null,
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
            ZohoService::syncVendorIfConnected($expense->vendor_name, $expense->id, [
                'vendor_id' => $expense->vendor_id,
                'trn' => $expense->vendor_trn,
                'address' => $expense->vendor_address,
            ]);
        }

        if ($expense->status === 'approved') {
            ZohoService::dispatchEntitySync(SyncExpenseToZohoJob::class, $expense);
        } elseif ($expense->status === 'pending') {
            $this->notifyAccountantsOnSubmission($expense, $author);
        }

        return $expense;
    }

    /**
     * Notify active accountant users when a pending expense is submitted for approval.
     */
    protected function notifyAccountantsOnSubmission(Expense $expense, User $author, bool $resubmitted = false): void
    {
        $expense->loadMissing('project');

        User::where('is_active', true)
            ->where(function ($q) {
                $q->where('role_name', 'accountant')
                    ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'accountant'));
            })
            ->where('id', '!=', $author->id)
            ->get()
            ->unique('id')
            ->each(fn (User $accountant) => $accountant->notify(new ExpenseSubmittedNotification($expense, $author, $resubmitted)));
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

    /**
     * Resolve subtotal, VAT amount, and grand total from line items, VAT-inclusive grand total, or pre-VAT subtotal.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{0: float, 1: float, 2: float}
     */
    protected function resolveExpenseTotals(array $data, float $vatRate, array $lines): array
    {
        if ($lines) {
            return $this->sumLineItems($lines);
        }

        if (isset($data['grand_total']) && (float) $data['grand_total'] > 0 && empty($data['subtotal'])) {
            $grandTotal = round((float) $data['grand_total'], 2);
            $subtotal = $vatRate > 0 ? round($grandTotal / (1 + $vatRate), 2) : $grandTotal;
            $vatAmount = round($grandTotal - $subtotal, 2);

            return [$subtotal, $vatAmount, $grandTotal];
        }

        $subtotal = $this->requirePositiveSubtotal($data);
        $vatAmount = isset($data['vat_amount']) ? (float) $data['vat_amount'] : round($subtotal * $vatRate, 2);
        $grandTotal = isset($data['grand_total']) ? (float) $data['grand_total'] : round($subtotal + $vatAmount, 2);

        return [$subtotal, $vatAmount, $grandTotal];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function requirePositiveSubtotal(array $data): float
    {
        $subtotal = (float) ($data['subtotal'] ?? 0);
        if ($subtotal <= 0) {
            throw ValidationException::withMessages(['subtotal' => 'Enter the amount or add at least one line item.']);
        }

        return $subtotal;
    }

    /**
     * Update a pending or rejected expense (resubmitting rejected ones back to pending).
     * Totals are recalculated from the new amount or line items.
     */
    public function updateExpense(Expense $expense, array $data, User $editor): Expense
    {
        $wasRejected = $expense->status === 'rejected';

        $expense = DB::transaction(function () use ($expense, $data, $editor, $wasRejected) {
            $vatRate = (float) ($data['vat_rate'] ?? $expense->vat_rate ?? 0.05);
            $lines = $this->buildLineItems($data['items'] ?? [], $vatRate);
            [$subtotal, $vatAmount, $grandTotal] = $this->resolveExpenseTotals($data, $vatRate, $lines);
            $type = $data['type'] ?? $expense->type;

            $vendorFields = $this->vendorFields($data, $editor, $expense);
            $wagesParty = $data['wages_party'] ?? null;
            if ($data['category'] === ExpenseCategory::Wages->value && empty($wagesParty) && ! empty($vendorFields['vendor_name'])) {
                $wagesParty = $vendorFields['vendor_name'];
            }

            $expense->update([
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'category' => $data['category'],
                'wages_party' => $wagesParty,
                'travel_mode' => $data['category'] === ExpenseCategory::Travelling->value ? ($data['travel_mode'] ?? null) : null,
                ...$vendorFields,
                'bill_number' => $data['bill_number'] ?? null,
                'lpo_number' => $data['lpo_number'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'job_reference' => $data['job_reference'] ?? null,
                'date' => $data['date'] ?? $expense->date,
                'type' => $type,
                'company_card_id' => $type === 'card' ? ($data['company_card_id'] ?? null) : null,
                'payment_due_date' => $type === Expense::TYPE_CREDIT_BILL ? ($data['payment_due_date'] ?? null) : null,
                'subtotal' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'grand_total' => $grandTotal,
                'receipt_file' => $data['receipt_file'] ?? $expense->receipt_file,
                'ocr_data' => $data['ocr_data'] ?? $expense->ocr_data,
                'description' => $data['description'] ?? null,
                ...($wasRejected ? [
                    'status' => 'pending',
                    'rejection_reason' => null,
                    'approved_by_id' => null,
                    'approved_at' => null,
                    'verified_by_id' => null,
                    'verified_at' => null,
                ] : []),
            ]);

            // the form always sends the full set of lines, so replace them
            $expense->items()->delete();
            $expense->items()->createMany($lines);

            $auditText = $wasRejected
                ? "Updated and resubmitted expense {$expense->expense_number} (AED {$expense->grand_total}) by {$editor->name}"
                : "Edited expense {$expense->expense_number} (AED {$expense->grand_total}) by {$editor->name}";

            AuditService::log('updated', $expense, $auditText);

            return $expense;
        });

        if (! empty($expense->vendor_name)) {
            ZohoService::syncVendorIfConnected($expense->vendor_name, $expense->id, [
                'vendor_id' => $expense->vendor_id,
                'trn' => $expense->vendor_trn,
                'address' => $expense->vendor_address,
            ]);
        }

        if ($wasRejected && $expense->status === 'pending') {
            $this->notifyAccountantsOnSubmission($expense, $editor, resubmitted: true);
        }

        return $expense;
    }

    /**
     * Link or create a Zoho vendor-list entry when Accounts approves a pending expense.
     *
     * @param  array<string, mixed>  $data
     */
    public function assignVendorForApproval(Expense $expense, array $data, User $approver): Expense
    {
        if (empty($data['vendor_id']) && empty($data['create_vendor'])) {
            return $expense;
        }

        $fields = $this->vendorFields($data, $approver, $expense);
        if ($expense->category === ExpenseCategory::Wages->value && ! empty($fields['vendor_name'])) {
            $fields['wages_party'] = $fields['vendor_name'];
        }
        $expense->update($fields);

        return $expense->fresh();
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
        $expense = DB::transaction(function () use ($expense, $reason, $approver) {
            $expense->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
            ]);

            AuditService::log('rejected', $expense, "Rejected expense {$expense->expense_number}: {$reason}");

            return $expense;
        });

        $expense->loadMissing(['user', 'project']);
        if ($expense->user && $expense->user->id !== $approver->id) {
            $expense->user->notify(new ExpenseRejectedNotification($expense, $approver, $reason));
        }

        return $expense;
    }

    /**
     * Void a rejected expense so it is closed out instead of resubmitted.
     */
    public function voidExpense(Expense $expense, User $actor): Expense
    {
        if ($expense->status !== 'rejected') {
            throw ValidationException::withMessages([
                'expense' => 'Only rejected expenses can be voided.',
            ]);
        }

        return DB::transaction(function () use ($expense, $actor) {
            $expense->update([
                'status' => 'void',
            ]);

            AuditService::log('voided', $expense, "Voided rejected expense {$expense->expense_number} by {$actor->name}");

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

        if ($expense->zoho_expense_id && $expense->zoho_status === 'synced' && $expense->physical_bill_file) {
            $zoho = app(ZohoService::class);
            if (! $zoho->isMockMode() && $zoho->isConnected()) {
                $zoho->attachExpenseReceipts($expense, $expense->zoho_expense_id, $expense->syncsAsZohoBill(), [$expense->physical_bill_file]);
            }
        }

        return $expense;
    }

    /**
     * Confirm that Accounts has checked the bill after approval.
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
