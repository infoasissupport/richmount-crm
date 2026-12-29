<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\AssignEngineerRequest;
use App\Http\Requests\Lead\StoreLeadCommentRequest;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Http\Requests\Lead\UpdateLeadRequest;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Lead::class);

        $baseQuery = Lead::accessibleBy($request->user());
        $period = (string) $request->get('period', 'all');

        $leads = (clone $baseQuery)
            ->with(['branch', 'assignedEngineer', 'createdBy', 'quotations' => fn($q) => $q->latest()])
            ->when($request->boolean('quotable'), fn($q) => $q->quotable())
            ->when($request->filled('branch_id'), fn($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('stage'), fn($q) => $q->where('stage', $request->stage))
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = strtolower((string) $request->status);
                if (in_array($status, ['revision req.', 'revision req', 'revision required', 'rejected'], true)) {
                    $q->whereIn('status', ['Revision Req.', 'Rejected', 'Revision Required', 'rejected']);
                } else {
                    $q->whereRaw('LOWER(status) = ?', [$status]);
                }
            })
            ->when($period !== 'all', function ($q) use ($period) {
                $from = match ($period) {
                    'today' => now()->startOfDay(),
                    'week' => now()->startOfWeek(),
                    '7' => now()->subDays(7),
                    '30' => now()->subDays(30),
                    'year' => now()->startOfYear(),
                    'month' => now()->startOfMonth(),
                    default => null,
                };
                if ($from) {
                    $q->where('created_at', '>=', $from);
                }
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->search . '%';
                $q->where(fn($sq) => $sq->where('company_name', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhere('lead_number', 'like', $term));
            })
            ->latest()
            ->paginate((int) $request->get('per_page', 15));

        $leads->getCollection()->transform(function (Lead $lead) {
            $arr = $lead->toArray();
            $arr['status_label'] = $lead->statusLabel();
            $arr['status_tone'] = $lead->statusTone();
            return $arr;
        });

        $kpiCards = app(DashboardService::class)->getLeadKpis($request->user(), $period);

        return response()->json([
            'success' => true,
            'kpi_cards' => $kpiCards,
            'kpis' => [
                'total' => (clone $baseQuery)->count(),
                'new' => (clone $baseQuery)->where('stage', 'new')->count(),
                'opened' => (clone $baseQuery)->where('stage', 'opened')->count(),
                'quoted' => (clone $baseQuery)->where('stage', 'quoted')->count(),
                'awarded' => (clone $baseQuery)->where('stage', 'awarded')->count(),
            ],
            'data' => $leads,
        ]);
    }

    public function store(StoreLeadRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['lead_number'] = Lead::nextLeadNumber((int) $validated['branch_id']);
        $validated['lead_date'] = $validated['lead_date'] ?? now()->toDateString();
        $validated['created_by_id'] = $request->user()->id;
        $validated['stage'] = 'new';
        $validated['status'] = 'New';
        $validated['stage_date'] = now();
        $validated['subject'] = ! empty($validated['subject']) ? $validated['subject'] : ($validated['company_name'].' - Project Inquiry');

        $lead = Lead::create($validated);

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'created',
            'text' => "Lead {$lead->lead_number} created via API",
        ]);

        AuditService::log('api_created', $lead, "Created lead {$lead->lead_number} via API");

        return response()->json([
            'success' => true,
            'message' => 'Lead created successfully.',
            'lead' => $lead->load(['branch', 'assignedEngineer']),
        ], 201);
    }

    public function show(Lead $lead): JsonResponse
    {
        $this->authorize('view', $lead);

        $user = request()->user();
        if ($user) {
            $lead->markOpenedByEngineer($user);
        }

        $lead->load(['branch', 'assignedEngineer', 'closedBy', 'quotations', 'attachments', 'activities.user', 'comments.user', 'projects']);

        return response()->json([
            'success' => true,
            'lead' => array_merge($lead->toArray(), [
                'status_label' => $lead->statusLabel(),
                'status_tone' => $lead->statusTone(),
                'department_label' => $lead->departmentLabel(),
                'can_comment' => $user ? $user->can('comment', $lead) : false,
                'can_create_quotation' => $lead->canCreateQuotation(),
            ]),
        ]);
    }

    public function storeComment(StoreLeadCommentRequest $request, Lead $lead): JsonResponse
    {
        $comment = $lead->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'comment',
            'text' => "Comment added by {$request->user()->name}",
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Comment added.',
            'comment' => $comment->load('user'),
        ], 201);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): JsonResponse
    {
        $this->authorize('update', $lead);

        $lead->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Lead updated successfully.',
            'lead' => $lead->fresh()->load(['branch', 'assignedEngineer']),
        ]);
    }

    public function assign(AssignEngineerRequest $request, Lead $lead): JsonResponse
    {
        $this->authorize('assign', $lead);

        $engineer = User::findOrFail($request->engineer_id);
        $lead->update(['assigned_engineer_id' => $engineer->id]);

        $engineer->notify(new \App\Notifications\LeadAssignedNotification($lead, $request->user()));

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'assigned',
            'text' => "Lead assigned to {$engineer->name} via API",
        ]);

        return response()->json([
            'success' => true,
            'message' => "Lead assigned to {$engineer->name}.",
        ]);
    }
}
