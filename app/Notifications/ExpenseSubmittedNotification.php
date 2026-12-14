<?php

namespace App\Notifications;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ExpenseSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Expense $expense,
        public User $author,
        public bool $resubmitted = false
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

        $title = $this->resubmitted
            ? "Expense Resubmitted: {$this->expense->expense_number}"
            : "New Expense Submitted: {$this->expense->expense_number}";

        $text = $this->resubmitted
            ? "Expense {$this->expense->expense_number} ({$target}, AED {$amount}) was updated and resubmitted by {$this->author->name} for approval."
            : "Expense {$this->expense->expense_number} ({$target}, AED {$amount}) submitted by {$this->author->name} for approval.";

        return [
            'type' => 'expense',
            'expense_id' => $this->expense->id,
            'expense_number' => $this->expense->expense_number,
            'title' => $title,
            'text' => $text,
            'link' => route('expenses.index', [], false).'#pendingExpensesTable',
            'submitted_by' => $this->author->name,
            'resubmitted' => $this->resubmitted,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
