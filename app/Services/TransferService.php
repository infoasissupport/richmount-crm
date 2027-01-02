<?php

namespace App\Services;

use App\Jobs\SyncTransferToZohoJob;
use App\Models\CompanyCard;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\TransferApprovalRequestedNotification;
use App\Notifications\TransferDecidedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal petty cash transfers.
 *
 * Company / main-float transfers: pending → approved when the receiving user confirms receipt.
 * Peer internal transfers: pending → approved directly when the receiving user (or Accounts) approves;
 * both balances update immediately without waiting for Accountant verification.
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
            $pettyCashRoles = User::pettyCashRoleNames();
            $transferType = ($data['transfer_type'] ?? Transfer::TYPE_INTERNAL) === Transfer::TYPE_CARD_BILL_PAYMENT
                ? Transfer::TYPE_CARD_BILL_PAYMENT
                : Transfer::TYPE_INTERNAL;
            $isCardBillPayment = $transferType === Transfer::TYPE_CARD_BILL_PAYMENT;

            if ($isCardBillPayment) {
                $fromUserId = $author->canHoldPettyCash() ? $author->id : null;
                $toUserId = null;
                $companyCardId = (int) $data['company_card_id'];
                $isEngineerToEngineer = false;
                $isCashAllocation = false;
                // Accounts / Super Admin credit card bill payments have no peer recipient to confirm, so they post as approved immediately.
                $status = ($isAccountant || $author->can('transfers.approve')) ? 'approved' : 'pending';
                $paymentMethod = 'cash';
            } else {
                // Engineers, estimation & custom petty-cash users send their own cash; Accounts and Admins default to Main Float / Company (null).
                $fromUserId = $data['from_user_id'] ?? (($author->isEngineer() || $author->isEstimation() || ($author->isCustomRole() && $author->canHoldPettyCash())) ? $author->id : null);
                $toUserId = (int) $data['to_user_id'];
                $companyCardId = null;
                $isEngineerToEngineer = $fromUserId !== null
                    && (int) $fromUserId !== $toUserId
                    && User::whereKey([$fromUserId, $toUserId])->whereIn('role_name', $pettyCashRoles)->count() === 2;
                $isCashAllocation = $fromUserId === null
                    && User::whereKey($toUserId)->whereIn('role_name', $pettyCashRoles)->exists();

                // Engineer-to-engineer transfers wait for the receiving engineer, and cash allocations
                // wait for the engineer to confirm receipt, so neither is ever auto-approved.
                $status = $isAccountant && ! $isEngineerToEngineer && ! $isCashAllocation && ($data['auto_approve'] ?? false) ? 'approved' : 'pending';
                $paymentMethod = $data['payment_method'] ?? 'cash';
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : $author->branch_id;

            $transfer = Transfer::create([
                'transfer_number' => Transfer::nextTransferNumber($branchId),
                'transfer_type' => $transferType,
                'date' => $data['date'] ?? now()->toDateString(),
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'company_card_id' => $companyCardId,
                'branch_id' => $branchId,
                'created_by_id' => $author->id,
                'amount' => $data['amount'],
                'original_amount' => $data['amount'],
                'payment_method' => $paymentMethod,
                'reference_number' => $data['reference_number'] ?? null,
                'status' => $status,
                'approved_by_id' => $status === 'approved' ? $author->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === 'approved') {
                $this->moveCash($transfer);
            }

            $cardLabel = $isCardBillPayment ? (CompanyCard::find($companyCardId)?->displayLabel() ?? 'Company Card') : null;

            AuditService::log(
                'created',
                $transfer,
                match (true) {
                    $isCardBillPayment => ($status === 'approved' ? 'Recorded' : 'Submitted')." credit card bill payment of AED {$transfer->amount} for {$cardLabel} ({$transfer->transfer_number})",
                    $isCashAllocation => "Allocated AED {$transfer->amount} from Main Float / Company to {$transfer->toUser->name} ({$transfer->transfer_number}); pending receipt",
                    default => "Submitted internal transfer {$transfer->transfer_number} of AED {$transfer->amount}",
                },
                null,
                ['status' => $status, 'role' => $author->role_label, 'remarks' => $transfer->notes],
                $author->id
            );

            return $transfer;
        });

        if ($transfer->status === 'approved') {
            ZohoService::dispatchEntitySync(SyncTransferToZohoJob::class, $transfer);
        }

        if ($transfer->status === 'pending' && ($transfer->isEngineerToEngineer() || $transfer->isCashAllocation()) && $transfer->toUser) {
            $transfer->toUser->notify(new TransferApprovalRequestedNotification($transfer));
        }

        return $transfer;
    }

    /**
     * Approval of a pending transfer. When the receiving user (or Accounts/Admin) approves,
     * it moves directly to approved and updates both balances immediately without requiring
     * the sender to already hold cash in hand.
     */
    public function approveTransfer(Transfer $transfer, User $approver, ?string $remarks = null): Transfer
    {
        $isPeerTransfer = $transfer->isEngineerToEngineer();
        $isCashAllocation = $transfer->isCashAllocation();
        $isCardPayment = $transfer->isCardBillPayment();
        $isReceiverApproving = ! $isCardPayment && (int) $approver->id === (int) $transfer->to_user_id;

        $transfer = DB::transaction(function () use ($transfer, $approver, $remarks, $isPeerTransfer, $isCashAllocation, $isReceiverApproving) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, ['pending']);

            $transfer->update(array_merge([
                'status' => 'approved',
                'approved_by_id' => $approver->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ], ($isCashAllocation || $isReceiverApproving) ? [
                // Record when the recipient confirmed receipt/approval
                'receiver_approved_by_id' => $approver->id,
                'receiver_approved_at' => now(),
            ] : []));

            $this->moveCash($transfer);

            $this->logDecision('approved', $transfer, $approver, $previousStatus, $remarks, $isCashAllocation
                ? "Confirmed receipt of AED {$transfer->amount} ({$transfer->transfer_number}); added to petty cash balance"
                : ($isReceiverApproving
                    ? "Receiver approved transfer {$transfer->transfer_number} of AED {$transfer->amount}; cash balances updated"
                    : "Approved transfer {$transfer->transfer_number} of AED {$transfer->amount}"));

            return $transfer;
        });

        ZohoService::dispatchEntitySync(SyncTransferToZohoJob::class, $transfer);

        if ($isCashAllocation) {
            $transfer->load(['approvedBy', 'createdBy']);
            $transfer->createdBy?->notify(new TransferDecidedNotification($transfer));
        }

        if ($isPeerTransfer) {
            $transfer->load('approvedBy');
            if ((int) $transfer->from_user_id !== (int) $approver->id) {
                $transfer->fromUser?->notify(new TransferDecidedNotification($transfer));
            }
            if ((int) $transfer->to_user_id !== (int) $approver->id) {
                $transfer->toUser?->notify(new TransferDecidedNotification($transfer));
            }
        }

        if ($isCardPayment && $transfer->created_by_id && (int) $transfer->created_by_id !== (int) $approver->id) {
            $transfer->load(['approvedBy', 'createdBy', 'companyCard']);
            $transfer->createdBy?->notify(new TransferDecidedNotification($transfer));
        }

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

            if ($difference < 0 && $transfer->to_user_id && $transfer->toUser) {
                $this->ensureCashAvailable($transfer->toUser, -$difference, 'return the reduced amount');
            }

            if ($transfer->to_user_id) {
                User::whereKey($transfer->to_user_id)->increment('cash_balance', $difference);
            }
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

        if ($transfer->isCardBillPayment() && $transfer->created_by_id && (int) $transfer->created_by_id !== (int) $approver->id) {
            $transfer->load(['approvedBy', 'createdBy', 'companyCard']);
            $transfer->createdBy?->notify(new TransferDecidedNotification($transfer));
        }

        return $transfer;
    }

    /**
     * Credit the receiver and, when the sender is an engineer, debit the sender — by the final amount.
     */
    private function moveCash(Transfer $transfer): void
    {
        if ($transfer->to_user_id) {
            User::whereKey($transfer->to_user_id)->increment('cash_balance', $transfer->amount);
        }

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

    /**
     * Correct a rejected internal transfer and resubmit it for approval.
     *
     * @param  array<string, mixed>  $data
     */
    public function resubmitTransfer(Transfer $transfer, array $data, User $editor): Transfer
    {
        $transfer = DB::transaction(function () use ($transfer, $data, $editor) {
            $previousStatus = $this->lockAndEnsureStatus($transfer, ['rejected']);
            $previousAmount = (float) $transfer->amount;
            $newAmount = (float) $data['amount'];

            $transfer->forceFill([
                'to_user_id' => $transfer->isCardBillPayment() ? null : ($data['to_user_id'] ?? $transfer->to_user_id),
                'company_card_id' => $transfer->isCardBillPayment() ? ($data['company_card_id'] ?? $transfer->company_card_id) : null,
                'date' => $data['date'] ?? $transfer->date,
                'amount' => $newAmount,
                'original_amount' => $newAmount,
                'payment_method' => $transfer->isCardBillPayment() ? 'cash' : ($data['payment_method'] ?? $transfer->payment_method),
                'reference_number' => array_key_exists('reference_number', $data) ? $data['reference_number'] : $transfer->reference_number,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $transfer->notes,
                'status' => 'pending',
                'rejection_reason' => null,
                'approved_by_id' => null,
                'approved_at' => null,
                'receiver_approved_by_id' => null,
                'receiver_approved_at' => null,
                'verification_remarks' => null,
                'correction_reason' => null,
                'corrected_by_id' => null,
                'corrected_at' => null,
                // Reset the 24-hour approval clock upon resubmission.
                'created_at' => now(),
            ])->save();

            $transfer->refresh();

            $this->logDecision(
                'resubmitted',
                $transfer,
                $editor,
                $previousStatus,
                $data['notes'] ?? null,
                sprintf(
                    'Corrected and resubmitted transfer %s for AED %s (was AED %s)',
                    $transfer->transfer_number,
                    number_format($newAmount, 2),
                    number_format($previousAmount, 2)
                ),
                ['amount' => $previousAmount],
                ['amount' => $newAmount]
            );

            return $transfer;
        });

        if ($transfer->isEngineerToEngineer() || $transfer->isCashAllocation()) {
            $transfer->toUser?->notify(new TransferApprovalRequestedNotification($transfer));
        }

        return $transfer;
    }
}
