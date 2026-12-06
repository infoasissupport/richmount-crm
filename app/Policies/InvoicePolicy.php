<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('invoices.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->can('invoices.view')) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAccountant() || $user->all_branches) {
            return true;
        }

        return $invoice->branch_id === $user->branch_id;
    }

    public function create(User $user): bool
    {
        return $user->can('invoices.create');
    }

    /**
     * Edit an invoice: anyone who can raise invoices, on an invoice they can see.
     */
    public function update(User $user, Invoice $invoice): bool
    {
        return $user->can('invoices.create') && $this->view($user, $invoice);
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        return ($user->isAccountant() || $user->isSuperAdmin()) && $invoice->balance_due > 0;
    }
}
