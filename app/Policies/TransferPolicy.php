<?php

namespace App\Policies;

use App\Models\Transfer;
use App\Models\User;

class TransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('transfers.view');
    }

    public function view(User $user, Transfer $transfer): bool
    {
        if (!$user->can('transfers.view')) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAccountant()) {
            return true;
        }

        if ($user->isEngineer() || $user->isEstimation()) {
            return $transfer->to_user_id === $user->id || $transfer->from_user_id === $user->id;
        }

        return $user->all_branches
            || $transfer->to_user_id === $user->id
            || $transfer->from_user_id === $user->id
            || ($user->can('transfers.approve') && $user->canAccessBranch($transfer->branch_id));
    }

    public function create(User $user): bool
    {
        return $user->can('transfers.create');
    }

    /**
     * Accounts may adjust pending company-float transfers. Engineer-to-engineer transfers are corrected
     * only through Accountant verification, and every transfer is locked once approved.
     */
    public function update(User $user, Transfer $transfer): bool
    {
        return $user->can('transfers.edit')
            && $transfer->status === 'pending'
            && !$transfer->isEngineerToEngineer();
    }

    /**
     * Approval of a pending transfer. A cash allocation is confirmed only by the engineer receiving it.
     * Otherwise Accounts (or an Admin with the permission) may approve, and so may the receiving
     * engineer of an engineer-to-engineer transfer.
     */
    public function approve(User $user, Transfer $transfer): bool
    {
        if ($transfer->status !== 'pending') {
            return false;
        }

        if ($transfer->isCashAllocation()) {
            return $transfer->to_user_id === $user->id;
        }

        if ($transfer->isEngineerToEngineer() && $transfer->to_user_id === $user->id) {
            return true;
        }

        return $user->can('transfers.approve');
    }

    /**
     * Accountant verification, optional amount correction and final approval
     * of an engineer-to-engineer transfer the receiver has already approved.
     */
    public function verify(User $user, Transfer $transfer): bool
    {
        return $transfer->status === Transfer::STATUS_RECEIVER_APPROVED
            && $user->can('transfers.approve');
    }

    /**
     * Approved transfers stay locked for normal editing; Accounts corrects them only through an
     * adjustment, which moves the difference and keeps the history.
     */
    public function adjust(User $user, Transfer $transfer): bool
    {
        return $transfer->status === 'approved' && $user->can('transfers.edit');
    }

    /**
     * Whoever may act on the transfer at its current stage may also reject it.
     */
    public function reject(User $user, Transfer $transfer): bool
    {
        return $this->approve($user, $transfer) || $this->verify($user, $transfer);
    }

    /**
     * Rejected transfers may be corrected and resubmitted for approval by their sender/creator
     * (or Super Admin / transfer editor for company allocations).
     */
    public function resubmit(User $user, Transfer $transfer): bool
    {
        if ($transfer->status !== 'rejected') {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($transfer->isCashAllocation()) {
            return $user->can('transfers.edit')
                || ($user->can('transfers.create') && (int) $transfer->created_by_id === (int) $user->id);
        }

        return $user->can('transfers.create')
            && ((int) $transfer->from_user_id === (int) $user->id || (int) $transfer->created_by_id === (int) $user->id);
    }
}
