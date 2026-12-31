<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class SettingController extends Controller
{
    /**
     * Display settings and preferences page.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        if (!$user->can('settings.view') && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized access to settings.');
        }

        $branchesCount = Branch::count();
        $auditCount = AuditLog::count();
        $quoteApprover = cache()->get('setting_quote_approver', 'estimation');
        $users = $user->isSuperAdmin()
            ? User::with('branch')->where('is_active', true)->get()
            : collect();

        return view('settings.index', compact('branchesCount', 'auditCount', 'quoteApprover', 'users'));
    }

    /**
     * Update quotation approver setting.
     */
    public function updateApprover(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (!$user->can('settings.edit') && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized to modify settings.');
        }

        $request->validate([
            'quote_approver' => 'required|in:estimation,admin',
        ]);

        cache()->forever('setting_quote_approver', $request->quote_approver);

        return back()->with('toast_success', 'Quotation approver setting updated successfully.');
    }
}
