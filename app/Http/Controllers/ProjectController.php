<?php

namespace App\Http\Controllers;

use App\Http\Requests\Project\CompleteWorkRequest;
use App\Http\Requests\Project\RecordClientPoRequest;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Jobs\SyncProjectToZohoJob;
use App\Models\Branch;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\AuditService;
use App\Services\ExpenseService;
use App\Services\ProjectService;
use App\Services\ZohoService;
use App\Support\DateSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(
        protected ProjectService $projectService,
        protected ExpenseService $expenseService
    ) {}

    /**
     * Display a listing of projects and activation board.
     */
    public function index(Request $request): View|JsonResponse
    {
        $this->authorize('viewAny', Project::class);
        $user = $request->user();

        $tab = $request->get('tab', 'all');

        // 1. Projects Query
        $projectsQuery = Project::accessibleBy($user)
            ->with(['branch', 'assignedEngineer', 'quotation', 'lead'])
            // the engineer's row menu checks who may download each project's quotation
            ->when($user->isEngineer() && ! $request->wantsJson(), fn ($q) => $q->with(['quotation.lead', 'quotation.project']))
            ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['open', 'inprogress']))
            ->when(! in_array($tab, ['all', 'active'], true), fn ($q) => $q->where('status', $tab))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($sq) use ($term) {
                    $sq->where('project_number', 'like', $term)
                        ->orWhere('name', 'like', $term)
                        ->orWhere('client_name', 'like', $term)
                        ->orWhere('client_po_number', 'like', $term);
                });
            })
            ->latest();

        $projects = $projectsQuery->paginate(15);

        if ($user->isSiteInCharge() && ! $request->wantsJson()) {
            $activeCount = Project::accessibleBy($user)->whereIn('status', ['open', 'inprogress'])->count();

            return view('projects.site-list', compact('projects', 'tab', 'activeCount'));
        }

        // 2. Awaiting Activation (filtered by its own await_search / await_stage / await_branch):
        $awaitSearch = trim((string) $request->get('await_search', ''));
        $awaitStage = in_array($request->get('await_stage'), ['awarded', 'popending'], true) ? $request->get('await_stage') : 'all';
        $awaitBranch = $request->integer('await_branch') ?: null;
        $awaitTerm = '%'.$awaitSearch.'%';

        // (a) Awarded quotes without project
        $awardedBaseQuery = Quotation::accessibleBy($user)
            ->where('status', 'awarded')
            ->whereDoesntHave('project');

        $awardedWithoutProject = $awaitStage === 'popending'
            ? new Collection
            : (clone $awardedBaseQuery)
                ->with(['lead', 'branch'])
                ->when($awaitBranch, fn ($q) => $q->where('branch_id', $awaitBranch))
                ->when($awaitSearch !== '', function ($q) use ($awaitTerm) {
                    $q->where(function ($sq) use ($awaitTerm) {
                        $sq->where('quote_number', 'like', $awaitTerm)
                            ->orWhereHas('lead', fn ($lq) => $lq->where('company_name', 'like', $awaitTerm)
                                ->orWhere('subject', 'like', $awaitTerm));
                    });
                })
                ->get();

        // the Since arrows sort awarded quotes and PO-pending projects each in their own group
        $sinceSort = DateSort::direction('since_sort', null);
        if ($sinceSort) {
            $awardedWithoutProject = $awardedWithoutProject
                ->sortBy(fn (Quotation $quote) => Carbon::parse($quote->award_date ?? $quote->updated_at)->toDateString(), SORT_STRING, $sinceSort === 'desc')
                ->values();
        }

        // (b) Projects waiting for PO
        $projectsAwaitingPoBaseQuery = Project::accessibleBy($user)->where('status', 'popending');

        $projectsAwaitingPoQuery = (clone $projectsAwaitingPoBaseQuery)
            ->with(['lead', 'quotation', 'branch'])
            ->when($awaitStage === 'awarded', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($awaitBranch, fn ($q) => $q->where('branch_id', $awaitBranch))
            ->when($awaitSearch !== '', function ($q) use ($awaitTerm) {
                $q->where(function ($sq) use ($awaitTerm) {
                    $sq->where('project_number', 'like', $awaitTerm)
                        ->orWhere('name', 'like', $awaitTerm)
                        ->orWhere('client_name', 'like', $awaitTerm);
                });
            })
            ->when($sinceSort, fn ($q) => $q->orderBy('created_at', $sinceSort)->orderBy('id', $sinceSort), fn ($q) => $q->latest());

        $awaitingPager = null;
        if ($request->wantsJson()) {
            $projectsAwaitingPo = $projectsAwaitingPoQuery->get();
        } else {
            [$awardedWithoutProject, $projectsAwaitingPo, $awaitingPager] = $this->paginateAwaitingRows(
                $request,
                $awardedWithoutProject,
                $projectsAwaitingPoQuery
            );
        }

        // 3. KPIs (never narrowed by the awaiting-table filters)
        $baseKpi = Project::accessibleBy($user);
        $kpis = [
            'active_projects' => (clone $baseKpi)->whereIn('status', ['open', 'inprogress'])->count(),
            'awaiting_activation' => $awardedBaseQuery->count() + $projectsAwaitingPoBaseQuery->count(),
            'completed_projects' => (clone $baseKpi)->whereIn('status', ['completed', 'closed'])->count(),
            'total_invoiced' => (clone $baseKpi)->with('invoices')->get()->sum(fn ($p) => $p->totalInvoiced()),
        ];

        $branches = Branch::active()->get();
        $engineers = User::where('role_name', 'engineer')->get();

        if ($request->wantsJson()) {
            return response()->json([
                'kpis' => $kpis,
                'projects' => $projects,
                'awaiting_po' => $projectsAwaitingPo,
                'awarded_uninitiated' => $awardedWithoutProject,
            ]);
        }

        return view('projects.index', compact(
            'projects',
            'awardedWithoutProject',
            'projectsAwaitingPo',
            'kpis',
            'branches',
            'engineers',
            'tab',
            'awaitSearch',
            'awaitStage',
            'awaitBranch',
            'awaitingPager'
        ));
    }

    /**
     * Page the awaiting table as one list: awarded quotations first, then projects waiting for a PO.
     *
     * @param  Collection<int, Quotation>  $awardedQuotes
     * @param  Builder<Project>  $projectsAwaitingPoQuery
     * @return array{0: Collection<int, Quotation>, 1: Collection<int, Project>, 2: LengthAwarePaginator}
     */
    private function paginateAwaitingRows(Request $request, Collection $awardedQuotes, Builder $projectsAwaitingPoQuery): array
    {
        $perPage = 15;
        $pageName = 'awaiting_po_page';
        $page = max(1, $request->integer($pageName, 1));
        $offset = ($page - 1) * $perPage;

        $awardedCount = $awardedQuotes->count();
        $total = $awardedCount + (clone $projectsAwaitingPoQuery)->count();

        $awardedOnPage = $awardedQuotes->slice($offset, $perPage)->values();
        $projectSlots = $perPage - $awardedOnPage->count();
        $projectsOnPage = $projectSlots > 0
            ? $projectsAwaitingPoQuery->skip(max(0, $offset - $awardedCount))->take($projectSlots)->get()
            : new Collection;

        $pager = new LengthAwarePaginator(
            $awardedOnPage->concat($projectsOnPage),
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'pageName' => $pageName]
        );

        return [$awardedOnPage, $projectsOnPage, $pager];
    }

    /**
     * Store newly created project.
     */
    public function store(StoreProjectRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $poFile = $data['po_file'] ?? null;
        $projectDocuments = $data['project_documents'] ?? [];
        unset($data['po_file'], $data['project_documents'], $data['work_authorization']);

        if ($poFile) {
            $data['client_po_file'] = $poFile->store('project_po', 'public');
        }

        $project = $this->projectService->createProject($data, $request->user());

        if ($poFile) {
            $project->documents()->create([
                'file_name' => $poFile->getClientOriginalName(),
                'file_path' => $data['client_po_file'],
                'file_size' => $poFile->getSize(),
                'file_type' => $poFile->getClientMimeType(),
                'kind' => 'po',
                'uploaded_by_id' => $request->user()->id,
            ]);
        }

        foreach ($projectDocuments as $document) {
            $project->documents()->create([
                'file_name' => $document->getClientOriginalName(),
                'file_path' => $document->store('project_documents', 'public'),
                'file_size' => $document->getSize(),
                'file_type' => $document->getClientMimeType(),
                'kind' => 'general',
                'uploaded_by_id' => $request->user()->id,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Project {$project->project_number} created.",
                'project' => $project,
            ], 201);
        }

        return redirect()->route('projects.show', $project)->with('toast_success', "Project {$project->project_number} created.");
    }

    /**
     * Update editable project details.
     */
    public function update(Request $request, Project $project): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'client_name' => ['required', 'string', 'max:150'],
            'branch_id' => ['required', 'exists:branches,id'],
            'engineer_id' => ['nullable', 'exists:users,id'],
            'contract_value' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldValues = $project->only(array_keys($validated));
        $project->update($validated);
        $project->refresh();

        AuditService::log('updated', $project, "Updated project {$project->project_number}", $oldValues, $project->only(array_keys($validated)));

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Project {$project->project_number} updated.",
                'project' => $project,
            ]);
        }

        return redirect()->route('projects.index')->with('toast_success', "Project {$project->project_number} updated successfully.");
    }

    /**
     * Create project directly from an awarded quotation.
     */
    public function createFromQuote(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Project::class);

        $project = $this->projectService->createFromAwardedQuotation($quotation, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Project {$project->project_number} initiated from quotation {$quotation->quote_number}.",
                'project' => $project,
            ], 201);
        }

        return redirect()->route('projects.show', $project)->with('toast_success', "Project {$project->project_number} initiated.");
    }

    /**
     * Display the specified project.
     */
    public function show(Request $request, Project $project): View|JsonResponse
    {
        $this->authorize('view', $project);

        $project->load([
            'branch',
            'assignedEngineer',
            'lead',
            'quotation',
            'workCompletionCertificates.engineer',
        ]);

        if ($request->wantsJson()) {
            $project->load([
                'documents.uploadedBy',
                'activities.user',
                'purchaseOrders.preparedBy',
                'invoices.lineItems',
                'invoices.payments',
                'expenses' => fn ($q) => $q->whereNotIn('status', ['rejected', 'void'])->with('user'),
            ]);

            return response()->json($project);
        }

        $projectTotals = [
            'total_invoiced' => (float) $project->invoices()->whereNotIn('status', ['draft', 'void'])->sum('grand_total'),
            'total_expenses' => (float) $project->expenses()->where('status', 'approved')->sum('grand_total'),
            'sent_invoice_count' => $project->invoices()->where('status', 'sent')->count(),
        ];
        $vendorPurchaseOrders = $project->purchaseOrders()
            ->with('preparedBy')
            ->when(DateSort::direction('po_issue_sort', null), fn ($q, string $direction) => $q->reorder('po_date', $direction)->orderBy('id', $direction))
            // orders without a delivery date ("Standard") stay last
            ->when(DateSort::direction('po_delivery_sort', null), fn ($q, string $direction) => $q->reorder()->orderByRaw('delivery_date IS NULL')->orderBy('delivery_date', $direction)->orderBy('id', $direction))
            ->paginate(10, ['*'], 'vendor_pos_page');
        $expenseSearch = $request->query('expense_search');
        $expenseSearch = is_string($expenseSearch) ? trim($expenseSearch) : '';
        $expenseStatus = $request->query('expense_status');
        $expenseStatus = is_string($expenseStatus) && in_array($expenseStatus, ['pending', 'approved'], true)
            ? $expenseStatus
            : '';

        $projectExpensesQuery = $project->expenses()
            ->whereNotIn('status', ['rejected', 'void'])
            ->with(['user', 'vehicle'])
            ->when($expenseStatus !== '', fn ($query) => $query->where('status', $expenseStatus))
            ->when($expenseSearch !== '', function ($query) use ($expenseSearch) {
                $query->where(function ($query) use ($expenseSearch) {
                    $query->where('expense_number', 'like', "%{$expenseSearch}%")
                        ->orWhere('category', 'like', "%{$expenseSearch}%")
                        ->orWhere('vendor_name', 'like', "%{$expenseSearch}%")
                        ->orWhere('description', 'like', "%{$expenseSearch}%");
                });
            })
            ->when(DateSort::direction('project_expense_sort', null), fn ($query, string $direction) => $query->reorder('date', $direction)->orderBy('id', $direction));
        // accounts can click a row to see the full expense
        $canViewExpenseDetails = $request->user()->isAccountant() || $request->user()->isSuperAdmin();
        $projectExpenses = $projectExpensesQuery
            ->when($canViewExpenseDetails, fn ($query) => $query->with(['project', 'branch', 'companyCard', 'items', 'approvedBy', 'verifiedBy']))
            ->paginate(10, ['*'], 'project_expenses_page');
        $projectInvoices = $project->invoices()
            ->with(['lineItems', 'payments'])
            ->paginate(10, ['*'], 'project_invoices_page');
        $vehicles = Vehicle::active()->orderBy('registration_number')->get();
        $vendors = $this->expenseService->vendorOptionsFor($request->user());
        // vendor list for the Create Vendor PO popup
        $poVendors = $this->expenseService->poVendorOptionsFor($request->user());

        return view('projects.show', compact(
            'project',
            'projectTotals',
            'vendorPurchaseOrders',
            'projectExpenses',
            'canViewExpenseDetails',
            'projectInvoices',
            'vehicles',
            'vendors',
            'poVendors',
            'expenseSearch',
            'expenseStatus'
        ));
    }

    /**
     * Open / activate project without a PO (PO to follow).
     */
    public function openProject(Project $project, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('open', $project);

        $this->projectService->updateStatus($project, 'open', null, $request->user());

        ZohoService::dispatchEntitySync(SyncProjectToZohoJob::class, $project);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Project {$project->project_number} is now Open. Client PO can be added at any time.",
            ]);
        }

        return redirect()->back()->with('toast_success', "Project {$project->project_number} is now Open. Client PO can be added at any time.");
    }

    /**
     * Record client PO and transition project to 'open'.
     */
    public function recordPo(RecordClientPoRequest $request, Project $project): RedirectResponse|JsonResponse
    {
        $this->authorize('open', $project);

        $data = $request->validated();
        if ($request->hasFile('po_file')) {
            $poFile = $request->file('po_file');
            $data['client_po_file'] = $poFile->store('project_po', 'public');
            $project->documents()->create([
                'file_name' => $poFile->getClientOriginalName(),
                'file_path' => $data['client_po_file'],
                'file_size' => $poFile->getSize(),
                'file_type' => $poFile->getClientMimeType(),
                'kind' => 'po',
                'uploaded_by_id' => $request->user()->id,
            ]);
        }

        $this->projectService->recordClientPo($project, $data, $request->user());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Client PO recorded. Project {$project->project_number} is now Open.",
            ]);
        }

        return redirect()->route('projects.show', $project)->with('toast_success', 'Client PO recorded. Project is now Open.');
    }

    /**
     * Start work (transition to inprogress).
     */
    public function startWork(Project $project, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $project);

        $this->projectService->updateStatus($project, 'inprogress', null, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Project {$project->project_number} is now In Progress."]);
        }

        return redirect()->back()->with('toast_success', "Project {$project->project_number} is now In Progress.");
    }

    /**
     * Put project on hold.
     */
    public function putOnHold(Project $project, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $project);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->projectService->updateStatus($project, 'onhold', $request->reason, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Project {$project->project_number} put on hold."]);
        }

        return redirect()->back()->with('toast_info', "Project {$project->project_number} put on hold.");
    }

    /**
     * Resume project work.
     */
    public function resumeWork(Project $project, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $project);

        $this->projectService->updateStatus($project, 'inprogress', null, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Work resumed on {$project->project_number}."]);
        }

        return redirect()->back()->with('toast_success', "Work resumed on {$project->project_number}.");
    }

    /**
     * Complete work and issue Work Completion Certificate.
     */
    public function completeWork(CompleteWorkRequest $request, Project $project): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $project);

        $data = $request->validated();
        $projectDocuments = $data['project_documents'] ?? [];
        unset($data['project_documents']);

        $this->projectService->completeWork($project, $data, $request->user());

        foreach ($projectDocuments as $document) {
            $project->documents()->create([
                'file_name' => $document->getClientOriginalName(),
                'file_path' => $document->store('project_documents', 'public'),
                'file_size' => $document->getSize(),
                'file_type' => $document->getClientMimeType(),
                'kind' => 'completion',
                'uploaded_by_id' => $request->user()->id,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Work completed report recorded.']);
        }

        return redirect()->route('projects.show', $project)->with('toast_success', 'Work Completion Certificate generated. Project ready for billing.');
    }
}
