<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\CompleteWorkRequest;
use App\Http\Requests\Project\RecordClientPoRequest;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectApiController extends Controller
{
    public function __construct(protected ProjectService $projectService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Project::class);

        $baseQuery = Project::accessibleBy($request->user());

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

        return response()->json([
            'success' => true,
            'kpis' => [
                'total' => (clone $baseQuery)->count(),
                'popending' => (clone $baseQuery)->where('status', 'popending')->count(),
                'active' => (clone $baseQuery)->whereIn('status', ['open', 'inprogress'])->count(),
                'completed' => (clone $baseQuery)->whereIn('status', ['completed', 'invoiced', 'closed'])->count(),
            ],
            'data' => $projects,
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
                'expenses.user',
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
