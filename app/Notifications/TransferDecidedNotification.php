<?php

namespace App\Notifications;

use App\Models\Transfer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Tells the engineers on an engineer-to-engineer transfer what happened at each stage, and the
 * Accountant whether the engineer confirmed or rejected a cash allocation.
 */
class TransferDecidedNotification extends Notification
{
    use Queueable;

    public function __construct(public Transfer $transfer, public bool $adjusted = false) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $transfer = $this->transfer;
        $amount = number_format((float) $transfer->amount, 2);
        $number = $transfer->transfer_number;

        [$title, $text] = $this->adjusted ? [
            "Transfer Adjusted: {$number}",
            "Accountant {$transfer->correctedBy?->name} adjusted this transfer to AED {$amount}: {$transfer->correction_reason}. Cash balances have been updated by the difference.",
        ] : ($transfer->isCardBillPayment() ? match ($transfer->status) {
            'approved' => [
                "Credit Card Payment Approved: {$number}",
                ($transfer->approvedBy?->name ?? 'Accounts')." approved your credit card bill payment of AED {$amount} for {$transfer->recipientLabel()}.",
            ],
            default => [
                "Credit Card Payment Rejected: {$number}",
                ($transfer->approvedBy?->name ?? 'Accounts')." rejected the credit card bill payment of AED {$amount} for {$transfer->recipientLabel()}: {$transfer->rejection_reason}.",
            ],
        } : ($transfer->isCashAllocation() ? match ($transfer->status) {
            'approved' => [
                "Cash Received: {$number}",
                ($transfer->toUser?->name ?? 'The engineer')." confirmed receipt of AED {$amount}. It has been added to their petty cash balance.",
            ],
            default => [
                "Cash Allocation Rejected: {$number}",
                ($transfer->toUser?->name ?? 'The engineer')." rejected the cash allocation of AED {$amount}: {$transfer->rejection_reason}. Their balance is unchanged.",
            ],
        } : match ($transfer->status) {
            Transfer::STATUS_RECEIVER_APPROVED => [
                "Transfer Accepted: {$number}",
                ($transfer->receiverApprovedBy?->name ?? 'The receiver')." accepted your transfer of AED {$amount}. It is now awaiting Accountant verification.",
            ],
            'approved' => [
                "Transfer Approved: {$number}",
                trim(($transfer->approvedBy?->role_label ? "{$transfer->approvedBy->role_label} " : '').($transfer->approvedBy?->name ?? 'Approver'))
                    ." approved transfer of AED {$amount}"
                    .($transfer->wasCorrected() ? ' (corrected from AED '.number_format((float) $transfer->original_amount, 2).": {$transfer->correction_reason})" : '')
                    .'. Cash balances have been updated.',
            ],
            default => [
                "Transfer Rejected: {$number}",
                ($transfer->approvedBy?->name ?? 'The approver')." rejected the transfer of AED {$amount}: {$transfer->rejection_reason}. Balances are unchanged.",
            ],
        }));

        return [
            'type' => 'transfer',
            'transfer_id' => $transfer->id,
            'transfer_number' => $number,
            'title' => $title,
            'text' => $text,
            'link' => route('expenses.index', [], false).'#transfersTable',
            'created_at' => now()->toIso8601String(),
        ];
    }
}
