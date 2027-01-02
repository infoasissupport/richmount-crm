<?php

namespace App\Models;

use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transfer extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_INTERNAL = 'internal';

    public const TYPE_CARD_BILL_PAYMENT = 'card_bill_payment';

    protected $fillable = [
        'transfer_number',
        'transfer_type',
        'date',
        'from_user_id',
        'to_user_id',
        'company_card_id',
        'branch_id',
        'created_by_id',
        'amount',
        'original_amount',
        'payment_method',
        'reference_number',
        'status',
        'rejection_reason',
        'correction_reason',
        'corrected_by_id',
        'corrected_at',
        'verification_remarks',
        'receiver_approved_by_id',
        'receiver_approved_at',
        'approved_by_id',
        'approved_at',
        'notes',
        'zoho_transfer_id',
        'zoho_status',
    ];

    protected $casts = [
        'date' => 'date',
        'approved_at' => 'datetime',
        'receiver_approved_at' => 'datetime',
        'corrected_at' => 'datetime',
        'amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
    ];

    /** Receiver engineer approved; waiting for the Accountant to verify and give final approval. */
    public const STATUS_RECEIVER_APPROVED = 'receiver_approved';

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->isAccountant()) {
            return $query;
        }

        if ($user->isEngineer() || $user->isEstimation()) {
            return $query->where(function ($q) use ($user) {
                $q->where('to_user_id', $user->id)
                    ->orWhere('from_user_id', $user->id);
            });
        }

        if ($user->all_branches) {
            return $query;
        }

        return $user->can('transfers.approve')
            ? $query->where('branch_id', $user->branch_id)
            : $query->where(function ($q) use ($user) {
                $q->where('to_user_id', $user->id)
                    ->orWhere('from_user_id', $user->id);
            });
    }

    /**
     * Every transfer not yet finally approved: waiting for the receiver or for Accounts.
     */
    public function scopeAwaitingApproval(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', self::STATUS_RECEIVER_APPROVED]);
    }

    /**
     * The user's own transfers (sent or received) still waiting for the receiver or Accounts.
     */
    public function scopePendingInvolving(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))
            ->awaitingApproval();
    }

    /**
     * Rejected transfers the user sent, received or created, still to be corrected and resubmitted by the sender.
     */
    public function scopeRejectedInvolving(Builder $query, User $user): Builder
    {
        return $query->where('status', 'rejected')
            ->where(fn (Builder $q) => $q->where('from_user_id', $user->id)
                ->orWhere('to_user_id', $user->id)
                ->orWhere('created_by_id', $user->id));
    }

    /**
     * The Transfers Pending list of the Work Flow report: transfers waiting for approval, and rejected ones not resubmitted yet.
     */
    public function scopeOpenInWorkFlowOf(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $pending) => $pending->pendingInvolving($user))
            ->orWhere(fn (Builder $rejected) => $rejected->rejectedInvolving($user)));
    }

    /**
     * Pending incoming transfers (cash allocations or peer transfers) awaiting this user's
     * approval/rejection for more than 24 hours.
     */
    public function scopeOverduePendingApprovalFor(Builder $query, User $user): Builder
    {
        return $query->where('to_user_id', $user->id)
            ->where('status', 'pending')
            ->where(fn (Builder $q) => $q->whereNull('from_user_id')->orWhere('from_user_id', '!=', $user->id))
            ->where('created_at', '<=', now()->subHours(24));
    }

    /**
     * Transfers between two different petty-cash holders: the receiver approves first, then Accounts verifies.
     */
    public function scopeEngineerToEngineer(Builder $query): Builder
    {
        $pettyCashRoles = User::pettyCashRoleNames();

        return $query->whereNotNull('from_user_id')
            ->whereColumn('from_user_id', '!=', 'to_user_id')
            ->whereHas('fromUser', fn (Builder $q) => $q->whereIn('role_name', $pettyCashRoles))
            ->whereHas('toUser', fn (Builder $q) => $q->whereIn('role_name', $pettyCashRoles));
    }

    /**
     * Cash allocations: Accounts sends cash from the Main Float / Company to a petty-cash holder, who must
     * confirm receipt. Older allocations record the Accountant as the sender instead of no sender.
     */
    public function scopeCashAllocation(Builder $query): Builder
    {
        $pettyCashRoles = User::pettyCashRoleNames();

        return $query->whereHas('toUser', fn (Builder $q) => $q->whereIn('role_name', $pettyCashRoles))
            ->where(fn (Builder $q) => $q->whereNull('from_user_id')
                ->orWhereHas('fromUser', fn (Builder $q) => $q->whereNotIn('role_name', $pettyCashRoles)));
    }

    /**
     * Transfers Accounts approves: a staff member's own top-up request. Peer transfers
     * go to the receiver first, and cash allocations are confirmed by the receiver.
     */
    public function scopeApprovedByAccounts(Builder $query): Builder
    {
        return $query->whereNotIn('id', static::query()->engineerToEngineer()->select('id'))
            ->whereNotIn('id', static::query()->cashAllocation()->select('id'));
    }

    public function isCardBillPayment(): bool
    {
        return $this->transfer_type === self::TYPE_CARD_BILL_PAYMENT
            || ($this->company_card_id !== null && $this->to_user_id === null);
    }

    public function recipientLabel(): string
    {
        if ($this->isCardBillPayment()) {
            return $this->companyCard?->displayLabel() ?? 'Company Credit Card';
        }

        return $this->toUser?->name ?? '—';
    }

    public function isEngineerToEngineer(): bool
    {
        return ! $this->isCardBillPayment()
            && $this->from_user_id !== null
            && $this->from_user_id !== $this->to_user_id
            && (bool) $this->fromUser?->canHoldPettyCash()
            && (bool) $this->toUser?->canHoldPettyCash();
    }

    /**
     * Cash sent by Accounts from the Main Float / Company to a petty-cash holder, who confirms receipt.
     */
    public function isCashAllocation(): bool
    {
        return ! $this->isCardBillPayment()
            && (bool) $this->toUser?->canHoldPettyCash()
            && ($this->from_user_id === null || ! $this->fromUser?->canHoldPettyCash());
    }

    /**
     * Who has to act on a rejected transfer, as shown to the viewer: its sender or creator resubmits it.
     */
    public function resubmitLabelFor(User $viewer): string
    {
        return in_array($viewer->id, [(int) $this->from_user_id, (int) $this->created_by_id], true)
            ? 'Pending to Resubmit'
            : 'Waiting for Sender to Resubmit';
    }

    public static function nextTransferNumber(?int $branchId = null): string
    {
        return DocumentNumber::next(static::class, 'transfer_number', 'TRF', $branchId);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function companyCard(): BelongsTo
    {
        return $this->belongsTo(CompanyCard::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Audit trail entries for this transfer, oldest first.
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'entity_id')
            ->where('entity_type', 'Transfer')
            ->oldest('id');
    }

    /**
     * Everything the Internal Transfer Details popup shows, plus what the viewer may do.
     * Eager-load fromUser.branch, toUser.branch, approvedBy, receiverApprovedBy, correctedBy and auditLogs.user.
     *
     * @return array<string, mixed>
     */
    public function detailsPayload(User $viewer): array
    {
        $isViewerLocked = $viewer->hasOverduePendingTransfer();
        $isOwnIncomingPending = $this->status === 'pending'
            && (int) $this->to_user_id === (int) $viewer->id
            && ($this->from_user_id === null || (int) $this->from_user_id !== (int) $viewer->id);
        $canVerify = ! $isViewerLocked && $viewer->can('verify', $this);
        $canAdjust = ! $isViewerLocked && $viewer->can('adjust', $this);
        $showBalances = $canVerify || $canAdjust;
        $isAllocation = $this->isCashAllocation();
        $isCardPayment = $this->isCardBillPayment();

        return [
            'id' => $this->id,
            'number' => $this->transfer_number,
            'transferType' => $this->transfer_type ?: self::TYPE_INTERNAL,
            'isCardPayment' => $isCardPayment,
            'companyCardId' => $this->company_card_id,
            'companyCardLabel' => $this->companyCard?->displayLabel(),
            'date' => $this->date->format('d M Y'),
            'from' => $isAllocation ? 'Main Float / Company' : ($this->fromUser?->name ?? 'Main Float / Company'),
            'fromBranch' => $isAllocation ? null : $this->fromUser?->branch?->name,
            'fromIsEngineer' => (bool) $this->fromUser?->canHoldPettyCash(),
            'isAllocation' => $isAllocation,
            'initiatedBy' => $this->createdBy?->name ?? ($isAllocation ? $this->fromUser?->name : null),
            'submittedAt' => $this->created_at?->format('d M Y, h:i A'),
            'submittedAtIso' => $this->created_at?->toIso8601String(),
            'receivedAt' => $isAllocation && $this->status === 'approved'
                ? ($this->receiver_approved_at ?? $this->approved_at)?->format('d M Y, h:i A')
                : null,
            'receivedAtIso' => $isAllocation && $this->status === 'approved'
                ? ($this->receiver_approved_at ?? $this->approved_at)?->toIso8601String()
                : null,
            'to' => $this->recipientLabel(),
            'toBranch' => $isCardPayment ? null : $this->toUser?->branch?->name,
            'amount' => (float) $this->amount,
            'original' => (float) ($this->original_amount ?? $this->amount),
            'corrected' => $this->wasCorrected(),
            'correctionReason' => $this->correction_reason,
            'method' => ucfirst(str_replace('_', ' ', (string) $this->payment_method)),
            'notes' => $this->notes,
            'remarks' => $this->verification_remarks,
            'rejectionReason' => $this->rejection_reason,
            'status' => $this->status,
            'statusLabel' => $this->statusLabel(),
            'statusTone' => $this->statusTone(),
            'isPeer' => $this->isEngineerToEngineer(),
            'viewerIsReceiver' => $this->to_user_id === $viewer->id,
            'fromBalance' => $showBalances ? (float) $this->fromUser?->cash_balance : null,
            'toBalance' => ($showBalances && ! $isCardPayment) ? (float) $this->toUser?->cash_balance : null,
            'acceptedBy' => $this->receiverApprovedBy?->name,
            'acceptedAt' => $this->receiver_approved_at?->format('d M Y, h:i A'),
            'acceptedAtIso' => $this->receiver_approved_at?->toIso8601String(),
            'history' => $this->auditLogs->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'by' => $log->user?->name ?? 'System',
                'role' => $log->new_values['role'] ?? $log->user?->role_label,
                'at' => $log->created_at?->format('d M Y, h:i A'),
                'atIso' => $log->created_at?->toIso8601String(),
                'from' => isset($log->old_values['status']) ? self::labelForStatus($log->old_values['status']) : null,
                'to' => isset($log->new_values['status']) ? self::labelForStatus($log->new_values['status']) : null,
                'remarks' => $log->new_values['remarks'] ?? null,
                'description' => $log->description,
            ])->values()->all(),
            'can' => [
                'approve' => (! $isViewerLocked || $isOwnIncomingPending) && $viewer->can('approve', $this),
                'reject' => (! $isViewerLocked || $isOwnIncomingPending) && $viewer->can('reject', $this),
                'verify' => $canVerify,
                'adjust' => $canAdjust,
                'edit' => ! $isViewerLocked && $viewer->can('update', $this),
                'resubmit' => ! $isViewerLocked && $viewer->can('resubmit', $this),
            ],
            'urls' => [
                'approve' => route('finance.transfers.approve', $this),
                'reject' => route('finance.transfers.reject', $this),
                'verify' => route('finance.transfers.verify', $this),
                'adjust' => route('finance.transfers.adjust', $this),
                'update' => route('transfers.update', $this),
                'resubmit' => route('transfers.resubmit', $this),
            ],
            'raw' => [
                'id' => $this->id,
                'transfer_number' => $this->transfer_number,
                'transfer_type' => $this->transfer_type ?: self::TYPE_INTERNAL,
                'to_user_id' => $this->to_user_id,
                'company_card_id' => $this->company_card_id,
                'date' => $this->date?->format('Y-m-d'),
                'amount' => (float) $this->amount,
                'payment_method' => $this->payment_method,
                'reference_number' => $this->reference_number,
                'notes' => $this->notes,
            ],
        ];
    }

    public static function labelForStatus(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            self::STATUS_RECEIVER_APPROVED => 'Pending Accountant Verification',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    public function receiverApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_approved_by_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_id');
    }

    /**
     * Whether the Accountant changed the amount the sender submitted.
     */
    public function wasCorrected(): bool
    {
        return $this->original_amount !== null && (float) $this->original_amount !== (float) $this->amount;
    }

    /**
     * Submitted amount minus final amount (positive when the Accountant reduced it).
     */
    public function amountDifference(): float
    {
        return round((float) ($this->original_amount ?? $this->amount) - (float) $this->amount, 2);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => match (true) {
                $this->isEngineerToEngineer() => 'Pending Receiver Approval',
                $this->isCashAllocation() => 'Pending Receipt',
                default => 'Pending Approval',
            },
            self::STATUS_RECEIVER_APPROVED => 'Pending Accountant Verification',
            'approved' => $this->isCashAllocation() ? 'Cash Received' : 'Approved',
            default => ucfirst((string) $this->status),
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'pending' => 'amber',
            self::STATUS_RECEIVER_APPROVED => 'blue',
            'approved' => 'primary',
            'rejected' => 'red',
            default => 'gray',
        };
    }
}
