<?php

namespace App\Notifications;

use App\Models\Transfer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransferApprovalRequestedNotification extends Notification
{
    use Queueable;

    public function __construct(public Transfer $transfer) {}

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
        $amount = number_format((float) $this->transfer->amount, 2);
        $number = $this->transfer->transfer_number;

        [$title, $text] = $this->transfer->isCashAllocation() ? [
            "Cash Allocation Awaiting Your Confirmation: {$number}",
            ($this->transfer->createdBy?->name ?? 'Accounts')." allocated AED {$amount} to you from Main Float / Company. Confirm receipt to add it to your petty cash, or reject it.",
        ] : [
            "Transfer Awaiting Your Approval: {$number}",
            ($this->transfer->fromUser?->name ?? 'An engineer')." sent you AED {$amount}. Approve or reject it to update both cash balances.",
        ];

        return [
            'type' => 'transfer',
            'transfer_id' => $this->transfer->id,
            'transfer_number' => $number,
            'title' => $title,
            'text' => $text,
            'link' => route('expenses.index', [], false).'#transfersTable',
            'created_at' => now()->toIso8601String(),
        ];
    }
}
