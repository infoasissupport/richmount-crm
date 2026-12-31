<?php

namespace App\Http\Middleware;

use App\Models\Transfer;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePendingTransferLock
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasOverduePendingTransfer()) {
            return $next($request);
        }

        if ($this->isAllowedWhileLocked($request, $user)) {
            return $next($request);
        }

        $numbers = $user->overduePendingTransfers()->pluck('transfer_number')->implode(', ');
        $message = "Other actions are locked because pending internal transfer ({$numbers}) was not accepted within 24 hours. Approve or reject it in Expenses -> Internal Transfers to unlock.";

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => $message,
            ], 423);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->to(route('expenses.index').'#transfersTable')
                ->with('transfer_lock_notice', $message);
        }

        abort(423, $message);
    }

    private function isAllowedWhileLocked(Request $request, User $user): bool
    {
        if ($request->is('api/*')) {
            if ($request->is('api/v1/auth/logout') || ($request->isMethod('GET') && $request->is('api/v1/user/me'))) {
                return true;
            }

            if ($request->is('api/v1/notifications*')) {
                return true;
            }

            if ($request->isMethod('GET') && (
                $request->is('api/v1/expenses')
                || $request->is('api/v1/expenses/meta')
                || $request->is('api/v1/expenses/ledger')
                || $request->is('api/v1/transfers')
            )) {
                return true;
            }

            if ($request->is('api/v1/transfers/*/approve') || $request->is('api/v1/transfers/*/reject')) {
                return $this->isOwnPendingIncomingTransfer($request->route('transfer'), $user);
            }

            return false;
        }

        if ($request->routeIs('logout', 'auth.switch-user', 'auth.switch-back', 'notifications.*')) {
            return true;
        }

        if ($request->isMethod('GET') && $request->routeIs('expenses.index', 'expenses.ledger')) {
            return true;
        }

        if ($request->routeIs('finance.transfers.approve', 'finance.transfers.reject')) {
            return $this->isOwnPendingIncomingTransfer($request->route('transfer'), $user);
        }

        return false;
    }

    private function isOwnPendingIncomingTransfer(mixed $transfer, User $user): bool
    {
        if (! $transfer instanceof Transfer) {
            return false;
        }

        return $transfer->status === 'pending'
            && (int) $transfer->to_user_id === (int) $user->id
            && ($transfer->from_user_id === null || (int) $transfer->from_user_id !== (int) $user->id);
    }
}
