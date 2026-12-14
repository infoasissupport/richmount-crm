<?php

namespace App\Services;

use App\Jobs\SyncTransferToZohoJob;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferApprovalRequestedNotification;
use App\Notifications\TransferDecidedNotification;
use App\Notifications\TransferVerificationRequestedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal petty cash transfers.
 *
 * Company / main-float transfers: pending → approved by Accounts.
 * Engineer-to-engineer transfers: pending → approved by the receiving engineer (receiver_approved)
 * → verified, optionally corrected, and finally approved by the Accountant. Balances move only
 * on final approval, by the final amount; `original_amount` keeps what the sender submitted.
 */
class TransferService
{
    /**
     * Create an internal petty cash transfer.
     */
    public function createTransfer(array $data, User $author): Transfer
    {
        $transfer = DB::transaction(function () use ($data, $author) {
            $isAccountant = $author->isSuperAdmin() || $author->isAccountant();
            // Engineers & estimation users send their own cash; Accounts and Admins default to Main Float / Company (null).
            $fromUserId = $data['from_user_id'] ?? (($author->isEngineer() || $author->isEstimation()) ? $author->id : null);
            $isEngineerToEngineer = $fromUserId !== null
                && (int) $fromUserId !== (int) $data['to_user_id']
                && User::whereKey([$fromUserId, $data['to_user_id']])->whereIn('role_name', User::PETTY_CASH_ROLES)->count() === 2;
            $isCashAllocation = $fromUserId === null
                && User::whereKey($data['to_user_id'])->whereIn('role_name', User::PETTY_CASH_ROLES)->exists();

            // Engineer-to-engineer transfers wait for the receiving engineer, and cash allocations
            // wait for the engineer to confirm receipt, so neither is ever auto-approved.
            $status = $isAccountant && ! $isEngineerToEngineer && ! $isCashAllocation && ($data['auto_approve'] ?? false) ? 'approved' : 'pending';

            $transfer = Transfer::create([
                'transfer_number' => Transfer::nextTransferNumber(),
                'date' => $data['date'] ?? now()->toDateString(),
                'from_user_id' => $fromUserId,
                'to_user_id' => $data['to_user_id'],
                'branch_id' => $data['branch_id'] ?? $author->branch_id,
                'created_by_id' => $author->id,
                'amount' => $data['amount'],
                'original_amount' => $data['amount'],
                'payment_method' => $data['payment_method'] ?? 'cash',
                'reference_number' => $data['reference_number'] ?? null,
                'status' => $status,
                'approved_by_id' => $status === 'approved' ? $author->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === 'approved') {
                $this->moveCash($transfer);
            }

            AuditService::log(
                'created',
                $transfer,
                $isCashAllocation
                    ? "Allocated AED {$transfer->amount} from Main Float / Company to {$transfer->toUser->name} ({$transfer->transfer_number}); pending receipt"
                    : "Submitted internal transfer {$transfer->transfer_number} of AED {$transfer->amount}",
                null,
                ['status' => $status, 'role' => $author->role_label, 'remarks' => $transfer->notes],
                $author->id
            );

            return $transfer;
        });

        if ($transfer->status === 'approved') {
            ZohoService::dispatchEntitySync(SyncTransferToZohoJob::class, $transfer);
        }

        if ($transfer->status === 'pending' && ($transfer->isEngineerToEngineer() || $transfer->isCashAllocation())) {
            $transfer->toUser->notify(new TransferApprovalRequestedNotification($transfer));
        }

        return $transfer;
    }

    /**
     * Approval of a pending transfer. The receiving engineer's approval moves an engineer-to-engineer
     * transfer to Accountant verification without touching balances. Approval by Accounts (or an Admin)
     * is final: the sender must hold the cash, and the cash moves.
     */
    public function approveTransfer(Transfer $transfer, User $approver, ?string $remarks = null): Transfer
    {
        $isPeerTransfer = $transfer->isEngineerToEngineer();
        $isCashAllocation = $transfer->isCashAllocation();

        if ($isPeerTransfer && $transfer->to_user_id === $approver->id) {
            return $this->receiverApprove($transfer, $approver, $remarks);
        }

        $transfer = DB::transaction(function () use ($transfer, $approver, $remarks, $isPeerTransfer, $isCashAllocation) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, ['pending']);

            if ($isPeerTransfer) {
                $this->ensureCashAvailable($transfer->fromUser, (float) $transfer->amount, 'approve this transfer');
            }

            $transfer->update(array_merge([
                'status' => 'approved',
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ], $isCashAllocation ? [
                // When the engineer confirmed the cash was received
                'receiver_approved_by_id' => $approver->id,
                'receiver_approved_at' => now(),
            ] : []));

            $this->moveCash($transfer);

            $this->logDecision('approved', $transfer, $approver, $previousStatus, $remarks, $isCashAllocation
                ? "Confirmed receipt of AED {$transfer->amount} ({$transfer->transfer_number}); added to petty cash balance"
                : "Approved transfer {$transfer->transfer_number} of AED {$transfer->amount}");

            return $transfer;
        });

