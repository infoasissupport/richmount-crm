<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\CompleteWorkRequest;
use App\Http\Requests\Project\RecordClientPoRequest;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Models\Project;
use App\Models\Quotation;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectApiController extends Controller
{
    public function __construct(protected ProjectService $projectService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Project::class);
        $user = $request->user();

        $baseQuery = Project::accessibleBy($user);

        $projects = (clone $baseQuery)
            ->with(['branch', 'assignedEngineer', 'lead'])
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('branch_id'), fn($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->search . '%';
                $q->where(fn($sq) => $sq->where('project_number', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('client_name', 'like', $term));
            })
            ->latest()
            ->paginate((int) $request->get('per_page', 15));

        $projects->getCollection()->transform(function (Project $project) {
            $arr = $project->toArray();
            $arr['status_label'] = $project->statusLabel();
            $arr['status_tone'] = $project->statusTone();
            $arr['department_label'] = $project->lead?->departmentLabel();
            if ($project->branch) {
                $arr['branch']['short_name'] = $project->branch->short_name;
            }
            return $arr;
        });

        $awardedBaseQuery = Quotation::accessibleBy($user)
            ->where('status', 'awarded')
            ->whereDoesntHave('project');

        $awaitingPoQuery = (clone $baseQuery)->where('status', 'popending');

        $awaitingItems = collect();
        if (! $user->isAccountant()) {
            $awardedItems = (clone $awardedBaseQuery)->with(['lead', 'branch'])->latest('award_date')->take(15)->get()
                ->map(fn (Quotation $q) => [
                    'stage' => 'awarded',
                    'stage_label' => 'Awarded',
                    'ref' => $q->displayNumber(),
                    'client' => $q->lead?->company_name ?? '—',
                    'subject' => $q->lead?->subject ?? '—',
                    'branch' => $q->branch?->short_name ?? ($q->branch?->name ?? '—'),
                    'value' => (float) $q->grand_total,
                    'since' => $q->award_date?->toDateString() ?? $q->created_at?->toDateString(),
                    'quotation_id' => $q->id,
                    'project_id' => null,
                ]);
            $poPendingItems = (clone $awaitingPoQuery)->with(['branch', 'lead'])->latest()->take(15)->get()
                ->map(fn (Project $p) => [
                    'stage' => 'popending',
                    'stage_label' => 'PO Pending',
                    'ref' => $p->project_number,
                    'client' => $p->client_name ?? ($p->lead?->company_name ?? '—'),
                    'subject' => $p->name,
                    'branch' => $p->branch?->short_name ?? ($p->branch?->name ?? '—'),
                    'value' => (float) $p->contract_value,
                    'since' => $p->created_at?->toDateString(),
                    'quotation_id' => $p->quotation_id,
                    'project_id' => $p->id,
                ]);
            $awaitingItems = $awardedItems->concat($poPendingItems)->values();
        }

        $activeCount = (clone $baseQuery)->whereIn('status', ['open', 'inprogress'])->count();
        $completedCount = (clone $baseQuery)->whereIn('status', ['completed', 'invoiced', 'closed'])->count();
        $totalInvoiced = (clone $baseQuery)->with('invoices')->get()->sum(fn (Project $p) => $p->totalInvoiced());

        return response()->json([
            'success' => true,
            'show_values' => ! $user->isEngineer(),
            'kpis' => [
                'total' => (clone $baseQuery)->count(),
                'popending' => (clone $awaitingPoQuery)->count(),
                'active' => $activeCount,
                'completed' => $completedCount,
                'awaiting_activation' => (clone $awardedBaseQuery)->count() + (clone $awaitingPoQuery)->count(),
                'active_projects' => $activeCount,
                'completed_projects' => (clone $baseQuery)->whereIn('status', ['completed', 'closed'])->count(),
                'total_invoiced' => $totalInvoiced,
            ],
            'data' => $projects,
            'awaiting_items' => $awaitingItems,
        ]);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $this->projectService->createProject($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Project created successfully.',
            'project' => $project,
        ], 201);
    }

    public function show(Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json([
            'success' => true,
            'project' => $project->load([
                'branch',
                'assignedEngineer',
                'lead',
                'quotation.lineItems',
                'documents',
                'activities.user',
                'purchaseOrders',
                'workCompletionCertificates.engineer',
                'invoices.payments',
                'expenses' => fn ($q) => $q->whereNotIn('status', ['rejected', 'void'])->with('user'),
            ]),
        ]);
    }

    public function recordPo(RecordClientPoRequest $request, Project $project): JsonResponse
    {
        $this->authorize('open', $project);

        $data = $request->validated();
        if ($request->hasFile('po_file')) {
            $data['client_po_file'] = $request->file('po_file')->store('project_po', 'public');
        }

        $this->projectService->recordClientPo($project, $data, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Client PO recorded.',
            'project' => $project->fresh(),
        ]);
    }

    public function completeWork(CompleteWorkRequest $request, Project $project): JsonResponse
    {
        $this->authorize('update', $project);

        $this->projectService->completeWork($project, $request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Work completion recorded.',
            'project' => $project->fresh()->load('latestWorkCompletionCertificate'),
        ]);
    }
}
