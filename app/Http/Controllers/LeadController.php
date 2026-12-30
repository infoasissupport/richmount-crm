<?php

namespace App\Http\Controllers;

use App\Http\Requests\Lead\AssignEngineerRequest;
use App\Http\Requests\Lead\CloseLeadRequest;
use App\Http\Requests\Lead\StoreLeadCommentRequest;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Http\Requests\Lead\UpdateLeadRequest;
use App\Models\Branch;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadAssignedNotification;
use App\Services\AuditService;
use App\Services\DashboardService;
use App\Support\DateSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    /**
     * Display a listing of leads with server-side filters and KPIs.
     */
    public function index(Request $request): View|JsonResponse|StreamedResponse
    {
        $this->authorize('viewAny', Lead::class);
        $user = $request->user();

        $query = Lead::accessibleBy($user)
            ->with(['branch', 'assignedEngineer', 'createdBy', 'latestQuotation.preparedBy', 'projects'])
            ->withExists('quotations as has_existing_quotation')
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = strtolower($request->status);
                if (in_array($status, ['revision req.', 'revision req', 'revision required', 'rejected'], true)) {
                    $q->whereIn('status', ['Revision Req.', 'Rejected', 'Revision Required', 'rejected']);
                } else {
                    $q->whereRaw('LOWER(status) = ?', [$status]);
                }
            })
            ->when($request->filled('stage'), fn ($q) => $q->where('stage', $request->stage))
            ->when($request->filled('department'), fn ($q) => $q->where('department', $request->department))
            ->when($request->filled('engineer_id'), fn ($q) => $q->where('assigned_engineer_id', $request->engineer_id))
            // Estimation User filter: leads that estimation user recorded
            ->when($request->filled('estimator_id'), fn ($q) => $q->where('created_by_id', $request->integer('estimator_id')))
            // date period, same options as the dashboard's Recent Leads (default: all time)
            ->when(in_array($request->get('period'), ['month', '7', '30', 'year'], true), function ($q) use ($request) {
                $from = match ($request->get('period')) {
                    '7' => now()->subDays(7),
                    '30' => now()->subDays(30),
                    'year' => now()->startOfYear(),
                    default => now()->startOfMonth(),
                };
                $q->where('created_at', '>=', $from);
            })
            ->search($request->string('search')->toString())
            ->when(DateSort::direction('lead_sort', null), fn ($q, string $direction) => $q->orderByLeadDate($direction))
            ->latest();

        // Calculate KPI values
        $baseKpiQuery = Lead::accessibleBy($user);
        $kpis = [
            'total' => (clone $baseKpiQuery)->count(),
            'new' => (clone $baseKpiQuery)->where('stage', 'new')->count(),
            'in_quotation' => (clone $baseKpiQuery)->whereIn('stage', ['draft', 'sent'])->count(),
            'awarded' => (clone $baseKpiQuery)->where('stage', 'awarded')->count(),
        ];

        if ($request->get('export') === 'csv') {
            $exportLeads = (clone $query)->get();
            $filename = 'Leads_'.date('Ymd_His').'.csv';

            return response()->streamDownload(function () use ($exportLeads) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['Lead No', 'Company', 'Subject', 'Branch', 'Assigned Engineer', 'Stage', 'Status', 'Estimated Value (AED)', 'Created Date']);
                foreach ($exportLeads as $l) {
                    fputcsv($handle, [
                        $l->lead_number,
                        $l->company_name,
                        $l->subject,
                        $l->branch->short_name ?? $l->branch->name,
                        $l->assignedEngineer?->name ?? 'Unassigned',
                        ucfirst($l->stage),
                        $l->status,
                        number_format($l->estimated_value, 2),
                        $l->created_at->format('Y-m-d'),
                    ]);
                }
                fclose($handle);
            }, $filename, ['Content-Type' => 'text/csv']);
        }

        $leads = $query->paginate(15);
        $branches = Branch::active()->get();
        $engineers = User::where('role_name', 'engineer')->get();
        $sessionBranch = session('active_branch_id');
        $defaultBranchId = is_numeric($sessionBranch) && $user->canAccessBranch((int) $sessionBranch)
            ? (int) $sessionBranch
            : $user->branch_id;
        $nextLeadNumber = Lead::nextLeadNumber($defaultBranchId);
        $nextLeadNumbersByBranch = $branches->mapWithKeys(fn (Branch $b) => [$b->id => Lead::nextLeadNumber($b->id)]);
        $clientNames = Lead::accessibleBy($user)->distinct()->pluck('company_name')->filter()->values();

        if ($request->wantsJson()) {
            return response()->json([
                'kpis' => $kpis,
                'leads' => $leads,
            ]);
        }

        // KPI tiles follow the table's period filter, with a trend vs the same period last year
        $dashboard = app(DashboardService::class);
        $kpiCards = $dashboard->kpisForWebPage($user, $dashboard->getLeadKpis($user, (string) $request->get('period', 'all')));

        $estimators = $user->filterableEstimators();

        return view('leads.index', compact('leads', 'kpis', 'kpiCards', 'branches', 'engineers', 'nextLeadNumber', 'nextLeadNumbersByBranch', 'clientNames', 'estimators'));
    }

    /**
     * Show form to create a new lead (redirects to modal in index).
     */
    public function create(): RedirectResponse
    {
        $this->authorize('create', Lead::class);

        return redirect()->route('leads.index', ['new' => 1]);
    }

    /**
     * Check whether an RFQ / PR number already exists on another lead (same client or different client).
     */
    public function checkRfq(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAny(['leads.view', 'leads.create', 'leads.edit'])) {
            abort(403);
        }

        $rfq = trim((string) $request->query('rfq_number', ''));
        $company = trim((string) $request->query('company_name', ''));
        $excludeId = $request->integer('exclude_id');

        if ($rfq === '') {
            return response()->json([
                'exists' => false,
                'same_client' => false,
                'different_client' => false,
                'matches' => [],
                'message' => null,
            ]);
        }

        $matches = Lead::query()
            ->whereNotNull('rfq_number')
            ->whereRaw('LOWER(TRIM(rfq_number)) = ?', [mb_strtolower($rfq)])
            ->when($excludeId > 0, fn ($q) => $q->where('id', '!=', $excludeId))
            ->latest('id')
            ->take(5)
            ->get(['id', 'lead_number', 'company_name', 'customer_name', 'status']);

        if ($matches->isEmpty()) {
            return response()->json([
                'exists' => false,
                'same_client' => false,
                'different_client' => false,
                'matches' => [],
                'message' => null,
            ]);
        }

        $formatted = $matches->map(function (Lead $lead) use ($company): array {
            $clientName = trim((string) ($lead->company_name ?: $lead->customer_name ?: 'Unknown Client'));
            $isSameClient = $company !== '' && (
                strcasecmp(trim((string) $lead->company_name), $company) === 0
                || strcasecmp(trim((string) $lead->customer_name), $company) === 0
            );

            return [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'company_name' => $clientName,
                'status' => $lead->status,
                'is_same_client' => $isSameClient,
            ];
        })->values();

        $sameClientMatch = $formatted->firstWhere('is_same_client', true);
        $diffClientMatch = $formatted->firstWhere('is_same_client', false);

        if ($company !== '' && $sameClientMatch && $diffClientMatch) {
            $message = "Warning: RFQ / PR Number \"{$rfq}\" is already entered for this same client ({$sameClientMatch['company_name']} — {$sameClientMatch['lead_number']}) and another client ({$diffClientMatch['company_name']} — {$diffClientMatch['lead_number']}).";
        } elseif ($company !== '' && $sameClientMatch) {
            $message = "Warning: RFQ / PR Number \"{$rfq}\" is already entered for the same client ({$sameClientMatch['company_name']} — {$sameClientMatch['lead_number']}).";
        } elseif ($company !== '' && $diffClientMatch) {
            $message = "Warning: RFQ / PR Number \"{$rfq}\" is already entered for a different client ({$diffClientMatch['company_name']} — {$diffClientMatch['lead_number']}).";
        } else {
            $first = $formatted->first();
            $extra = $formatted->count() > 1 ? ' and '.($formatted->count() - 1).' more' : '';
            $message = "Warning: RFQ / PR Number \"{$rfq}\" is already entered for {$first['company_name']} ({$first['lead_number']}){$extra}.";
        }

        return response()->json([
            'exists' => true,
            'same_client' => $sameClientMatch !== null,
            'different_client' => $diffClientMatch !== null,
            'matches' => $formatted->all(),
            'message' => $message,
        ]);
    }

    /**
     * Store a newly created lead in storage.
     */
    public function store(StoreLeadRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $validated['lead_number'] = Lead::nextLeadNumber((int) $validated['branch_id']);
        $validated['lead_date'] = $validated['lead_date'] ?? now()->toDateString();
        $validated['created_by_id'] = $request->user()->id;
        $isDraft = (bool) $request->input('save_as_draft', false);
        $validated['stage'] = $isDraft ? 'draft' : 'new';
        $validated['status'] = $isDraft ? 'Draft' : 'New';
        $validated['stage_date'] = now();
        $validated['subject'] = ! empty($validated['subject']) ? $validated['subject'] : ($validated['company_name'].' - Project Inquiry');

        $lead = Lead::create($validated);

        if (! empty($lead->assigned_engineer_id)) {
            $engineer = User::find($lead->assigned_engineer_id);
            if ($engineer) {
                $engineer->notify(new LeadAssignedNotification($lead, $request->user()));
            }
        }

        // Handle file attachments if uploaded
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('lead_documents', 'public');
                $lead->attachments()->create([
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'file_type' => $file->getClientOriginalExtension(),
                    'uploaded_by_id' => $request->user()->id,
                ]);
            }
        }

        // Log creation activity
        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'created',
            'text' => "Lead {$lead->lead_number} created by {$request->user()->name}",
        ]);

        AuditService::log('created', $lead, "Created lead {$lead->lead_number} for {$lead->company_name}");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Lead {$lead->lead_number} created successfully.",
                'lead' => $lead->load(['branch', 'assignedEngineer']),
            ], 201);
        }

        return $this->redirectAfterSave($request, $lead)->with('toast_success', "Lead {$lead->lead_number} created successfully.");
    }

    /**
     * Display the specified lead.
     */
    public function show(Lead $lead): View|JsonResponse
    {
        $this->authorize('view', $lead);

        if ($user = request()->user()) {
            $lead->markOpenedByEngineer($user);
        }

        $lead->load([
            'branch',
            'assignedEngineer',
            'createdBy',
            'quotations' => fn ($q) => auth()->user()
                ? $q->accessibleBy(auth()->user())->with('preparedBy')
                : $q->with('preparedBy'),
            'projects',
            'attachments',
            'activities.user',
            'comments.user',
        ]);
        $engineers = User::where('role_name', 'engineer')->with('branch')->get();
        $branches = Branch::active()->get();

        if (request()->wantsJson()) {
            return response()->json($lead);
        }

        // client suggestions for the shared Edit Lead popup
        $clientNames = Lead::accessibleBy(request()->user())->distinct()->pluck('company_name')->filter()->values();

        return view('leads.show', compact('lead', 'engineers', 'branches', 'clientNames'));
    }

    /**
     * Update the specified lead.
     */
    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $old = $lead->toArray();
        $validated = $request->validated();

        $previousEngineerId = $old['assigned_engineer_id'] ?? null;
        $lead->update($validated);

        if (! empty($lead->assigned_engineer_id) && (int) $lead->assigned_engineer_id !== (int) $previousEngineerId) {
            $engineer = User::find($lead->assigned_engineer_id);
            if ($engineer) {
                $engineer->notify(new LeadAssignedNotification($lead, $request->user()));
            }
        }

        // Attachments added from the edit form are appended to the existing ones
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('lead_documents', 'public');
                $lead->attachments()->create([
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'file_type' => $file->getClientOriginalExtension(),
                    'uploaded_by_id' => $request->user()->id,
                ]);
            }
        }

        // Activity log
        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'updated',
            'text' => "Lead details updated by {$request->user()->name}",
        ]);

        AuditService::log('updated', $lead, "Updated lead {$lead->lead_number}", $old, $lead->fresh()->toArray());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Lead {$lead->lead_number} updated.",
                'lead' => $lead->fresh(),
            ]);
        }

        return $this->redirectAfterSave($request, $lead)->with('toast_success', "Lead {$lead->lead_number} updated.");
    }

    /**
     * Forms opened elsewhere (e.g. the dashboard) send _return to come back to the same page;
     * only same-app URLs are followed, otherwise go to the lead.
     */
    protected function redirectAfterSave(Request $request, Lead $lead): RedirectResponse
    {
        $return = $request->input('_return');
        $root = url('/');
        $sameApp = is_string($return)
            && ($return === $root || str_starts_with($return, $root.'/') || str_starts_with($return, $root.'?'));

        return $sameApp ? redirect()->to($return) : redirect()->route('leads.show', $lead);
    }

    /**
     * Add a note or comment to the lead (project engineer); shown to everyone who can open the lead.
     */
    public function storeComment(StoreLeadCommentRequest $request, Lead $lead): RedirectResponse
    {
        $lead->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'comment',
            'text' => "Comment added by {$request->user()->name}",
        ]);

        return redirect()->to(route('leads.show', $lead).'#leadComments')->with('toast_success', 'Comment added.');
    }

    /**
     * Close a lead that can't be taken on, recording why (Close Lead popup).
     */
    public function close(CloseLeadRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $previousStatus = $lead->statusLabel();
        $reason = trim($request->validated('close_reason'));

        $lead->update([
            'status' => 'Closed',
            'close_reason' => $reason,
            'closed_by_id' => $request->user()->id,
            'closed_at' => now(),
        ]);

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'status',
            'text' => "Lead closed by {$request->user()->name}. Reason: {$reason}",
        ]);

        AuditService::log('status_change', $lead, "Lead {$lead->lead_number} closed (was {$previousStatus}). Reason: {$reason}");

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Lead {$lead->lead_number} closed.", 'lead' => $lead->fresh()]);
        }

        // closed from a list row (its popup sends close_lead_url): stay on that list
        if ($request->filled('close_lead_url')) {
            return back()->with('toast_success', "Lead {$lead->lead_number} closed.");
        }

        return redirect()->route('leads.show', $lead)->with('toast_success', "Lead {$lead->lead_number} closed.");
    }

    /**
     * Assign lead to engineer.
     */
    public function assign(AssignEngineerRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $this->authorize('assign', $lead);

        $engineer = User::findOrFail($request->engineer_id);
        $lead->update(['assigned_engineer_id' => $engineer->id]);

        $engineer->notify(new LeadAssignedNotification($lead, $request->user()));

        $lead->activities()->create([
            'user_id' => $request->user()->id,
            'kind' => 'assigned',
            'text' => "Lead assigned to {$engineer->name}",
        ]);

        AuditService::log('assigned', $lead, "Assigned lead {$lead->lead_number} to {$engineer->name}");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Lead assigned to {$engineer->name}.",
            ]);
        }

        return redirect()->back()->with('toast_success', "Lead assigned to {$engineer->name}.");
    }

    /**
     * Bulk assign engineers from the Assignment Board.
     */
    public function bulkAssign(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Lead::class);

        $request->validate([
            'assignments' => ['required', 'array'],
            'assignments.*.lead_id' => ['required', 'exists:leads,id'],
            // rows left on "Select Engineer" are skipped rather than failing the whole save
            'assignments.*.engineer_id' => ['nullable', 'exists:users,id'],
        ]);

        $count = 0;
        foreach ($request->assignments as $item) {
            if (empty($item['engineer_id'])) {
                continue;
            }
            $lead = Lead::find($item['lead_id']);
            if ($lead && (int) $lead->assigned_engineer_id !== (int) $item['engineer_id']) {
                $lead->update(['assigned_engineer_id' => $item['engineer_id']]);
                $engineer = User::find($item['engineer_id']);
                if ($engineer) {
                    $engineer->notify(new LeadAssignedNotification($lead, $request->user()));
                }
                $count++;
            }
        }

        AuditService::log('bulk_assigned', 'Lead', "Bulk assigned {$count} leads to engineers");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$count} leads assigned successfully.",
            ]);
        }

        return redirect()->back()->with('toast_success', "{$count} leads assigned successfully.");
    }

    /**
     * Remove the specified lead from storage.
     */
    public function destroy(Lead $lead): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $lead);

        $number = $lead->lead_number;
        $lead->delete();

        AuditService::log('deleted', $lead, "Deleted lead {$number}");

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Lead {$number} deleted.",
            ]);
        }

        return redirect()->route('leads.index')->with('toast_info', "Lead {$number} deleted.");
    }
}
