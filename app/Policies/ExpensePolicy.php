<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('expenses.view');
    }

    public function view(User $user, Expense $expense): bool
    {
        if (! $user->can('expenses.view')) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAccountant()) {
            return true;
        }

        if ($user->isEngineer() || $user->isEstimation()) {
            return $expense->user_id === $user->id;
        }

        return $user->all_branches
            || $expense->user_id === $user->id
            || ($user->can('expenses.approve') && $user->canAccessBranch($expense->branch_id));
    }

    public function create(User $user): bool
    {
        return $user->can('expenses.create');
    }

    public function approve(User $user, Expense $expense): bool
    {
        return $user->can('expenses.approve') && $expense->status === 'pending';
    }

    /**
     * Accounts can attach the scanned physical bill until the expense is confirmed.
     */
    public function attachPhysicalBill(User $user, Expense $expense): bool
    {
        return $user->can('expenses.approve') && $expense->verified_at === null;
    }

    /**
     * Accounts confirms the bill once it has been approved or rejected.
     */
    public function verify(User $user, Expense $expense): bool
    {
        return $user->can('expenses.approve')
            && in_array($expense->status, ['approved', 'rejected'], true)
            && $expense->verified_at === null;
    }

    /**
     * Pending expenses can be corrected by the approver or the submitter;
     * rejected expenses can be edited and resubmitted by the user who submitted them.
     */
    public function update(User $user, Expense $expense): bool
    {
        if ($expense->status === 'pending') {
            if ($user->isSuperAdmin() || $user->can('expenses.approve')) {
                return true;
            }

            return $user->can('expenses.create') && $expense->user_id === $user->id;
        }

        if ($expense->status === 'rejected') {
            return $user->can('expenses.create') && $expense->user_id === $user->id;
        }

        return false;
    }

    public function delete(User $user, Expense $expense): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $expense->user_id === $user->id && $expense->status === 'pending';
    }
}
