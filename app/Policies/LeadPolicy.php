<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isAccountant()) {
            return false;
        }

        return $user->can('leads.view');
    }

    public function view(User $user, Lead $lead): bool
    {
        if ($user->isAccountant()) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->can('leads.view')) {
            if ($user->isEstimation()) {
                return $user->canAccessBranch($lead->branch_id);
            }
            if ($user->isEngineer()) {
                return $lead->assigned_engineer_id === $user->id
                    && $lead->status !== 'Closed'
                    && ! in_array($lead->stage, ['sent', 'awarded']);
            }

            return $user->canAccessBranch($lead->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('leads.create');
    }

    public function update(User $user, Lead $lead): bool
    {
        if (! $user->can('leads.edit')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isEstimation()) {
            return strtolower(trim((string) $lead->status)) === 'new'
                && $user->canAccessBranch($lead->branch_id);
        }

        if ($user->isEngineer()) {
            return $user->canAccessBranch($lead->branch_id);
        }

        return ! $lead->isClosed() && $user->canAccessBranch($lead->branch_id);
    }

    /**
     * Close a lead that can't be taken on (with a reason): estimation users (or custom roles with leads.edit)
     * in the lead's branch, and super admins, while it is still open (not already closed, won or awarded).
     */
    public function close(User $user, Lead $lead): bool
    {
        $isFinished = $lead->isClosed()
            || in_array(strtolower((string) $lead->status), ['won', 'awarded', 'lost'], true)
            || in_array($lead->stage, ['awarded', 'project'], true);
        if ($isFinished) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isEstimation()) {
            return $user->canAccessBranch($lead->branch_id);
        }

        return $user->isCustomRole() && $user->can('leads.edit') && $user->canAccessBranch($lead->branch_id);
    }

    public function assign(User $user, Lead $lead): bool
    {
        if (! $user->can('leads.assign')) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->canAccessBranch($lead->branch_id);
    }

    public function delete(User $user, Lead $lead): bool
    {
        if (! $user->can('leads.delete') || $lead->quotations()->count() > 0) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->canAccessBranch($lead->branch_id);
    }

    /**
     * Adding a note or comment: only the project engineer who can open the lead.
     */
    public function comment(User $user, Lead $lead): bool
    {
        return $user->isEngineer() && $this->view($user, $lead);
    }
}
