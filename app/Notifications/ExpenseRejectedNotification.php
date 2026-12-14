<?php

namespace App\Notifications;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ExpenseRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Expense $expense,
        public User $rejector,
        public string $reason
    ) {}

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
        $amount = number_format((float) $this->expense->grand_total, 2);
        $target = $this->expense->vendor_name
            ?: ($this->expense->project?->project_number ?: 'Expense');

        return [
            'type' => 'expense',
            'expense_id' => $this->expense->id,
            'expense_number' => $this->expense->expense_number,
            'title' => "Expense Rejected: {$this->expense->expense_number}",
            'text' => "Expense {$this->expense->expense_number} ({$target}, AED {$amount}) was rejected by {$this->rejector->name}: {$this->reason}",
            'link' => route('expenses.index', ['tab' => 'rejected'], false).'#expensesTable',
            'rejected_by' => $this->rejector->name,
            'reason' => $this->reason,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
