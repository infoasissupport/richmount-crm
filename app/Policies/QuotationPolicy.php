<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('quotes.view');
    }

    public function view(User $user, Quotation $quote): bool
    {
        if ($user->can('quotes.view')) {
            if ($user->isSuperAdmin()) {
                return true;
            }
            if ($user->isAccountant()) {
                return in_array($quote->status, ['approved', 'awarded'], true);
            }
            if ($user->isEstimation()) {
                return $user->canAccessBranch($quote->branch_id);
            }
            if ($user->isEngineer()) {
                return $quote->prepared_by_id === $user->id
                    || ($quote->lead && $quote->lead->assigned_engineer_id === $user->id);
            }

            return $user->canAccessBranch($quote->branch_id);
        }

        return false;
    }

    /**
     * The PDF and its preview page are also open to the engineer of the quotation's project, who may differ from the lead's engineer.
     */
    public function downloadPdf(User $user, Quotation $quote): bool
    {
        return $this->view($user, $quote)
            || ($user->isEngineer() && $user->can('quotes.view') && $quote->project?->engineer_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->can('quotes.create');
    }

    public function update(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.edit')) {
            return false;
        }

        // Super Admin can edit anytime before awarded
        if ($user->isSuperAdmin()) {
            return $quote->status !== 'awarded';
        }

        // Estimation User can edit within their branch anytime before awarded
        if ($user->isEstimation()) {
            return $user->canAccessBranch($quote->branch_id) && $quote->status !== 'awarded';
        }

        // Engineer can only edit draft or rejected quotes prepared by them
        if ($user->isEngineer()) {
            return in_array($quote->status, ['draft', 'rejected']) && $quote->prepared_by_id === $user->id;
        }

        return $user->canAccessBranch($quote->branch_id) && $quote->status !== 'awarded';
    }

    /**
     * A project engineer can delete their own draft. Numbered drafts are revisions of a quotation
     * already sent to the client, opened by the office, so they can't be deleted.
     */
    public function delete(User $user, Quotation $quote): bool
    {
        return $user->isEngineer()
            && $user->can('quotes.edit')
            && $quote->status === 'draft'
            && $quote->quote_number === null
            && $quote->prepared_by_id === $user->id;
    }

    public function submit(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.submit') || ! in_array($quote->status, ['draft', 'rejected'])) {
            return false;
        }

        if ($user->isEngineer()) {
            return $quote->prepared_by_id === $user->id;
        }

        return $user->canAccessBranch($quote->branch_id);
    }

    public function approve(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.approve') || ! in_array($quote->status, ['pending', 'draft', 'rejected'], true)) {
            return false;
        }

        return $user->canAccessBranch($quote->branch_id);
    }

    public function reject(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.approve') || $quote->status !== 'pending') {
            return false;
        }

        return $user->canAccessBranch($quote->branch_id);
    }

    public function send(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.send') || ! in_array($quote->status, ['approved', 'draft'])) {
            return false;
        }

        return $user->canAccessBranch($quote->branch_id);
    }

    public function award(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.award') || ! in_array($quote->status, ['sent', 'approved'])) {
            return false;
        }

        return $user->canAccessBranch($quote->branch_id);
    }

    public function reopen(User $user, Quotation $quote): bool
    {
        if (! $user->can('quotes.edit') || ! in_array($quote->status, ['approved', 'sent'])) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return ($user->isEstimation() || $user->isCustomRole()) && $user->canAccessBranch($quote->branch_id);
    }
}
