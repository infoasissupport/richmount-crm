<?php

namespace App\Http\Controllers;

use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
{
    /**
     * Display a listing of branches and branch engineers.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authorize('viewAny', Branch::class);

        $branchSearch = trim((string) $request->query('branch_search', ''));
        $branchStatus = (string) $request->query('branch_status', '');
        $engineerSearch = trim((string) $request->query('engineer_search', ''));
        $engineerBranch = (string) $request->query('engineer_branch', '');

        $branches = Branch::withCount(['users', 'engineers'])
            ->when($branchSearch !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('code', 'like', "%{$branchSearch}%")
                ->orWhere('name', 'like', "%{$branchSearch}%")
                ->orWhere('address', 'like', "%{$branchSearch}%")
                ->orWhere('trn_number', 'like', "%{$branchSearch}%")))
            ->when(in_array($branchStatus, ['active', 'inactive'], true), fn ($query) => $query->where('is_active', $branchStatus === 'active'))
            ->latest();

        $engineers = User::where('role_name', 'engineer')
            ->with('branch')
            ->when($engineerSearch !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', "%{$engineerSearch}%")
                ->orWhere('email', 'like', "%{$engineerSearch}%")
                ->orWhere('phone', 'like', "%{$engineerSearch}%")
                ->orWhere('engineer_code', 'like', "%{$engineerSearch}%")))
            ->when($engineerBranch === 'none', fn ($query) => $query->whereNull('branch_id'))
            ->when(ctype_digit($engineerBranch), fn ($query) => $query->where('branch_id', (int) $engineerBranch))
            ->orderBy('id');

        $branchOptions = Branch::orderBy('name')->get(['id', 'name']);

        if ($request->wantsJson()) {
            return response()->json([
                'branches' => $branches->get(),
                'engineers' => $engineers->get(),
            ]);
        }

        $branches = $branches->paginate(10, ['*'], 'branch_page')->withQueryString()->fragment('branchesTable');
        $engineers = $engineers->paginate(10, ['*'], 'engineer_page')->withQueryString()->fragment('engineersTable');

        return view('branches.index', compact('branches', 'engineers', 'branchOptions', 'branchSearch', 'branchStatus', 'engineerSearch', 'engineerBranch'));
    }

    /**
     * Store a newly created branch.
     */
    public function store(StoreBranchRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $validated['number_prefix'] = strtoupper(trim((string) ($validated['number_prefix'] ?? ''))) ?: strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $branch = Branch::create($validated);

        AuditService::log('created', $branch, "Created branch {$branch->name} ({$branch->code})", null, $branch->toArray());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Branch {$branch->name} created.",
                'branch' => $branch,
            ], 201);
        }

        return redirect()->route('branches.index')->with('toast_success', "Branch {$branch->name} created successfully.");
    }

    /**
     * Update the specified branch.
     */
    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $old = $branch->toArray();
        $validated = $request->validated();
        $validated['number_prefix'] = strtoupper(trim((string) ($validated['number_prefix'] ?? ''))) ?: strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $validated['code']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $branch->update($validated);

        AuditService::log('updated', $branch, "Updated branch {$branch->name}", $old, $branch->fresh()->toArray());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Branch {$branch->name} updated.",
                'branch' => $branch->fresh(),
            ]);
        }

        return redirect()->route('branches.index')->with('toast_success', "Branch {$branch->name} updated successfully.");
    }

    /**
     * Remove the specified branch.
     */
    public function destroy(Request $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $branch);

        if ($branch->users()->count() > 0) {
            $msg = "Cannot delete branch {$branch->name} because active users are assigned to it.";
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->route('branches.index')->with('toast_error', $msg);
        }

        $name = $branch->name;
        $old = $branch->toArray();
        $branch->delete();

        AuditService::log('deleted', $branch, "Deleted branch {$name}", $old, null);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Branch {$name} deleted.",
            ]);
        }

        return redirect()->route('branches.index')->with('toast_info', "Branch {$name} deleted.");
    }

    /**
     * Switch active branch scope for the current session.
     */
    public function switchBranch(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $branchId = $request->input('branch_id');

        if ($branchId === 'all') {
            if (! $user->all_branches && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
                return redirect()->back()->with('toast_error', 'You only have access to your assigned branch.');
            }
            session(['active_branch_id' => 'all']);
            $label = 'All Branches';
        } else {
            $branch = Branch::findOrFail($branchId);
            if (! $user->canAccessBranch($branch->id)) {
                return redirect()->back()->with('toast_error', 'Access denied to this branch.');
            }
            session(['active_branch_id' => $branch->id]);
            $label = $branch->name;
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'active_branch_id' => $branchId,
                'label' => $label,
            ]);
        }

        return redirect()->back()->with('toast_info', "Switched branch scope to {$label}.");
    }
}
