<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotation\AutosaveQuotationRequest;
use App\Http\Requests\Quotation\StoreQuotationRequest;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationContact;
use App\Models\QuotationLineItem;
use App\Models\QuotationTemplate;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuotationApiController extends Controller
{
    public function __construct(protected QuotationService $quotationService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Quotation::class);

        $baseQuery = Quotation::accessibleBy($request->user());
        $period = (string) $request->get('period', 'all');

        $quotations = (clone $baseQuery)
            ->with(['lead.assignedEngineer', 'branch', 'preparedBy'])
            ->when($request->filled('status') && $request->status !== 'all', function ($q) use ($request) {
                if ($request->status === 'awaiting_project') {
                    $q->where('status', 'awarded')->whereDoesntHave('project');
                } else {
                    $q->where('status', $request->status);
                }
            })
            ->when($request->filled('branch_id'), fn($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->filled('lead_id'), fn($q) => $q->where('lead_id', $request->lead_id))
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
                $q->where(fn($sq) => $sq->where('quote_number', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('lead', fn($lq) => $lq->where('company_name', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)));
            })
            ->latest()
            ->paginate((int) $request->get('per_page', 15));

        $kpiCards = app(DashboardService::class)->getQuotationKpis($request->user(), $period);

        return response()->json([
            'success' => true,
            'kpi_cards' => $kpiCards,
            'kpis' => [
                'total' => (clone $baseQuery)->count(),
                'draft' => (clone $baseQuery)->where('status', 'draft')->count(),
                'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
                'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
                'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
                'sent' => (clone $baseQuery)->where('status', 'sent')->count(),
                'awarded' => (clone $baseQuery)->where('status', 'awarded')->count(),
            ],
            'data' => $quotations,
        ]);
    }

    public function store(StoreQuotationRequest $request): JsonResponse
    {
        $lead = Lead::findOrFail($request->lead_id);

        if ($existingQuote = $lead->quotations()->latest('id')->first()) {
            $message = ($existingQuote->quote_number ? "Quotation {$existingQuote->quote_number}" : 'A quotation') . ' already exists for this lead. Please edit the existing quotation instead.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['lead_id' => [$message]],
                'existing_quotation_id' => $existingQuote->id,
            ], 422);
        }

        $quote = $this->quotationService->createDraft($lead, $request->validated(), $request->user());
        $outcome = $request->boolean('submit_for_approval')
            ? $this->quotationService->finalizeAfterSave(
                $quote,
                $request->user(),
                $request->only(['share_mode', 'output_mode', 'recipient', 'message'])
            )
            : null;
        $quote = $quote->fresh();

        $createMessage = match ($outcome) {
            'approved_and_sent' => "Quotation {$quote->quote_number} created, approved and sent to customer.",
            'approved' => $quote->quote_number ? "Quotation {$quote->quote_number} created and approved." : 'Quotation created and approved.',
            'submitted' => $quote->quote_number ? "Quotation {$quote->quote_number} created and submitted for approval." : 'Draft quotation created and submitted for approval.',
            default => 'Draft quotation created.',
        };

        return response()->json([
            'success' => true,
            'message' => $createMessage,
            'quotation' => $quote->load(['lead.branch', 'lead.assignedEngineer', 'branch', 'preparedBy', 'lineItems', 'attachments', 'histories.user', 'project']),
        ], 201);
    }

    public function update(StoreQuotationRequest $request, Quotation $quotation): JsonResponse
    {
        $this->authorize('update', $quotation);

        $quote = $this->quotationService->autosaveDraft($quotation, $request->validated(), $request->user());
        $outcome = $request->boolean('submit_for_approval')
            ? $this->quotationService->finalizeAfterSave(
                $quote,
                $request->user(),
                $request->only(['share_mode', 'output_mode', 'recipient', 'message'])
            )
            : null;
        $quote = $quote->fresh();

        $quoteLabel = $quote->quote_number ? "Quotation {$quote->quote_number}" : 'Draft quotation';
        $updateMessage = match ($outcome) {
            'approved_and_sent' => "{$quoteLabel} approved and sent to customer.",
            'approved' => "{$quoteLabel} saved and approved.",
            'submitted' => "{$quoteLabel} saved and submitted for approval.",
            default => "{$quoteLabel} saved.",
        };

        return response()->json([
            'success' => true,
            'message' => $updateMessage,
            'quotation' => $quote->load(['lead.branch', 'lead.assignedEngineer', 'branch', 'preparedBy', 'approvedBy', 'lineItems', 'attachments', 'histories.user', 'project']),
        ]);
    }

    public function show(Quotation $quotation): JsonResponse
    {
        $this->authorize('view', $quotation);

        return response()->json([
            'success' => true,
            'quotation' => $quotation->load(['lead.branch', 'lead.assignedEngineer', 'branch', 'preparedBy', 'approvedBy', 'lineItems', 'attachments', 'histories.user', 'project']),
        ]);
    }

    public function builderMeta(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Quotation::class);

        $user = $request->user();
        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::accessibleBy($user)
                ->with(['branch', 'assignedEngineer'])
                ->findOrFail($request->integer('lead_id'));
        }

        $branchId = $lead?->branch_id ?? ($user->all_branches ? null : $user->branch_id);
        $engineers = User::where('role_name', 'engineer')
            ->when($branchId, fn ($q) => $q->where(fn ($sq) => $sq->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        $departmentLabels = [
            'construction' => 'Construction',
            'interior' => 'Interior & Fit-Out',
            'renovation' => 'Renovation',
            'mep' => 'MEP Works',
        ];

        $standardScopes = [
            'construction' => "1. Mobilization, site preparation, and statutory safety approvals.\n2. Execution of civil and structural concrete works as per approved drawings.\n3. Blockwork, thermal insulation, and cement plaster finishes.\n4. MEP first-fix piping, conduits, and service sleeve coordination.\n5. Testing, compressive cube curing, quality audits, and handover.",
            'interior' => "1. Detailed dimensional site survey, layout setting-out, and material approvals.\n2. Supply and installation of gypsum partition walls and acoustic ceiling systems.\n3. Premium architectural floor/wall finishes and custom joinery fabrication.\n4. MEP second-fix, recessed LED lighting fixtures, and HVAC diffuser alignment.\n5. Snagging inspection, comprehensive deep cleaning, and project handover.",
            'renovation' => "1. Protection of existing structures, isolation of utilities, and controlled demolition.\n2. Surface remediation, concrete repairs, and substrate preparation.\n3. Installation of specified architectural finishes, cabinetry, and fixtures.\n4. Modernization and pressure testing of MEP distribution networks.\n5. Safe debris removal to approved municipal sites and final commissioning.",
            'mep' => "1. Shop drawing review, engineering submittals, and civil defense compliance.\n2. Supply, installation, and pressure testing of HVAC ductwork and refrigerant piping.\n3. Electrical cable containment, distribution boards, wiring, and earthing.\n4. Hot/cold water plumbing networks and gravity drainage system installation.\n5. System balancing, electrical megger testing, hydro-testing, and O&M handover.",
        ];

        $sectionPresets = [
            ['title' => 'PRELIMINARIES', 'hint' => 'Mobilization, Tarkhees approvals, Site setup', 'highlight' => true],
            ['title' => 'SCOPE OF WORK', 'hint' => 'The main works being quoted', 'highlight' => true],
            ['title' => 'ADDITIONAL WORK', 'hint' => 'Extra works on top of the main scope', 'highlight' => true],
            ['title' => 'OPTIONAL ITEMS', 'hint' => 'Items the client may choose to add', 'highlight' => true],
            ['title' => 'DEMOLITION & SITE PREPARATION', 'hint' => 'Dismantling, clearing & waste disposal', 'highlight' => false],
            ['title' => 'CIVIL & MASONRY WORKS', 'hint' => 'Blockwork, plastering, screed & concrete', 'highlight' => false],
            ['title' => 'MEP WORKS', 'hint' => 'Electrical, containment & plumbing', 'highlight' => false],
            ['title' => 'HVAC & AIR CONDITIONING', 'hint' => 'Ducting, FCU, diffuser & insulation', 'highlight' => false],
            ['title' => 'CEILING & GYPSUM PARTITIONS', 'hint' => 'False ceilings, drywalls, acoustic grid', 'highlight' => false],
            ['title' => 'JOINERY & CARPENTRY', 'hint' => 'Doors, cabinetry, wall cladding & veneer', 'highlight' => false],
            ['title' => 'FLOORING & WALL FINISHES', 'hint' => 'Tiles, marble, vinyl & painting', 'highlight' => false],
            ['title' => 'GLASS & ALUMINIUM WORKS', 'hint' => 'Glass partitions, doors & shop fronts', 'highlight' => false],
        ];

        $termsCatalog = [
            'Permits & Site' => [
                'All Permits & Approvals mentioned will be taken by Rich Mount & all others should be arranged by the Client.',
                'Electricity, Storage & Water source to be provided by Client.',
                'Client to provide free access to the site during working hours.',
                'Authority approvals, permits and NOC fees are excluded unless stated.',
            ],
            'Validity & Price' => [
                'Quotation validity up to 30 days.',
                'The price mentioned in the proposal is for the whole project. Price may vary in case of part work.',
                'No Retention to be withheld. All items remain the property of Rich Mount until paid in full.',
                'Any work outside the quoted scope will be charged as a variation.',
            ],
            'Schedule' => [
                'Commencement: Work starts immediately after getting the confirmation.',
                'Project Completion Period: Immediately after all approvals and permits.',
                'Project Completion Period: To be discussed.',
            ],
            'Warranty' => [
                'Warranty: 1 Year Workmanship & Material Warranty.',
                'Warranty does not cover misuse, accidental damage or normal wear and tear.',
            ],
        ];

        $paymentTermsCatalog = [
            'Payment arrangement' => [
                '100% Advance before starting the work.',
                '50% Advance against security cheque and balance after completion of work.',
                '50% Advance and balance after completion of work.',
                '30 Days after completion of work.',
                '50% Advance, 40% progressive against delivery and installation, 10% upon handover.',
            ],
            'Invoicing' => [
                'All invoices will be charged 5% VAT as per UAE law.',
                'Payment Cheque or Bank Payee to: RICH MOUNT CONTRACTING & INTERIORS L.L.C.',
            ],
        ];

        return response()->json([
            'success' => true,
            'types' => Quotation::TYPES,
            'client_addresses' => Quotation::CLIENT_ADDRESSES,
            'units' => QuotationLineItem::UNITS,
            'validity_options' => [15, 30, 45, 60, 90],
            'output_modes' => [
                ['value' => 'tax', 'label' => 'Quote with Total + Tax (5%)'],
                ['value' => 'notax', 'label' => 'Quote with Total without Tax'],
                ['value' => 'tech', 'label' => 'Technical Quote (No Pricing)'],
            ],
            'section_presets' => $sectionPresets,
            'catalog' => config('quotation_catalog', []),
            'department_labels' => $departmentLabels,
            'standard_scopes' => $standardScopes,
            'default_terms' => Quotation::DEFAULT_TERMS,
            'default_payment_terms' => Quotation::DEFAULT_PAYMENT_TERMS,
            'terms_catalog' => $termsCatalog,
            'payment_terms_catalog' => $paymentTermsCatalog,
            'engineers' => $engineers,
            'templates' => QuotationTemplate::orderBy('name')->get(['id', 'kind', 'name', 'body', 'created_by_id']),
            'contacts' => QuotationContact::orderBy('name')->get(['id', 'name', 'position', 'phone', 'created_by_id']),
            'can_override_amount' => $user->can('quotes.approve'),
            'lead' => $lead ? [
                'id' => $lead->id,
                'lead_number' => $lead->lead_number,
                'company_name' => $lead->company_name,
                'contact_person' => $lead->contact_person,
                'phone' => $lead->phone,
                'subject' => $lead->subject,
                'rfq_number' => $lead->rfq_number,
                'department' => $lead->department,
                'department_label' => $lead->departmentLabel(),
                'branch_name' => $lead->branch?->name,
                'quote_format' => $lead->branch?->quote_format,
                'assigned_engineer_name' => $lead->assignedEngineer?->name,
            ] : null,
            'defaults' => $lead ? Quotation::defaultsForLead($lead) : null,
        ]);
    }

    public function autosave(AutosaveQuotationRequest $request, Quotation $quotation): JsonResponse
    {
        $this->authorize('update', $quotation);

        $quote = $this->quotationService->autosaveDraft($quotation, $request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Draft autosaved.',
            'auto_saved_at' => $quote->auto_saved_at->toIso8601String(),
            'totals' => [
                'subtotal' => (float) $quote->subtotal,
                'discount' => (float) $quote->discount_amount,
                'taxable' => (float) $quote->taxable_amount,
                'vat' => (float) $quote->vat_amount,
                'grand_total' => (float) $quote->grand_total,
            ],
        ]);
    }

    public function clone(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('create', Quotation::class);

        $clone = $this->quotationService->cloneQuote($quotation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation cloned successfully.',
            'quotation' => $clone->load('lineItems'),
        ], 201);
    }

    public function submit(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('submit', $quotation);

        $this->quotationService->submitForApproval($quotation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation submitted for approval.',
        ]);
    }

    public function approve(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('approve', $quotation);

        $this->quotationService->approve($quotation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation approved.',
        ]);
    }

    public function approveAndSend(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('approve', $quotation);

        $user = $request->user();
        abort_unless(
            ($user->isEstimation() || $user->isSuperAdmin())
                && $user->can('quotes.send')
                && $user->canAccessBranch($quotation->branch_id),
            403
        );

        $sendData = $request->validate([
            'share_mode' => ['nullable', 'string', Rule::in(Quotation::SHARE_MODES)],
            'output_mode' => ['nullable', 'string', 'max:40'],
            'recipient' => ['nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        $sentQuote = $this->quotationService->approveAndSend($quotation, $user, $sendData);

        return response()->json([
            'success' => true,
            'message' => "Quotation {$sentQuote->quote_number} approved and sent to customer.",
            'quotation' => $sentQuote->load(['lead.branch', 'lead.assignedEngineer', 'branch', 'preparedBy', 'approvedBy', 'lineItems', 'attachments', 'histories.user', 'project']),
        ]);
    }

    public function reject(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('reject', $quotation);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->quotationService->reject($quotation, $request->reason, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation rejected.',
        ]);
    }

    public function send(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('send', $quotation);

        $this->quotationService->sendToCustomer($quotation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation marked as Sent to customer.',
        ]);
    }

    public function award(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('award', $quotation);

        $this->quotationService->markAwarded($quotation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Quotation marked as Awarded.',
        ]);
    }

    public function reopen(Quotation $quotation, Request $request): JsonResponse
    {
        $this->authorize('reopen', $quotation);

        $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'engineer_id' => ['nullable', 'exists:users,id'],
        ]);

        $quote = $this->quotationService->reopenQuote(
            $quotation,
            $request->user(),
            $request->input('reason'),
            $request->filled('engineer_id') ? (int) $request->input('engineer_id') : null
        );

        $quoteLabel = $quote->quote_number ? "Quotation {$quote->quote_number}" : 'Draft quotation';

        return response()->json([
            'success' => true,
            'message' => "{$quoteLabel} moved back to Draft.",
            'quotation' => $quote->load('lineItems'),
        ]);
    }
}
