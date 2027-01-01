<?php

namespace App\Models;

use App\Support\DocumentNumber;
use App\Support\ExpenseCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use HasFactory, SoftDeletes;

    /** Bought from the vendor on credit: nothing is paid yet, so petty cash and cards are not charged. */
    public const TYPE_CREDIT_BILL = 'credit_bill';

    /**
     * Payment methods, keyed by the type column.
     *
     * @var array<string, string>
     */
    public const PAYMENT_TYPES = [
        'cash' => 'Cash',
        'card' => 'Card',
        self::TYPE_CREDIT_BILL => 'Credit Bill',
    ];

    /**
     * Modes offered for Travelling Expense.
     *
     * @var array<string, string>
     */
    public const TRAVEL_MODES = [
        'air' => 'Air',
        'metro' => 'Metro',
        'taxi' => 'Taxi',
        'others' => 'Others',
    ];

    protected $fillable = [
        'expense_number',
        'vehicle_id',
        'project_id',
        'branch_id',
        'user_id',
        'category',
        'wages_party',
        'travel_mode',
        'vendor_id',
        'vendor_name',
        'vendor_trn',
        'vendor_address',
        'bill_number',
        'lpo_number',
        'payment_terms',
        'payment_due_date',
        'job_reference',
        'date',
        'type',
        'company_card_id',
        'subtotal',
        'vat_rate',
        'vat_amount',
        'grand_total',
        'receipt_file',
        'physical_bill_file',
        'ocr_data',
        'description',
        'status',
        'rejection_reason',
        'approved_by_id',
        'approved_at',
        'verified_by_id',
        'verified_at',
        'zoho_expense_id',
        'zoho_status',
    ];

    protected $casts = [
        'date' => 'date',
        'payment_due_date' => 'date',
        'approved_at' => 'datetime',
        'verified_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'vat_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'ocr_data' => 'array',
    ];

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->isAccountant()) {
            return $query;
        }

        if ($user->isEngineer() || $user->isEstimation()) {
            return $query->where('user_id', $user->id);
        }

        if ($user->all_branches) {
            return $query;
        }

        return $user->can('expenses.approve')
            ? $query->where('branch_id', $user->branch_id)
            : $query->where('user_id', $user->id);
    }

    public static function nextExpenseNumber(?int $branchId = null): string
    {
        return DocumentNumber::next(static::class, 'expense_number', 'EXP', $branchId);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The Accounts vendor-list entry this bill is booked to, when the accountant has linked one.
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function companyCard(): BelongsTo
    {
        return $this->belongsTo(CompanyCard::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_id');
    }

    /**
     * Approved expenses whose bill Accounts has not yet received. Rejected ones go back to the submitter instead.
     */
    public function scopeAwaitingVerification(Builder $query): Builder
    {
        return $query->where('status', 'approved')->whereNull('verified_at');
    }

    /**
     * Bills that Accounts has confirmed and verified.
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->whereNotNull('verified_at');
    }

    /**
     * Display label for the expense type (also for keys from the previous list).
     */
    public function categoryLabel(): string
    {
        return ExpenseCategory::labelFor($this->category);
    }

    /**
     * Display label for the travel mode (Air / Metro / Taxi / Others).
     */
    public function travelModeLabel(?string $mode = null): ?string
    {
        $val = strtolower(trim((string) ($mode ?? $this->travel_mode)));
        if ($val === '') {
            return null;
        }

        return self::TRAVEL_MODES[$val] ?? ucfirst($val);
    }

    /**
     * Purchase (Materials / Tools / Site Fuel / Rental), Asset Purchase (FA & Equipments),
     * and Asset Purchase (Vehicle) sync to Zoho Books Bills instead of Expenses.
     */
    public function isZohoBillCategory(): bool
    {
        $normalized = ExpenseCategory::LEGACY_KEYS[strtolower((string) $this->category)]
            ?? strtolower((string) $this->category);

        return ExpenseCategory::tryFrom($normalized)?->syncsAsZohoBill() ?? false;
    }

    /**
     * Credit bills are owed to the vendor whatever they were for, so they are Zoho Bills too.
     */
    public function syncsAsZohoBill(): bool
    {
        return $this->type === self::TYPE_CREDIT_BILL || $this->isZohoBillCategory();
    }

    public function paymentLabel(): string
    {
        return self::PAYMENT_TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /**
     * Pill colour and icon for the payment method.
     *
     * @return array{0: string, 1: string}
     */
    public function paymentStyle(): array
    {
        return match ($this->type) {
            'card' => ['purple', 'credit-card'],
            self::TYPE_CREDIT_BILL => ['amber', 'file-text'],
            default => ['blue', 'wallet'],
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'pending' => 'amber',
            'approved' => 'primary',
            'rejected' => 'red',
            'void' => 'gray',
            default => 'gray',
        };
    }

    /**
     * Fields for the shared Edit Expense popup (expenses.partials.form-modal → openEditExpenseModal).
     * Eager-load project, vehicle and companyCard before calling this in a loop.
     */
    public function editPayload(): array
    {
        return [
            'id' => $this->id,
            'expense_number' => $this->expense_number,
            'status' => $this->status,
            'rejection_reason' => $this->status === 'rejected' ? $this->rejection_reason : null,
            'update_url' => route('expenses.update', $this),
            'can_void' => (bool) auth()->user()?->can('void', $this),
            'void_url' => auth()->user()?->can('void', $this) ? route('expenses.void', $this) : null,
            'category' => $this->category,
            'wages_party' => $this->wages_party,
            'travel_mode' => $this->travel_mode,
            'vehicle_id' => $this->vehicle_id,
            'vehicle_label' => $this->vehicle?->display_label,
            'project_id' => $this->project_id,
            'project_label' => $this->project ? $this->project->project_number.' · '.$this->project->name : null,
            'type' => $this->type,
            'company_card_id' => $this->company_card_id,
            'company_card_label' => $this->companyCard?->displayLabel(),
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->vendor_name,
            'vendor_trn' => $this->vendor_trn,
            'vendor_address' => $this->vendor_address,
            'subtotal' => $this->subtotal,
            'vat_amount' => $this->vat_amount,
            'grand_total' => $this->grand_total,
            'vat_rate' => (float) ($this->vat_rate ?? 0.05),
            'date' => $this->date->format('Y-m-d'),
            'bill_number' => $this->bill_number,
            'lpo_number' => $this->lpo_number,
            'payment_terms' => $this->payment_terms,
            'payment_due_date' => $this->payment_due_date?->format('Y-m-d'),
            'job_reference' => $this->job_reference,
            'items' => $this->items->map(fn (ExpenseItem $item) => [
                'description' => $item->description,
                'quantity' => (float) $item->quantity,
                'rate' => (float) $item->rate,
            ])->values()->all(),
            'description' => $this->description,
            'receipt_url' => $this->receipt_file ? asset('storage/'.$this->receipt_file) : null,
        ];
    }

    /**
     * Read-only details for the Expense History "View" popup (expenses.index → openExpenseViewModal).
     * Eager-load project, branch, user, vehicle, companyCard, items and approvedBy before calling this in a loop.
     */
    public function viewPayload(): array
    {
        $money = fn ($value) => 'AED '.number_format((float) $value, 2);
        $vatRate = (float) ($this->vat_rate ?? 0.05);

        $isRejectedOrVoid = in_array($this->status, ['rejected', 'void'], true);
        $decisionActor = $this->approvedBy
            ? $this->approvedBy->name.($this->approved_at ? ' · '.$this->approved_at->format('d M Y') : '')
            : null;

        $expense = array_filter([
            ['Submitted By', $this->user?->name],
            ['Branch', $this->branch?->name],
            ['Date', $this->date?->format('d M Y')],
            ['Expense Type', $this->category ? $this->categoryLabel() : null],
            ['Party Name', $this->wages_party],
            ['Travel Mode', $this->travelModeLabel()],
            ['Project', $this->project ? $this->project->project_number.' · '.$this->project->name : null],
            ['Vehicle', $this->vehicle?->display_label],
            ['Payment', match ($this->type) {
                'card' => 'Company Card'.($this->companyCard ? ' · '.$this->companyCard->displayLabel() : ''),
                self::TYPE_CREDIT_BILL => 'Credit Bill',
                default => 'Cash (Petty Cash)',
            }],
            ['Payment Due', $this->payment_due_date?->format('d M Y')],
            ['Approved By', $this->status === 'approved' ? $decisionActor : null],
            ['Verified By', $this->status === 'approved' && $this->verifiedBy ? $this->verifiedBy->name.($this->verified_at ? ' · '.$this->verified_at->format('d M Y') : '') : null],
            ['Rejected By', $isRejectedOrVoid ? $decisionActor : null],
        ], fn ($row) => filled($row[1]));

        $invoice = array_filter([
            ['Vendor', $this->vendor_name],
            ['Vendor TRN', $this->vendor_trn],
            ['Vendor Address', $this->vendor_address],
            ['Invoice / Receipt No.', $this->bill_number],
            ['LPO No.', $this->lpo_number],
            ['Terms', $this->payment_terms],
            ['Job Details', $this->job_reference],
        ], fn ($row) => filled($row[1]));

        return [
            'id' => $this->id,
            'expense_number' => $this->expense_number,
            // popup header: type, date and branch next to the total; the approval line at the bottom
            'summary' => [
                'category' => $this->category ? $this->categoryLabel() : 'Expense',
                'date' => $this->date?->format('d M Y'),
                'branch' => $this->branch?->name,
                'approval' => $this->status === 'approved' ? $decisionActor : null,
                'rejection' => $isRejectedOrVoid ? $decisionActor : null,
            ],
            'status' => ucfirst($this->status),
            'status_tone' => $this->statusTone(),
            'rejection_reason' => $isRejectedOrVoid ? $this->rejection_reason : null,
            'can_void' => (bool) auth()->user()?->can('void', $this),
            'void_url' => auth()->user()?->can('void', $this) ? route('expenses.void', $this) : null,
            'receipt_url' => $this->receipt_file ? asset('storage/'.$this->receipt_file) : null,
            'sections' => array_filter([
                'Expense' => array_values($expense),
                'Invoice' => array_values($invoice),
            ]),
            'items' => $this->items->map(fn (ExpenseItem $item) => [
                'description' => $item->description,
                'quantity' => rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.'),
                'rate' => number_format((float) $item->rate, 2),
                'gross' => number_format((float) $item->gross, 2),
                'vat' => number_format((float) $item->vat_amount, 2),
                'amount' => number_format((float) $item->amount, 2),
            ])->values()->all(),
            'totals' => [
                'subtotal' => $money($this->subtotal),
                'vat_label' => 'VAT ('.rtrim(rtrim(number_format($vatRate * 100, 2, '.', ''), '0'), '.').'%)',
                'vat' => $money($this->vat_amount),
                'total' => $money($this->grand_total),
            ],
            'description' => $this->description,
        ];
    }
}
