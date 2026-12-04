<?php

namespace App\Notifications;

use App\Models\Transfer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransferVerificationRequestedNotification extends Notification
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
        $sender = $this->transfer->fromUser?->name ?? 'Sender';
        $receiver = $this->transfer->toUser?->name ?? 'Receiver';

        return [
            'type' => 'transfer',
            'transfer_id' => $this->transfer->id,
            'transfer_number' => $this->transfer->transfer_number,
            'title' => "Transfer Needs Verification: {$this->transfer->transfer_number}",
            'text' => "{$sender} → {$receiver}, AED {$amount}. The receiver has accepted it; verify and give final approval.",
            'link' => route('finance.index', [], false).'#pendingTransfersTable',
            'created_at' => now()->toIso8601String(),
        ];
    }
}
