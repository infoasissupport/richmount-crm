<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class DashboardService
{
    /**
     * Compute role-tailored KPIs with real database metrics.
     */
    public function getKpis(User $user, string $period = 'month'): array
    {
        $role = $user->role_name;

        // Base scoped queries
        $leadQuery = Lead::accessibleBy($user);
        $quoteQuery = Quotation::accessibleBy($user);
        $projectQuery = Project::accessibleBy($user);
        $expenseQuery = Expense::accessibleBy($user);

        if ($user->isEngineer()) {
            // Engineer Tailored KPIs
            $myLeadsCount = Lead::where('assigned_engineer_id', $user->id)->count();
            // same quotations as the Awarded list this card opens
            $awardedQuotesCount = Quotation::accessibleBy($user)->where('status', 'awarded')->count();
            $myProjectsCount = Project::where('engineer_id', $user->id)->whereIn('status', ['open', 'inprogress'])->count();
            // the engineer's own transfers (sent or received) still waiting for the receiver or Accounts
            $myPendingTransfersCount = Transfer::pendingInvolving($user)->count();
            $myRejectedExpensesCount = Expense::where('user_id', $user->id)->where('status', 'rejected')->count();

            return [
                [
                    'key' => 'my_leads',
                    'label' => 'Total Leads',
                    'value' => number_format($myLeadsCount),
                    'icon' => 'users',
                    'note' => 'Assigned site leads',
                    'trend' => null,
                    'href' => route('leads.index'),
                ],
                [
                    'key' => 'my_quotes',
                    'label' => 'Awarded Quotations',
                    'value' => number_format($awardedQuotesCount),
                    'icon' => 'file-text',
                    'note' => 'Quotations won',
                    'trend' => null,
                    'href' => route('quotations.index', ['tab' => 'awarded']),
                ],
                [
                    'key' => 'my_projects',
                    'label' => 'My Active Projects',
                    'value' => number_format($myProjectsCount),
                    'icon' => 'briefcase',
                    'note' => 'Site execution active',
                    'trend' => null,
                    'href' => route('projects.index'),
                ],
                [
                    'key' => 'transfers_pending',
                    'label' => 'Pending',
                    'value' => number_format($myPendingTransfersCount),
                    'icon' => 'refresh',
                    'note' => 'Awaiting receiver or Accounts',
                    'trend' => null,
                    'href' => route('expenses.index').'#transfersTable',
                ],
                [
                    'key' => 'expenses_rejected',
                    'label' => 'Rejected',
                    'value' => number_format($myRejectedExpensesCount),
                    'icon' => 'alert',
                    'note' => 'To resubmit after fixing',
                    'trend' => null,
                    'href' => route('expenses.index', ['tab' => 'rejected']),
                ],
            ];
        }

        if ($user->isAccountant()) {
            // Accountant KPIs: the work waiting on Accounts, in the order it comes up
            $awaitingProjectCreation = Quotation::accessibleBy($user)->where('status', 'awarded')->whereDoesntHave('project')->count();
            $pendingPo = Project::accessibleBy($user)->where('status', 'popending')->count();
            $pendingExpenseApprovals = Expense::where('status', 'pending')->count();
            $pendingTransfers = Transfer::where(fn ($q) => $q->where('status', Transfer::STATUS_RECEIVER_APPROVED)
                ->orWhere(fn ($q) => $q->where('status', 'pending')->approvedByAccounts()))->count();
            // work completed (WCC issued) but no final invoice raised yet
            $pendingToInvoice = Project::accessibleBy($user)->where('status', 'completed')->count();

            return [
                [
                    'key' => 'awaiting_project_creation',
                    'label' => 'Awaiting Project Creation',
                    'value' => number_format($awaitingProjectCreation),
                    'icon' => 'trending-up',
                    'note' => 'Awarded quotes without a project',
                    'trend' => null,
                    'href' => route('projects.index').'#activationTable',
                ],
                [
                    'key' => 'pending_po',
                    'label' => 'Pending PO',
                    'value' => number_format($pendingPo),
                    'icon' => 'clock',
                    'note' => 'Projects waiting for the client PO',
                    'trend' => null,
                    'href' => route('projects.index', ['tab' => 'popending']),
                ],
                [
                    'key' => 'pending_approvals',
                    'label' => 'Pending Approvals',
                    'value' => number_format($pendingExpenseApprovals),
                    'icon' => 'alert',
                    'note' => 'Expense bills to review',
                    'trend' => null,
                    // the accountant reviews expense bills on the Expenses page (Pending Approval/Confirmation tab)
                    'href' => route('expenses.index').'#pendingExpensesTable',
                ],
                [
                    'key' => 'transfer_pending',
                    'label' => 'Transfer Pending',
                    'value' => number_format($pendingTransfers),
                    'icon' => 'wallet',
                    'note' => 'Internal transfers to confirm',
                    'trend' => null,
                    'href' => route('finance.index').'#pendingTransfersTable',
                ],
                [
                    'key' => 'pending_to_invoice',
                    'label' => 'Pending to Invoice',
                    'value' => number_format($pendingToInvoice),
                    'icon' => 'file-text',
                    'note' => 'Completed projects to invoice',
                    'trend' => null,
                    'href' => route('projects.index', ['tab' => 'completed']),
                ],
            ];
        }

        if ($user->isSuperAdmin()) {
            // Super Admin KPIs (prototype admin set): period totals, trend vs the same period last year
            $kpi = fn (...$args) => $this->periodKpi($period, ...$args);

            return [
                $kpi('leads', 'Total Leads', 'users',
                    fn ($a, $b) => (clone $leadQuery)->whereBetween('created_at', [$a, $b])->count(),
                    false, route('leads.index'), 'New enquiries this period'),
                $kpi('quotes', 'Quotations', 'file-text',
                    fn ($a, $b) => (clone $quoteQuery)->whereBetween('quote_date', $this->dateBounds($a, $b))->count(),
                    false, route('quotations.index'), 'Quotes issued this period'),
                $kpi('active_projects', 'Active Projects', 'briefcase',
                    fn ($a, $b) => (clone $projectQuery)
                        ->where('status', '!=', 'closed')
                        ->where('created_at', '<=', $b)
                        ->where(fn ($q) => $q->whereNull('actual_end_date')->orWhere('actual_end_date', '>=', $a->toDateString()))
                        ->count(),
                    false, route('projects.index'), 'Open and in progress'),
                $kpi('expenses', 'Total Expenses', 'wallet',
                    fn ($a, $b) => (float) (clone $expenseQuery)->whereNotIn('status', ['rejected', 'void'])->whereBetween('date', $this->dateBounds($a, $b))->sum('grand_total'),
                    // the expense history sits on Finance for super admins (as for accountants)
                    true, route('finance.index').'#expensesTable', 'Excluding rejected & voided claims'),
                $kpi('invoiced', 'Total Invoiced', 'invoice',
                    fn ($a, $b) => (float) Invoice::accessibleBy($user)->whereNotIn('status', ['draft', 'void'])->whereBetween('invoice_date', $this->dateBounds($a, $b))->sum('grand_total'),
                    true, route('finance.index'), 'Client billings issued'),
            ];
        }

        if ($user->isEstimation()) {
            // Estimation KPIs: active leads, quotations in draft / review, lead and quotation totals, and one empty
            // slot kept for a future figure (rendered as a blank card)
            $activeLeads = (clone $leadQuery)->whereNotIn('status', ['won', 'lost'])->count();
            $draftQuotes = (clone $quoteQuery)->whereIn('status', ['draft', 'submitted'])->count();

            return [
                [
                    'key' => 'active_leads',
                    'label' => 'Active Leads',
                    'value' => number_format($activeLeads),
                    'icon' => 'users',
                    'note' => 'Leads in sales pipeline',
                    'trend' => null,
                    'href' => route('leads.index'),
                ],
                [
                    'key' => 'draft_quotes',
                    'label' => 'Draft & Review',
                    'value' => number_format($draftQuotes),
                    'icon' => 'file-text',
                    'note' => 'Quotations being prepared',
                    'trend' => null,
                    'href' => route('quotations.index'),
                ],
                [
                    'key' => 'total_leads',
                    'label' => 'Total Leads',
                    'value' => number_format((clone $leadQuery)->count()),
                    'icon' => 'users',
                    'note' => 'All leads',
                    'trend' => null,
                    'href' => route('leads.index'),
                ],
                [
                    'key' => 'total_quotes',
                    'label' => 'Total Quotations',
                    'value' => number_format((clone $quoteQuery)->count()),
                    'icon' => 'file-text',
                    'note' => 'All quotations',
                    'trend' => null,
                    'href' => route('quotations.index'),
                ],
                [
                    'key' => 'placeholder',
                    'label' => 'Empty Slot for Future',
                    'value' => '—',
                    'placeholder' => true,
                ],
            ];
        }

        if ($user->isSiteInCharge()) {
            // Site in charge: active projects, and the expenses + internal transfers pending or rejected. Every count
            // covers the same records as the list its card opens
            $transferQuery = Transfer::accessibleBy($user);

            return [
                [
                    'key' => 'active_projects',
                    'label' => 'Active Projects',
                    'value' => number_format((clone $projectQuery)->whereIn('status', ['open', 'inprogress'])->count()),
                    'icon' => 'briefcase',
                    'note' => 'Open and in progress',
                    'trend' => null,
                    'href' => route('projects.index', ['tab' => 'active']),
                ],
                [
                    'key' => 'pending',
                    'label' => 'Pending',
                    'value' => number_format((clone $expenseQuery)->where('status', 'pending')->count()
                        + (clone $transferQuery)->awaitingApproval()->count()),
                    'icon' => 'clock',
                    'note' => 'Expenses and internal transfers waiting for approval',
                    'trend' => null,
                    'href' => route('expenses.index', ['tab' => 'pending', 'transfer_status' => 'awaiting']),
                ],
                [
                    'key' => 'rejected',
                    'label' => 'Rejected',
                    'value' => number_format((clone $expenseQuery)->where('status', 'rejected')->count()
                        + (clone $transferQuery)->where('status', 'rejected')->count()),
                    'icon' => 'alert',
                    'note' => 'Rejected expenses and internal transfers',
                    'trend' => null,
                    'href' => route('expenses.index', ['tab' => 'rejected', 'transfer_status' => 'rejected']),
                ],
            ];
        }
        // Custom user types: show KPI cards matching the permissions granted to that user type
        $kpi = fn (...$args) => $this->periodKpi($period, ...$args);
        $cards = [];

        if ($user->can('leads.view')) {
            $cards[] = $kpi('leads', 'Total Leads', 'users',
                fn ($a, $b) => (clone $leadQuery)->whereBetween('created_at', [$a, $b])->count(),
                false, route('leads.index'), 'Leads accessible to you');
        }
        if ($user->can('quotes.view')) {
            $cards[] = $kpi('quotes', 'Quotations', 'file-text',
                fn ($a, $b) => (clone $quoteQuery)->whereBetween('quote_date', $this->dateBounds($a, $b))->count(),
                false, route('quotations.index'), 'Quotes issued this period');
        }
        if ($user->can('projects.view')) {
            $cards[] = $kpi('active_projects', 'Active Projects', 'briefcase',
                fn ($a, $b) => (clone $projectQuery)
                    ->where('status', '!=', 'closed')
                    ->where('created_at', '<=', $b)
                    ->where(fn ($q) => $q->whereNull('actual_end_date')->orWhere('actual_end_date', '>=', $a->toDateString()))
                    ->count(),
                false, route('projects.index'), 'Open and in progress');
        }
        if ($user->can('expenses.view')) {
            $cards[] = $kpi('expenses', 'Total Expenses', 'wallet',
                fn ($a, $b) => (float) (clone $expenseQuery)->whereNotIn('status', ['rejected', 'void'])->whereBetween('date', $this->dateBounds($a, $b))->sum('grand_total'),
                true, route('expenses.index'), 'Excluding rejected & voided claims');
        }
        if ($user->can('transfers.view')) {
            $cards[] = [
                'key' => 'transfers_pending',
                'label' => 'Transfers Pending',
                'value' => number_format(Transfer::pendingInvolving($user)->count()),
                'icon' => 'refresh',
                'note' => 'Awaiting receiver or Accounts',
                'trend' => null,
                'href' => route('expenses.index').'#transfersTable',
            ];
        }

        return array_slice($cards, 0, 5);
    }

    /**
     * Compute 4-stage pipeline columns matching prototype.
     */
    public function getPipeline(User $user, string $period = '30'): array
    {
        $cutoffDate = match ($period) {
            '7' => now()->subDays(7),
            '90' => now()->subDays(90),
            'year' => now()->startOfYear(),
            'all' => Carbon::createFromTimestamp(0),
            default => now()->subDays(30),
        };

        $leads = Lead::accessibleBy($user)
            ->with(['assignedEngineer', 'branch'])
            ->where('created_at', '>=', $cutoffDate)
            ->latest('created_at')
            ->get();

        // Stage 1: New Leads
        $newItems = $leads->filter(fn ($l) => in_array(strtolower((string) $l->status), ['new', 'contacted', 'opened']))->values();

        // Stage 2: Draft Quotations / Proposals
        $draftItems = $leads->filter(fn ($l) => $l->status === 'proposal')->values();

        // Stage 3: Sent / Negotiation
        $sentItems = $leads->filter(fn ($l) => $l->status === 'negotiation')->values();

        // Stage 4: Awarded / Won
        $awardedItems = $leads->filter(fn ($l) => $l->status === 'won')->values();

        return [
            'new' => [
                'id' => 'new',
                'name' => 'New Leads',
                'count' => $newItems->count(),
                'items' => $this->formatPipelineItems($newItems),
                'foot_label' => 'Add Lead',
                'foot_icon' => 'plus',
                'foot_url' => route('leads.create'),
            ],
            'draft' => [
                'id' => 'draft',
                'name' => 'Draft Quotation',
                'count' => $draftItems->count(),
                'items' => $this->formatPipelineItems($draftItems),
                'foot_label' => 'Create Quotation',
                'foot_icon' => 'plus',
                'foot_url' => route('quotations.builder'),
            ],
            'sent' => [
                'id' => 'sent',
                'name' => 'Sent to Client',
                'count' => $sentItems->count(),
                'items' => $this->formatPipelineItems($sentItems),
                'foot_label' => 'View Sent Quotes',
                'foot_icon' => null,
                'foot_url' => route('quotations.index', ['tab' => 'sent']),
            ],
            'awarded' => [
                'id' => 'awarded',
                'name' => 'Awarded',
                'count' => $awardedItems->count(),
                'items' => $this->formatPipelineItems($awardedItems),
                'foot_label' => 'View Awarded',
                'foot_icon' => null,
                'foot_url' => route('quotations.index', ['tab' => 'awarded']),
            ],
        ];
    }

    /**
     * Lead Management KPIs (prototype set): leads and quotation counts for the period, trend vs last year.
     */
    public function getLeadKpis(User $user, string $period = 'all'): array
    {
        $leadQuery = Lead::accessibleBy($user);

        return [
            // project engineers see the leads they are working on, so their card reads "Active Leads"
            $this->periodKpi($period, 'leads', $user->isEngineer() ? 'Active Leads' : 'Total Leads', 'users',
                fn ($a, $b) => (clone $leadQuery)->whereBetween('created_at', [$a, $b])->count(),
                false, route('leads.index'), 'New enquiries this period'),
            ...$this->quotationStageKpis($user, $period),
        ];
    }

    /**
     * Quotations page KPIs (prototype set): quotation counts for the period, trend vs last year.
     */
    public function getQuotationKpis(User $user, string $period = 'all'): array
    {
        $quoteQuery = Quotation::accessibleBy($user);

        if ($user->isAccountant()) {
            $dates = fn ($a, $b) => $this->dateBounds($a, $b);

            return [
                $this->periodKpi($period, 'quotes', 'Total Quotations', 'file-text',
                    fn ($a, $b) => (clone $quoteQuery)->whereBetween('quote_date', $dates($a, $b))->count(),
                    false, route('quotations.index'), 'Quotes issued this period'),
                $this->periodKpi($period, 'approved_quotes', 'Approved Quotes', 'check-circle',
                    fn ($a, $b) => (clone $quoteQuery)->where('status', 'approved')->whereBetween('quote_date', $dates($a, $b))->count(),
                    false, route('quotations.index', ['tab' => 'approved'])),
                $this->periodKpi($period, 'awarded', 'Awarded Quotes', 'award',
                    fn ($a, $b) => (clone $quoteQuery)->where('status', 'awarded')->whereBetween('award_date', $dates($a, $b))->count(),
                    false, route('quotations.index', ['tab' => 'awarded'])),
            ];
        }

        return [
            $this->periodKpi($period, 'quotes', 'Quotations', 'file-text',
                fn ($a, $b) => (clone $quoteQuery)->whereBetween('quote_date', $this->dateBounds($a, $b))->count(),
                false, route('quotations.index'), 'Quotes issued this period'),
            ...$this->quotationStageKpis($user, $period),
        ];
    }

    /**
     * KPI cards shown on the web Lead Management and Quotations pages: project engineers don't get the
     * Quotations and Sent Quotations cards. The mobile API keeps the full set.
     *
     * @param  list<array<string, mixed>>  $kpis
     * @return list<array<string, mixed>>
     */
    public function kpisForWebPage(User $user, array $kpis): array
    {
        if (! $user->isEngineer()) {
            return $kpis;
        }

        return array_values(array_filter($kpis, fn (array $kpi) => ! in_array($kpi['key'], ['quotes', 'sent_quotes'], true)));
    }

    /**
     * Draft / Sent / Awarded quotation tiles shared by the Lead Management and Quotations pages.
     */
    protected function quotationStageKpis(User $user, string $period): array
    {
        $quoteQuery = Quotation::accessibleBy($user);
        $dates = fn ($a, $b) => $this->dateBounds($a, $b);

        // a project engineer's draft is no longer a draft once submitted; the others count everything not sent yet
        $draftStatuses = $user->isEngineer() ? ['draft'] : ['draft', 'pending', 'approved', 'rejected'];

        return [
            $this->periodKpi($period, 'draft_quotes', 'Draft Quotations', 'file-text',
                fn ($a, $b) => (clone $quoteQuery)->whereIn('status', $draftStatuses)->whereBetween('quote_date', $dates($a, $b))->count(),
                false, route('quotations.index', ['tab' => 'draft'])),
            // no sent date is stored, so sent quotations are counted by their quote date
            $this->periodKpi($period, 'sent_quotes', 'Sent Quotations', 'send',
                fn ($a, $b) => (clone $quoteQuery)->where('status', 'sent')->whereBetween('quote_date', $dates($a, $b))->count(),
                false, route('quotations.index', ['tab' => 'sent'])),
            $this->periodKpi($period, 'awarded', 'Awarded Quotes', 'award',
                fn ($a, $b) => (clone $quoteQuery)->where('status', 'awarded')->whereBetween('award_date', $dates($a, $b))->count(),
                false, route('quotations.index', ['tab' => 'awarded'])),
        ];
    }

    /**
     * Date-range bounds that include both date-only strings and midnight/intra-day datetimes.
     *
     * @return array{0: string, 1: string}
     */
    protected function dateBounds(Carbon $from, Carbon $to): array
    {
        return [
            $from->copy()->startOfDay()->toDateTimeString(),
            $to->copy()->endOfDay()->toDateTimeString(),
        ];
    }

    /**
     * Start of a period filter value (month, 7, 30, year, all).
     */
    public function periodStart(string $period): Carbon
    {
        return match ($period) {
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            'year' => now()->startOfYear(),
            'all' => Carbon::createFromTimestamp(0),
            default => now()->startOfMonth(),
        };
    }

    /**
     * One KPI tile for the period: $calc($from, $to) gives the value; the badge compares it with
     * the same period last year (no badge for "all time", "No data last year" when there is nothing to compare).
     */
    protected function periodKpi(string $period, string $key, string $label, string $icon, callable $calc, bool $money, string $href, ?string $description = null): array
    {
        $from = $this->periodStart($period);
        $to = now();
        $hasTrend = $period !== 'all';
        $current = $calc($from, $to);
        $previous = $hasTrend ? $calc($from->copy()->subYear(), $to->copy()->subYear()) : 0;
        $trend = null;
        $note = $description;

        if ($hasTrend && $previous) {
            $pct = ($current - $previous) / abs($previous) * 100;
            $trend = ['direction' => $pct >= 0 ? 'up' : 'down', 'pct' => (int) round(abs($pct))];
        } elseif ($hasTrend && $description === null) {
            $note = 'No data last year';
        }

        return [
            'key' => $key,
            'label' => $label,
            'value' => $money ? $this->formatAedCompact($current) : number_format($current),
            'icon' => $icon,
            'note' => $note,
            'trend' => $trend,
            'href' => $href,
        ];
    }

    /**
     * AED amount for KPI tiles: millions shortened to "AED 1.92M", otherwise whole dirhams.
     */
    protected function formatAedCompact(float $amount): string
    {
        return abs($amount) >= 1_000_000
            ? 'AED '.number_format($amount / 1_000_000, 2).'M'
            : 'AED '.number_format($amount);
    }

    /**
     * Format lead entities for pipeline cards.
     */
    protected function formatPipelineItems($leads): array
    {
        return $leads->map(function (Lead $l) {
            $engineerName = $l->assignedEngineer?->name ?? 'Unassigned';
            $initials = strtoupper(substr($l->customer_name ?: 'LD', 0, 2));

            return [
                'id' => $l->id,
                'lead_number' => $l->lead_number,
                'name' => $l->customer_name,
                'subject' => $l->subject ?: ($l->company_name ?: 'General Contracting Inquiry'),
                'engineer_name' => $engineerName,
                'initials' => $initials,
                'branch_code' => $l->branch?->code ?? 'DXB',
                'date' => $l->lead_date ? $l->lead_date->format('d M Y') : $l->created_at->format('d M Y'),
                'url' => route('leads.show', $l),
            ];
        })->all();
    }

    /**
     * Query Recent Leads with real backend filters & pagination.
     */
    public function getRecentLeads(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Lead::accessibleBy($user)
            ->with(['assignedEngineer', 'createdBy', 'branch', 'latestQuotation', 'projects'])
            ->withExists('quotations as has_existing_quotation');

        $query->search($filters['search'] ?? null);

        // Status filter
        if (! empty($filters['status'])) {
            $status = strtolower($filters['status']);
            if (in_array($status, ['revision req.', 'revision req', 'revision required', 'rejected'], true)) {
                $query->whereIn('status', ['Revision Req.', 'Rejected', 'Revision Required', 'rejected']);
            } else {
                $query->whereRaw('LOWER(status) = ?', [$status]);
            }
        }

        // Date Period filter
        if (! empty($filters['period'])) {
            $period = $filters['period'];
            $from = match ($period) {
                '7' => now()->subDays(7),
                '30' => now()->subDays(30),
                'year' => now()->startOfYear(),
                'all' => null,
                default => now()->startOfMonth(),
            };

            if ($from) {
                $query->where('created_at', '>=', $from);
            }
        }

        $dateDirection = in_array($filters['lead_sort'] ?? null, ['asc', 'desc'], true) ? $filters['lead_sort'] : null;

        return $query->when($dateDirection, fn ($q) => $q->orderByLeadDate($dateDirection))
            ->latest('created_at')
            ->latest('id')
            ->paginate(5)
            ->withQueryString();
    }

    /**
     * Query Recent Quotations for Accountant dashboard with real backend filters & pagination.
     */
    public function getRecentQuotations(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Quotation::accessibleBy($user)
            ->with(['lead.assignedEngineer', 'branch', 'preparedBy']);

        // Search filter
        if (! empty($filters['search'])) {
            $term = '%'.trim($filters['search']).'%';
            $query->where(function ($q) use ($term) {
                $q->where('quote_number', 'like', $term)
                    ->orWhereHas('lead', fn ($lq) => $lq->where('company_name', 'like', $term)->orWhere('subject', 'like', $term))
                    ->orWhereHas('preparedBy', fn ($pq) => $pq->where('name', 'like', $term));
            });
        }

        // Status filter
        if (! empty($filters['status'])) {
            $query->where('status', strtolower($filters['status']));
        }

        // Date Period filter
        if (! empty($filters['period'])) {
            $period = $filters['period'];
            $from = match ($period) {
                '7' => now()->subDays(7),
                '30' => now()->subDays(30),
                'year' => now()->startOfYear(),
                'all' => null,
                default => now()->startOfMonth(),
            };

            if ($from) {
                $query->where('quote_date', '>=', $from->toDateString());
            }
        }

        $dateDirection = ($filters['quote_sort'] ?? null) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy('quote_date', $dateDirection)
            ->orderBy('id', $dateDirection)
            ->paginate(5)
            ->withQueryString();
    }

    /**
     * Return complete dashboard summary data for mobile app and API.
     */
    public function getDashboardPayload(User $user): array
    {
        return [
            // the web dashboard's blank placeholder card is left out of the API
            'kpis' => array_values(array_filter($this->getKpis($user), fn (array $kpi): bool => empty($kpi['placeholder']))),
            'pipeline' => $this->getPipeline($user),
            'branches' => Branch::active()->get(['id', 'name', 'code', 'country']),
            'quick_stats' => [
                'total_leads' => Lead::accessibleBy($user)->count(),
                'open_projects' => Project::accessibleBy($user)->whereIn('status', ['open', 'inprogress'])->count(),
                'unpaid_invoices' => Invoice::where('status', 'sent')->count(),
                'cash_balance' => (float) $user->cash_balance,
            ],
        ];
    }
}
