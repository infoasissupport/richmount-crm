<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboardService) {}

    /**
     * Show the main application dashboard with real database aggregates.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $period = $request->get('period', 'month');
        $pipelinePeriod = $request->get('pipeline_period', '30');

        $kpis = $this->dashboardService->getKpis($user, $period);
        $pipeline = $this->dashboardService->getPipeline($user, $pipelinePeriod);
        $recentLeads = $this->dashboardService->getRecentLeads($user, $request->only(['search', 'status', 'period', 'lead_sort']));
        // The Accountant's dashboard lists only awarded (won) quotations
        $awardedQuotations = $user->isAccountant()
            ? $this->dashboardService->getRecentQuotations($user, ['status' => 'awarded'] + $request->only(['search', 'period', 'quote_sort']))
            : null;
        // The Site in Charge's dashboard lists only the active projects (the same ones its first card counts)
        $activeProjects = $user->isSiteInCharge()
            ? Project::accessibleBy($user)->whereIn('status', ['open', 'inprogress'])
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%'.trim((string) $request->query('search')).'%';
                    $q->where(fn ($sq) => $sq->where('name', 'like', $term)->orWhere('client_name', 'like', $term));
                })
                ->latest()
                ->paginate(15)
            : null;
        $branches = Branch::active()->get();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => [
                    // the web dashboard's blank placeholder card is left out of the API
                    'kpis' => array_values(array_filter($kpis, fn (array $kpi): bool => empty($kpi['placeholder']))),
                    'pipeline' => $pipeline,
                    'recent_leads' => $recentLeads,
                    'recent_quotations' => $user->isAccountant()
                        ? $this->dashboardService->getRecentQuotations($user, $request->only(['search', 'status', 'period']))
                        : null,
                ],
            ]);
        }

        // data for the shared New / Edit Lead modal (only loaded for users who can use it)
        $engineers = collect();
        $clientNames = collect();
        $nextLeadNumber = null;
        $nextLeadNumbersByBranch = collect();
        if ($user->can('leads.create') || $user->can('leads.edit')) {
            $engineers = User::where('role_name', 'engineer')->with('branch')->get();
            $clientNames = Lead::accessibleBy($user)->distinct()->pluck('company_name')->filter()->values();
            $sessionBranch = session('active_branch_id');
            $defaultBranchId = is_numeric($sessionBranch) && $user->canAccessBranch((int) $sessionBranch)
                ? (int) $sessionBranch
                : $user->branch_id;
            $nextLeadNumber = Lead::nextLeadNumber($defaultBranchId);
            $nextLeadNumbersByBranch = $branches->mapWithKeys(fn (Branch $b) => [$b->id => Lead::nextLeadNumber($b->id)]);
        }

        // leads for the "Create quotation" popup (New Lead ▾ menu)
        $availableLeads = $user->can('quotes.create') ? Lead::accessibleBy($user)->quotable()->get() : collect();

        return view('dashboard.index', compact(
            'user',
            'branches',
            'kpis',
            'pipeline',
            'recentLeads',
            'awardedQuotations',
            'activeProjects',
            'period',
            'pipelinePeriod',
            'engineers',
            'clientNames',
            'nextLeadNumber',
            'nextLeadNumbersByBranch',
            'availableLeads'
        ));
    }
}
