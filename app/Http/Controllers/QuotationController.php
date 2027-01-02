<?php

namespace App\Http\Controllers;

use App\Http\Requests\Quotation\AutosaveQuotationRequest;
use App\Http\Requests\Quotation\DeleteQuotationRequest;
use App\Http\Requests\Quotation\PreviewQuotationRequest;
use App\Http\Requests\Quotation\SendQuotationRequest;
use App\Http\Requests\Quotation\StoreQuotationRequest;
use App\Models\Branch;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Models\QuotationContact;
use App\Models\QuotationLineItem;
use App\Models\QuotationTemplate;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\PdfService;
use App\Services\QuotationService;
use App\Support\DateSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuotationController extends Controller
{
    /** Session key holding the ids of the quotations open as tabs in the builder, in the order they were opened. */
    private const OPEN_TABS_SESSION_KEY = 'quotations.open_tabs';

    private const MAX_OPEN_TABS = 10;

    public function __construct(
        protected QuotationService $quotationService,
        protected PdfService $pdfService
    ) {}

    /**
     * Display a listing of quotations with tabbed status filtering.
     */
    public function index(Request $request): View|JsonResponse|StreamedResponse
    {
        $this->authorize('viewAny', Quotation::class);
        $user = $request->user();

        $tab = $request->get('tab', 'all');

        $query = Quotation::accessibleBy($user)
            ->with(['lead.assignedEngineer', 'branch', 'preparedBy', 'project'])
            ->when($tab === 'awaiting_project', fn ($q) => $q->where('status', 'awarded')->whereDoesntHave('project'))
            ->when($tab !== 'all' && $tab !== 'awaiting_project', fn ($q) => $q->where('status', $tab))
            // a project engineer's "All Status" is draft + awarded
            ->when($tab === 'all' && $user->isEngineer(), fn ($q) => $q->whereIn('status', ['draft', 'awarded']))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->branch_id))
            // date period by quote date, same options as Lead Management (default: all time)
            ->when(in_array($request->get('period'), ['month', '7', '30', 'year'], true),
                fn ($q) => $q->where('quote_date', '>=', app(DashboardService::class)->periodStart($request->get('period'))->toDateString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($sq) use ($term) {
                    $sq->where('quote_number', 'like', $term)
                        ->orWhereHas('lead', fn ($lq) => $lq->where('company_name', 'like', $term)->orWhere('subject', 'like', $term))
                        ->orWhereHas('preparedBy', fn ($pq) => $pq->where('name', 'like', $term));
                });
            })
            ->when(DateSort::direction('quote_sort', null), fn ($q, string $direction) => $q->orderBy('quote_date', $direction))
            ->latest()
            ->orderByDesc('quotations.id'); // stable order for rows created in the same second

        if ($request->get('export') === 'csv') {
            $exportQuotes = (clone $query)->get();
            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="quotations_'.date('Y-m-d').'.csv"',
            ];
            $callback = function () use ($exportQuotes) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['Quote Number', 'Client', 'Project Subject', 'Branch', 'Format', 'Engineer', 'Grand Total (AED)', 'Status', 'Date']);
                foreach ($exportQuotes as $q) {
                    fputcsv($handle, [
                        $q->quote_number ?: 'DRAFT',
                        $q->lead?->company_name ?? '',
                        $q->lead?->subject ?? '',
                        $q->branch?->short_name ?? $q->branch?->name ?? '',
                        $q->branch?->quote_format ?? 'Quote Format 1',
                        $q->lead?->assignedEngineer?->name ?? ($q->preparedBy?->name ?? 'Unassigned'),
                        $q->grand_total,
                        $q->status,
                        $q->quote_date?->format('Y-m-d') ?? '',
                    ]);
                }
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        $baseKpiQuery = Quotation::accessibleBy($user);
        $kpis = [
            'total' => (clone $baseKpiQuery)->count(),
            'drafts' => (clone $baseKpiQuery)->where('status', 'draft')->count(),
            'pending' => (clone $baseKpiQuery)->where('status', 'pending')->count(),
            'awarded_value' => (clone $baseKpiQuery)->where('status', 'awarded')->sum('grand_total'),
        ];

        // status dropdown counts match the table: all accessible quotations
        $latestQuery = Quotation::accessibleBy($user);
        $tabCounts = [
            'all' => (clone $latestQuery)->when($user->isEngineer(), fn ($q) => $q->whereIn('status', ['draft', 'awarded']))->count(),
            'draft' => (clone $latestQuery)->where('status', 'draft')->count(),
            'pending' => (clone $latestQuery)->where('status', 'pending')->count(),
            'approved' => (clone $latestQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $latestQuery)->where('status', 'rejected')->count(),
            'sent' => (clone $latestQuery)->where('status', 'sent')->count(),
            'awarded' => (clone $latestQuery)->where('status', 'awarded')->count(),
            'awaiting_project' => (clone $latestQuery)->where('status', 'awarded')->whereDoesntHave('project')->count(),
        ];

        $quotations = $query->paginate(15);
        $branches = Branch::active()->get();
        $availableLeads = Lead::accessibleBy($user)->quotable()->get();

        if ($request->wantsJson()) {
            return response()->json([
                'kpis' => $kpis,
                'quotations' => $quotations,
            ]);
        }

        $period = (string) $request->get('period', 'all');
        // KPI tiles follow the table's period filter, with a trend vs the same period last year
        $dashboard = app(DashboardService::class);
        $kpiCards = $dashboard->kpisForWebPage($user, $dashboard->getQuotationKpis($user, $period));

        return view('quotations.index', compact('quotations', 'kpis', 'kpiCards', 'branches', 'tab', 'period', 'availableLeads', 'tabCounts'));
    }

    /**
     * Quotation Editor / Builder Workspace.
     */
    public function builder(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        $quote = null;
        $lead = null;

        if ($request->filled('id')) {
            $quote = Quotation::with(['lead', 'branch', 'lineItems', 'histories.user', 'attachments', 'project'])->findOrFail($request->id);
            $this->authorize('view', $quote);
            $lead = $quote->lead;
        } elseif ($request->filled('lead')) {
            $this->authorize('create', Quotation::class);
            $lead = Lead::accessibleBy($user)->with('branch')->findOrFail($request->lead);

            // Reuse an existing draft or rejected quotation on this lead instead of creating a duplicate
            $existingEditable = Quotation::accessibleBy($user)
                ->where('lead_id', $lead->id)
                ->whereIn('status', ['draft', 'rejected'])
                ->latest('id')
                ->first();
            if ($existingEditable) {
                return redirect()->route('quotations.builder', ['id' => $existingEditable->id]);
            }

            // Once a quotation has been submitted for approval (or approved/sent/awarded), do not allow starting another from the lead
            $existingLocked = Quotation::where('lead_id', $lead->id)
                ->whereIn('status', ['pending', 'approved', 'sent', 'awarded'])
                ->latest('id')
                ->first();
            if ($existingLocked) {
                if ($user->can('view', $existingLocked)) {
                    return redirect()->route('quotations.builder', ['id' => $existingLocked->id])
                        ->with('toast_info', ($existingLocked->quote_number ? "Quotation {$existingLocked->quote_number}" : 'A quotation').' already exists for this lead.');
                }

                return redirect()->route('leads.show', $lead)
                    ->with('toast_info', "A quotation already exists for lead {$lead->lead_number}.");
            }
        } else {
            $this->authorize('create', Quotation::class);
            // Find first available quotable lead without an existing quotation
            $lead = Lead::accessibleBy($user)->quotable()->whereDoesntHave('quotations')->where('stage', 'new')->latest()->first()
                ?? Lead::accessibleBy($user)->quotable()->whereDoesntHave('quotations')->latest()->first()
                ?? Lead::accessibleBy($user)->quotable()->latest()->first()
                ?? Lead::accessibleBy($user)->latest()->first();

            if ($lead) {
                $existingQuote = Quotation::accessibleBy($user)
                    ->where('lead_id', $lead->id)
                    ->latest('id')
                    ->first();
                if ($existingQuote) {
                    return redirect()->route('quotations.builder', ['id' => $existingQuote->id]);
                }
            }
        }

        if (! $lead) {
            return redirect()->route('leads.index', ['new' => 1])
                ->with('toast_info', 'Please create a lead first before opening the quotation builder.');
        }

        // Available leads for switching if drafting a new quote or cloning
        $availableLeads = Lead::accessibleBy($user)->quotable()->get();

        // Open workspace tabs: the quotations this user opened in the builder, in the order they were opened
        $openQuotes = $this->openQuotationTabs($request, $quote);

        // Branch engineers for reassignment when editing/reopening
        $branchEngineers = User::where('role_name', 'engineer')
            ->when($lead->branch_id, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $lead->branch_id)->orWhereNull('branch_id')))
            ->get();

        // dynamic builder: starting values for a new quotation, saved company-wide templates and contacts
        $lead->loadMissing(['branch', 'assignedEngineer']);
        $builderDefaults = Quotation::defaultsForLead($lead);
        $quoteTemplates = QuotationTemplate::orderBy('name')->get(['id', 'kind', 'name', 'body', 'created_by_id']);
        $quoteContacts = QuotationContact::orderBy('name')->get(['id', 'name', 'position', 'phone', 'created_by_id']);
        $canOverrideAmount = $user->can('quotes.approve');

        return view('quotations.builder', compact(
            'quote', 'lead', 'openQuotes', 'availableLeads', 'branchEngineers',
            'builderDefaults', 'quoteTemplates', 'quoteContacts', 'canOverrideAmount',
        ));
    }

    /**
     * Close a quotation's tab in the builder. Closing the tab being viewed moves to its neighbour, or to the list when it was the last one.
     */
    public function closeTab(Request $request, Quotation $quotation): RedirectResponse
    {
        $openTabIds = $request->session()->get(self::OPEN_TABS_SESSION_KEY, []);
        $closedPosition = array_search($quotation->id, $openTabIds, true);
        $tabIds = array_values(array_diff($openTabIds, [$quotation->id]));
        $request->session()->put(self::OPEN_TABS_SESSION_KEY, $tabIds);

        if ((int) $request->input('current') !== $quotation->id) {
            return redirect()->back();
        }

        if ($tabIds === []) {
            return redirect()->route('quotations.index');
        }

        $nextId = $tabIds[min($closedPosition === false ? 0 : $closedPosition, count($tabIds) - 1)];

        return redirect()->route('quotations.builder', ['id' => $nextId]);
    }

    /**
     * Remembers the quotation being opened as a tab and returns the user's open tabs that still exist and that they can view.
     *
     * @return Collection<int, Quotation>
     */
    private function openQuotationTabs(Request $request, ?Quotation $currentQuote): Collection
    {
        $tabIds = $request->session()->get(self::OPEN_TABS_SESSION_KEY, []);

        if ($currentQuote && ! in_array($currentQuote->id, $tabIds, true)) {
            $tabIds[] = $currentQuote->id;
            $tabIds = array_slice($tabIds, -self::MAX_OPEN_TABS);
        }

        $quotes = Quotation::accessibleBy($request->user())
            ->with('lead')
            ->whereIn('id', $tabIds)
            ->get()
            ->keyBy('id');

        if ($currentQuote && ! $quotes->has($currentQuote->id)) {
            $quotes->put($currentQuote->id, $currentQuote);
        }

        $tabIds = array_values(array_filter($tabIds, fn (int $id): bool => $quotes->has($id)));
        $request->session()->put(self::OPEN_TABS_SESSION_KEY, $tabIds);

        return collect($tabIds)->map(fn (int $id): Quotation => $quotes->get($id))->values();
    }

    /**
     * Store new quotation.
     */
    public function store(StoreQuotationRequest $request): RedirectResponse|JsonResponse
    {
        $lead = Lead::findOrFail($request->lead_id);

        if ($existingQuote = $lead->quotations()->latest('id')->first()) {
            $message = ($existingQuote->quote_number ? "Quotation {$existingQuote->quote_number}" : 'A quotation').' already exists for this lead. Please edit the existing quotation instead.';
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $message,
                    'errors' => ['lead_id' => [$message]],
                    'existing_quotation_id' => $existingQuote->id,
                ], 422);
            }

            return redirect()->to($request->user()->can('view', $existingQuote)
                ? $this->builderUrl($existingQuote->id, $request)
                : route('leads.show', $lead))
                ->with('toast_info', $message);
        }

        $quote = $this->quotationService->createDraft($lead, $request->validated(), $request->user());
        $actionOutcome = $this->submitAfterSave($request, $quote);
        $quote = $quote->fresh();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $quote->quote_number ? "Quotation {$quote->quote_number} created." : 'Draft quotation created.',
                'quotation' => $quote->load(['lineItems', 'lead']),
                'quote_id' => $quote->id,
                'quote_number' => $quote->quote_number,
                'autosave_url' => route('quotations.autosave', $quote),
                'update_url' => route('quotations.update', $quote),
                'saved_at' => ($quote->auto_saved_at ?? now())->format('h:i:s A'),
                'saved_at_iso' => ($quote->auto_saved_at ?? now())->toIso8601String(),
                'subtotal' => $quote->subtotal,
                'discount' => $quote->discount_amount,
                'taxable' => $quote->taxable_amount,
                'vat' => $quote->vat_amount,
                'grand_total' => $quote->grand_total,
            ], 201);
        }

        $toast = match ($actionOutcome) {
            'approved_and_sent' => "Quotation {$quote->quote_number} created, approved and sent to customer.",
            'approved' => $quote->quote_number ? "Quotation {$quote->quote_number} created and approved." : 'Quotation created and approved. Ready to send to customer.',
            'submitted' => $quote->quote_number ? "Quotation {$quote->quote_number} created and submitted for approval." : 'Draft quotation created and submitted for approval.',
            default => $quote->quote_number ? "Quotation {$quote->quote_number} created as draft." : 'Quotation saved as draft.',
        };

        return redirect()->to($this->builderUrl($quote->id, $request))
            ->with('toast_success', $toast);
    }

    /**
     * Show quotation detail (redirects to builder workspace).
     */
    public function show(Quotation $quotation): View|JsonResponse|RedirectResponse
    {
        $this->authorize('view', $quotation);

        $quotation->load(['lead', 'branch', 'preparedBy', 'approvedBy', 'lineItems', 'attachments', 'histories.user']);

        if (request()->wantsJson()) {
            return response()->json($quotation);
        }

        return redirect()->route('quotations.builder', ['id' => $quotation->id]);
    }

    /**
     * Update quotation.
     */
    public function update(StoreQuotationRequest $request, Quotation $quotation): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $quotation);

        $quote = $this->quotationService->autosaveDraft($quotation, $request->validated(), $request->user());
        $actionOutcome = $this->submitAfterSave($request, $quote);
        $quote = $quote->fresh();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $quote->quote_number ? "Quotation {$quote->quote_number} updated." : 'Draft quotation updated.',
                'quotation' => $quote->load('lineItems'),
            ]);
        }

        $toast = match ($actionOutcome) {
            'approved_and_sent' => "Quotation {$quote->quote_number} approved and sent to customer.",
            'approved' => $quote->quote_number ? "Quotation {$quote->quote_number} saved and approved." : 'Quotation saved and approved. Ready to send to customer.',
            'submitted' => $quote->quote_number ? "Quotation {$quote->quote_number} saved and submitted for approval." : 'Draft quotation saved and submitted for approval.',
            default => $quote->quote_number ? "Quotation {$quote->quote_number} saved." : 'Draft quotation saved.',
        };

        return redirect()->to($this->builderUrl($quote->id, $request))
            ->with('toast_success', $toast);
    }

    /**
     * Builder URL to return to after an action; keeps ?embed=1 when the builder is open in the
     * Quotations list's edit popup, so the result shows in the popup again.
     */
    protected function builderUrl(int $quoteId, Request $request): string
    {
        return route('quotations.builder', array_filter(['id' => $quoteId, 'embed' => $request->boolean('embed') ? 1 : null]));
    }

    /**
     * The builder's finalize action saves the form first (store / update) and sends submit_for_approval=1.
     * Estimation Users and Super Admins approve and send immediately; other approvers approve directly; submitters submit for approval.
     */
    protected function submitAfterSave(Request $request, Quotation $quote): ?string
    {
        if (! $request->boolean('submit_for_approval')) {
            return null;
        }

        return $this->quotationService->finalizeAfterSave(
            $quote,
            $request->user(),
            $request->only(['share_mode', 'output_mode', 'recipient', 'message'])
        );
    }

    /**
     * Auto-save draft every 30s.
     */
    public function autosave(AutosaveQuotationRequest $request, Quotation $quotation): JsonResponse
    {
        $this->authorize('update', $quotation);

        $quote = $this->quotationService->autosaveDraft($quotation, $request->validated(), $request->user());
        $histories = $quote->histories()->with('user:id,name,role_name')->get()->map(fn ($h) => [
            'text' => $h->text,
            'user' => $h->user?->name ?? 'System',
            'user_initials' => $h->user?->initials,
            'user_role' => $h->user?->role_name,
            'created_at_iso' => $h->created_at?->toIso8601String(),
            'created_at_short' => $h->created_at?->format('d M · h:i A') ?? '',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Saved',
            'saved_at' => $quote->auto_saved_at->format('h:i:s A'),
            'saved_at_iso' => $quote->auto_saved_at->toIso8601String(),
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount_amount,
            'taxable' => $quote->taxable_amount,
            'vat' => $quote->vat_amount,
            'grand_total' => $quote->grand_total,
            'histories' => $histories,
        ]);
    }

    /**
     * Clone quotation into new draft.
     */
    public function clone(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Quotation::class);

        $targetLeadId = $request->input('lead_id');
        $clone = $this->quotationService->cloneQuote($quotation, $request->user(), $targetLeadId ? (int) $targetLeadId : null);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $clone->quote_number ? "Quotation cloned as {$clone->quote_number}." : 'Quotation cloned into new draft.',
                'quotation' => $clone->load('lineItems'),
            ], 201);
        }

        return redirect()->to($this->builderUrl($clone->id, $request))
            ->with('toast_success', $clone->quote_number ? "Quotation cloned into new draft {$clone->quote_number}." : 'Quotation cloned into new draft.');
    }

    /**
     * Submit for approval.
     */
    public function submit(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('submit', $quotation);

        $this->quotationService->submitForApproval($quotation, $request->user());

        $quoteLabel = $quotation->quote_number ? "Quotation {$quotation->quote_number}" : 'Draft quotation';
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$quoteLabel} submitted for approval."]);
        }

        return redirect()->back()->with('toast_success', "{$quoteLabel} submitted for approval.");
    }

    /**
     * Approve quotation.
     */
    public function approve(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('approve', $quotation);

        $this->quotationService->approve($quotation, $request->user());

        $quoteLabel = $quotation->quote_number ? "Quotation {$quotation->quote_number}" : 'Draft quotation';
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$quoteLabel} approved."]);
        }

        return redirect()->back()->with('toast_success', "{$quoteLabel} approved.");
    }

    /**
     * Reject quotation.
     */
    public function reject(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('reject', $quotation);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->quotationService->reject($quotation, $request->reason, $request->user());

        $quoteLabel = $quotation->quote_number ? "Quotation {$quotation->quote_number}" : 'Draft quotation';
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$quoteLabel} rejected."]);
        }

        return redirect()->back()->with('toast_info', "{$quoteLabel} returned for revision.");
    }

    /**
     * Delete a draft quotation.
     */
    public function destroy(DeleteQuotationRequest $request, Quotation $quotation): RedirectResponse|JsonResponse
    {
        $this->quotationService->deleteDraft($quotation, trim($request->validated('delete_reason')), $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Draft quotation deleted.']);
        }

        return redirect()->back()->with('toast_success', 'Draft quotation deleted.');
    }

    /**
     * Mark quotation as Sent to customer.
     */
    public function send(Quotation $quotation, SendQuotationRequest $request): RedirectResponse|JsonResponse
    {
        $this->quotationService->sendToCustomer($quotation, $request->user(), $request->validated());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Quotation {$quotation->quote_number} sent to customer."]);
        }

        return redirect()->back()->with('toast_success', "Quotation {$quotation->quote_number} sent to customer.");
    }

    /**
     * Mark quotation as Awarded.
     */
    public function award(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('award', $quotation);

        $this->quotationService->markAwarded($quotation, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "Quotation {$quotation->quote_number} marked as Awarded."]);
        }

        return redirect()->back()->with('toast_success', "Quotation {$quotation->quote_number} marked as Awarded.");
    }

    /**
     * Reopen an approved or sent quotation back to draft for editing.
     */
    public function reopen(Quotation $quotation, Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('reopen', $quotation);

        $documentRules = [];
        foreach ($request->file('revised_scope_documents', []) ?? [] as $index => $document) {
            $documentRules["revised_scope_documents.{$index}"] = [
                'file',
                'extensions:pdf,jpg,jpeg,png,dwg,xlsx,docx',
                'max:20480',
            ];
            if (strtolower($document->getClientOriginalExtension()) !== 'dwg') {
                $documentRules["revised_scope_documents.{$index}"][] = 'mimes:pdf,jpg,jpeg,png,xlsx,docx';
            }
        }

        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'engineer_id' => ['nullable', 'exists:users,id'],
            'revised_scope_documents' => ['nullable', 'array'],
            'revised_scope_documents.*' => ['file', 'extensions:pdf,jpg,jpeg,png,dwg,xlsx,docx', 'max:20480'],
        ] + $documentRules);

        $quote = $this->quotationService->reopenQuote(
            $quotation,
            $request->user(),
            $request->input('reason'),
            $request->filled('engineer_id') ? (int) $request->input('engineer_id') : null,
            $request->file('revised_scope_documents', []) ?? []
        );

        $quoteLabel = $quote->quote_number ? "Quotation {$quote->quote_number}" : 'Draft quotation';
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$quoteLabel} moved back to Draft.",
                'quotation' => $quote->load('lineItems'),
            ]);
        }

        return redirect()->to($this->builderUrl($quote->id, $request))
            ->with('toast_info', "{$quoteLabel} moved to Draft. You can now edit and re-submit for approval.");
    }

    /**
     * The output mode of a quotation opened or downloaded from the lists: project engineers always get the
     * technical quotation (no pricing), everyone else the one asked for. The quotation's own page
     * (previewPdf) offers every mode to all of them.
     */
    private function outputModeFor(Request $request, ?string $requested): ?string
    {
        return $request->user()->isEngineer() ? 'tech' : $requested;
    }

    /**
     * Download Branch-specific quotation PDF.
     */
    public function downloadPdf(Quotation $quotation, Request $request): Response
    {
        $this->authorize('downloadPdf', $quotation);

        $outputType = $this->outputModeFor($request, $request->get('output', $quotation->output_type));

        // ?inline=1 displays the PDF in the browser instead of downloading it
        return $this->pdfService->generateQuotationPdf($quotation, $outputType, $request->boolean('inline'));
    }

    /**
     * The builder's current form as the quotation PDF, without saving anything: shown inline for the live
     * preview and printing, downloaded (download=1), or as a web page for phones (on_screen=1). Works for unsaved quotations too (lead_id).
     */
    public function previewPdf(PreviewQuotationRequest $request): Response
    {
        $data = $request->validated();

        if (! empty($data['quotation_id'])) {
            $existing = Quotation::with(['lead.assignedEngineer', 'branch'])->findOrFail($data['quotation_id']);
            $this->authorize('view', $existing);
            $lead = $existing->lead;
            $quote = $existing->replicate();
            $quote->quote_number = $existing->quote_number ?: 'DRAFT';
        } else {
            $this->authorize('create', Quotation::class);
            $existing = null;
            $lead = Lead::accessibleBy($request->user())->with(['branch', 'assignedEngineer'])->findOrFail($data['lead_id']);
            $quote = new Quotation(Quotation::defaultsForLead($lead));
            $quote->quote_number = 'DRAFT';
            $quote->branch_id = $lead->branch_id;
        }

        $quote->fill(collect($data)->only(array_merge(QuotationService::HEADER_FIELDS, [
            'quote_date', 'validity_days', 'output_type', 'discount_type', 'discount_value', 'vat_rate',
            'technical_description', 'terms_conditions',
        ]))->all());
        $quote->quote_date ??= now();
        $quote->vat_rate ??= 0.05;
        $quote->setRelation('lead', $lead);
        $quote->setRelation('branch', $lead->branch);

        $lines = collect($this->quotationService->lineItemRows($data['items'] ?? [], $request->user(), $existing))
            ->map(fn (array $row) => new QuotationLineItem($row));
        $quote->setRelation('lineItems', $lines);
        $quote->forceFill($quote->totalsFor((float) $lines->sum('total_amount')));

        $outputMode = $data['preview_output'] ?? $quote->output_type ?? 'tax';
        if ($request->boolean('on_screen')) {
            return response($this->pdfService->quotationScreenView($quote, $outputMode));
        }

        $pdf = $this->pdfService->quotationPdf($quote, $outputMode);
        $quoteRef = $quote->quote_number ?: 'DRAFT';
        $fileName = "Quotation_{$quoteRef}_{$outputMode}.pdf";

        return $request->boolean('download') ? $pdf->download($fileName) : $pdf->stream($fileName);
    }

    /**
     * Upload one line item photo from the builder; the row keeps the returned path until the quotation is saved.
     */
    public function uploadLinePhoto(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('quotes.create') || $request->user()->can('quotes.edit'), 403);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'], // 5 MB
        ]);

        $path = $request->file('photo')->store('quotation_photos', 'public');

        return response()->json([
            'path' => $path,
            'url' => asset('storage/'.$path),
        ]);
    }

    /**
     * Upload one quotation attachment from the builder; the Attachments card keeps the returned path,
     * name and size until the quotation is saved (QuotationService::syncAttachments).
     */
    public function uploadAttachment(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('quotes.create') || $request->user()->can('quotes.edit'), 403);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'], // 20 MB, any type (same limit as lead attachments)
        ]);

        $file = $request->file('file');
        // any file is accepted, but it is stored under a random name with a harmless extension, so an uploaded
        // .php / .html / .svg can never run or render from public/storage; the original name is kept for display
        $ext = strtolower($file->getClientOriginalExtension());
        $safeExt = in_array($ext, QuotationAttachment::SAFE_EXTENSIONS, true) ? $ext : 'bin';
        $path = $file->storeAs('quotation_attachments', Str::random(40).'.'.$safeExt, 'public');

        return response()->json([
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'url' => asset('storage/'.$path),
        ]);
    }

    /**
     * The quotation as a printable web page, in the builder preview's design (lead page preview popup).
     */
    public function document(Quotation $quotation, Request $request): View
    {
        $this->authorize('downloadPdf', $quotation);

        $mode = in_array($request->get('output'), ['tax', 'notax', 'tech'], true)
            ? $request->get('output')
            : ($quotation->output_type ?: 'tax');
        $mode = $this->outputModeFor($request, $mode);

        $quotation->load(['lead.assignedEngineer', 'lineItems']);

        return view('quotations.document', ['quote' => $quotation, 'mode' => $mode]);
    }
}