        ZohoService::dispatchEntitySync(SyncTransferToZohoJob::class, $transfer);

        if ($isCashAllocation) {
            $transfer->load(['approvedBy', 'createdBy']);
            $transfer->createdBy?->notify(new TransferDecidedNotification($transfer));
        }

        if ($isPeerTransfer) {
            $transfer->load('approvedBy');
            $transfer->fromUser?->notify(new TransferDecidedNotification($transfer));
            $transfer->toUser?->notify(new TransferDecidedNotification($transfer));
        }

        return $transfer;
    }

    /**
     * Receiving engineer accepts the transfer; it now waits for Accountant verification.
     */
    private function receiverApprove(Transfer $transfer, User $receiver, ?string $remarks): Transfer
    {
        $transfer = DB::transaction(function () use ($transfer, $receiver, $remarks) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, ['pending']);

            $transfer->update([
                'status' => Transfer::STATUS_RECEIVER_APPROVED,
                'receiver_approved_by_id' => $receiver->id,
                'receiver_approved_at' => now(),
            ]);

            $this->logDecision('approved', $transfer, $receiver, $previousStatus, $remarks, "Receiver approved transfer {$transfer->transfer_number} of AED {$transfer->amount}; sent for Accountant verification");

            return $transfer;
        });

        $transfer->fromUser?->notify(new TransferDecidedNotification($transfer));

        User::where('role_name', 'accountant')->get()
            ->each(fn (User $accountant) => $accountant->notify(new TransferVerificationRequestedNotification($transfer)));

        return $transfer;
    }

    /**
     * Accountant verification and final approval, with an optional amount correction.
     * The sender must hold enough cash for the final amount.
     */
    public function verifyTransfer(Transfer $transfer, User $accountant, float $finalAmount, ?string $correctionReason, ?string $remarks): Transfer
    {
        $transfer = DB::transaction(function () use ($transfer, $accountant, $finalAmount, $correctionReason, $remarks) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, [Transfer::STATUS_RECEIVER_APPROVED]);

            $senderBalance = (float) User::whereKey($transfer->from_user_id)->lockForUpdate()->value('cash_balance');
            if ($senderBalance < $finalAmount) {
                throw ValidationException::withMessages([
                    'amount' => sprintf(
                        '%s has only AED %s available, which is less than the final amount of AED %s.',
                        $transfer->fromUser->name,
                        number_format($senderBalance, 2),
                        number_format($finalAmount, 2)
                    ),
                ]);
            }

            $originalAmount = (float) ($transfer->original_amount ?? $transfer->amount);
            $previousAmount = (float) $transfer->amount;
            $isCorrected = round($finalAmount, 2) !== round($previousAmount, 2);

            $transfer->update(array_merge([
                'amount' => $finalAmount,
                'original_amount' => $originalAmount,
                'verification_remarks' => $remarks,
                'status' => 'approved',
                'approved_by_id' => $accountant->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ], $isCorrected ? [
                'correction_reason' => $correctionReason,
                'corrected_by_id' => $accountant->id,
                'corrected_at' => now(),
            ] : []));

            if ($isCorrected) {
                $this->logDecision(
                    'updated',
                    $transfer,
                    $accountant,
                    $previousStatus,
                    $correctionReason,
                    sprintf(
                        'Corrected amount from AED %s to AED %s (difference AED %s)',
                        number_format($previousAmount, 2),
                        number_format($finalAmount, 2),
                        number_format($previousAmount - $finalAmount, 2)
                    ),
                    ['amount' => $previousAmount],
                    ['amount' => $finalAmount]
                );
            }

            $this->moveCash($transfer);

            $this->logDecision('approved', $transfer, $accountant, $previousStatus, $remarks, "Verified and final-approved transfer {$transfer->transfer_number} of AED {$transfer->amount}");

            return $transfer;
        });

        ZohoService::dispatchEntitySync(SyncTransferToZohoJob::class, $transfer);

        $transfer->load('approvedBy');
        $transfer->fromUser?->notify(new TransferDecidedNotification($transfer));
        $transfer->toUser?->notify(new TransferDecidedNotification($transfer));

        return $transfer;
    }

    /**
     * Accountant adjustment of an already approved transfer. Only the difference moves:
     * an increase takes more from the sender, a decrease returns cash from the receiver.
     * The submitted amount stays in `original_amount`; each adjustment is in the audit log.
     */
    public function adjustTransfer(Transfer $transfer, User $accountant, float $newAmount, string $reason): Transfer
    {
        $transfer = DB::transaction(function () use ($transfer, $accountant, $newAmount, $reason) {
            $this->lockAndEnsureStatus($transfer, ['approved']);
            $transfer->refresh();

            $previousAmount = (float) $transfer->amount;
            $difference = round($newAmount - $previousAmount, 2);

            if ($difference === 0.0) {
                throw ValidationException::withMessages(['amount' => 'The new amount is the same as the current amount.']);
            }

            $senderIsEngineer = $transfer->from_user_id && $transfer->fromUser?->canHoldPettyCash();

            if ($difference > 0 && $senderIsEngineer) {
                $this->ensureCashAvailable($transfer->fromUser, $difference, 'increase this transfer');
            }

            if ($difference < 0) {
                $this->ensureCashAvailable($transfer->toUser, -$difference, 'return the reduced amount');
            }

            User::whereKey($transfer->to_user_id)->increment('cash_balance', $difference);
            if ($senderIsEngineer) {
                User::whereKey($transfer->from_user_id)->decrement('cash_balance', $difference);
            }

            $transfer->update([
                'amount' => $newAmount,
                'original_amount' => $transfer->original_amount ?? $previousAmount,
                'correction_reason' => $reason,
                'corrected_by_id' => $accountant->id,
                'corrected_at' => now(),
            ]);

            $this->logDecision(
                'updated',
                $transfer,
                $accountant,
                'approved',
                $reason,
                sprintf(
                    'Adjusted approved amount from AED %s to AED %s (%s AED %s)',
                    number_format($previousAmount, 2),
                    number_format($newAmount, 2),
                    $difference > 0 ? '+' : '−',
                    number_format(abs($difference), 2)
                ),
                ['amount' => $previousAmount],
                ['amount' => $newAmount]
            );

            return $transfer;
        });

        $transfer->load('correctedBy');
        if ($transfer->fromUser?->canHoldPettyCash()) {
            $transfer->fromUser->notify(new TransferDecidedNotification($transfer, adjusted: true));
        }
        $transfer->toUser?->notify(new TransferDecidedNotification($transfer, adjusted: true));

        return $transfer;
    }

    /**
     * Lock the engineer's balance and make sure they hold at least the given amount.
     */
    private function ensureCashAvailable(User $engineer, float $amount, string $purpose): void
    {
        $balance = (float) User::whereKey($engineer->id)->lockForUpdate()->value('cash_balance');

        if ($balance < $amount) {
            throw ValidationException::withMessages([
                'amount' => sprintf(
                    '%s has only AED %s available; AED %s is needed to %s.',
                    $engineer->name,
                    number_format($balance, 2),
                    number_format($amount, 2),
                    $purpose
                ),
            ]);
        }
    }

    /**
     * Reject a pending transfer (receiver or Accounts) or one awaiting Accountant verification.
     * Balances are never touched.
     */
    public function rejectTransfer(Transfer $transfer, string $reason, User $approver): Transfer
    {
        $transfer = DB::transaction(function () use ($transfer, $reason, $approver) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, ['pending', Transfer::STATUS_RECEIVER_APPROVED]);

            $transfer->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
            ]);

            $this->logDecision('rejected', $transfer, $approver, $previousStatus, $reason, $transfer->isCashAllocation()
                ? "Rejected cash allocation {$transfer->transfer_number}; petty cash balance unchanged"
                : "Rejected transfer {$transfer->transfer_number}");

            return $transfer;
        });

        if ($transfer->isCashAllocation() && $transfer->created_by_id !== $approver->id) {
            $transfer->load(['approvedBy', 'createdBy']);
            $transfer->createdBy?->notify(new TransferDecidedNotification($transfer));
        }

        if ($transfer->isEngineerToEngineer()) {
            $transfer->load('approvedBy');
            if ($transfer->from_user_id !== $approver->id) {
                $transfer->fromUser?->notify(new TransferDecidedNotification($transfer));
            }
            if ($transfer->to_user_id !== $approver->id) {
                $transfer->toUser?->notify(new TransferDecidedNotification($transfer));
            }
        }

        return $transfer;
    }

    /**
     * Credit the receiver and, when the sender is an engineer, debit the sender — by the final amount.
     */
    private function moveCash(Transfer $transfer): void
    {
        User::whereKey($transfer->to_user_id)->increment('cash_balance', $transfer->amount);

        // A user's own top-up request names them as both sender and receiver: only credit them.
        if ($transfer->from_user_id && $transfer->from_user_id !== $transfer->to_user_id && $transfer->fromUser?->canHoldPettyCash()) {
            User::whereKey($transfer->from_user_id)->decrement('cash_balance', $transfer->amount);
        }
    }

    /**
     * Lock the row and stop a second decision (e.g. a double click) from moving the money twice.
     *
     * @param  array<int, string>  $allowedStatuses
     * @return string the status before this action
     */
    private function lockAndEnsureStatus(Transfer $transfer, array $allowedStatuses): string
    {
        $status = Transfer::whereKey($transfer->id)->lockForUpdate()->value('status');

        if (! in_array($status, $allowedStatuses, true)) {
            throw ValidationException::withMessages([
                'transfer' => "Transfer {$transfer->transfer_number} is no longer awaiting this action (now ".str_replace('_', ' ', $status).').',
            ]);
        }

        return $status;
    }

    /**
     * Audit trail entry: who acted, their role, when (created_at), remarks, and the status before and after.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function logDecision(
        string $action,
        Transfer $transfer,
        User $actor,
        string $previousStatus,
        ?string $remarks,
        string $description,
        array $oldValues = [],
        array $newValues = [],
    ): void {
        AuditService::log(
            $action,
            $transfer,
            $description,
            array_merge(['status' => $previousStatus], $oldValues),
            array_merge(['status' => $transfer->status, 'role' => $actor->role_label, 'remarks' => $remarks], $newValues),
            $actor->id
        );
    }

    /**
     * Update submitted transfer (Accountant privilege).
     */
    public function updateTransfer(Transfer $transfer, array $data, User $editor): Transfer
    {
        return DB::transaction(function () use ($transfer, $data) {
            $old = $transfer->toArray();
            $transfer->update($data);

            AuditService::log('updated', $transfer, "Accountant edited transfer {$transfer->transfer_number}", $old, $transfer->fresh()->toArray());

            return $transfer;
        });
    }
}
