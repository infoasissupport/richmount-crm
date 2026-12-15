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
            $myQuotesCount = Quotation::where('prepared_by_id', $user->id)->count();
            $myProjectsCount = Project::where('assigned_engineer_id', $user->id)->whereIn('status', ['open', 'inprogress'])->count();
            // the engineer's own transfers (sent or received) still waiting for the receiver or Accounts
            $myPendingTransfersCount = Transfer::pendingInvolving($user)->count();
            $myRejectedExpensesCount = Expense::where('user_id', $user->id)->where('status', 'rejected')->count();

            return [
                [
                    'key' => 'my_leads',
                    'label' => 'My Leads',
                    'value' => number_format($myLeadsCount),
                    'icon' => 'users',
                    'note' => 'Assigned site leads',
                    'trend' => null,
                    'href' => route('leads.index'),
                ],
                [
                    'key' => 'my_quotes',
                    'label' => 'My Quotations',
                    'value' => number_format($myQuotesCount),
                    'icon' => 'file-text',
                    'note' => 'Estimations prepared',
                    'trend' => null,
                    'href' => route('quotations.index'),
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
                    'label' => 'Transfers Pending',
                    'value' => number_format($myPendingTransfersCount),
                    'icon' => 'refresh',
                    'note' => 'Awaiting receiver or Accounts',
                    'trend' => null,
                    'href' => route('expenses.index').'#transfersTable',
                ],
                [
                    'key' => 'expenses_rejected',
                    'label' => 'Expense Rejected',
                    'value' => number_format($myRejectedExpensesCount),
                    'icon' => 'alert',
                    'note' => 'To resubmit after fixing',
                    'trend' => null,
                    'href' => route('expenses.index', ['tab' => 'rejected']),
                ],
            ];
        }

        if ($user->isAccountant()) {
            // Accountant Tailored KPIs
            $awardedQuotes = Quotation::where('status', 'awarded')->count();
            $awaitingActivation = Project::where('status', 'popending')->count();
            $pendingApprovals = Expense::where('status', 'pending')->count() + Transfer::where(fn ($q) => $q->where('status', Transfer::STATUS_RECEIVER_APPROVED)->orWhere(fn ($q) => $q->where('status', 'pending')->approvedByAccounts()))->count();
            $clearedExpenses = Expense::where('status', 'approved')->sum('grand_total');
            $totalInvoiced = Invoice::whereNotIn('status', ['draft', 'void'])->sum('grand_total');

            return [
                [
                    'key' => 'awarded',
                    'label' => 'Awarded Quotes',
                    'value' => number_format($awardedQuotes),
                    'icon' => 'trending-up',
                    'note' => 'Ready for project PO',
                    'trend' => null,
                    'href' => route('quotations.index', ['tab' => 'awarded']),
                ],
                [
                    'key' => 'awaiting_activation',
                    'label' => 'Awaiting Activation',
                    'value' => number_format($awaitingActivation),
                    'icon' => 'clock',
                    'note' => 'Projects pending PO',
                    'trend' => null,
                    'href' => route('projects.index'),
                ],
                [
                    'key' => 'pending_approvals',
                    'label' => 'Pending Approvals',
                    'value' => number_format($pendingApprovals),
                    'icon' => 'alert',
                    'note' => 'Expenses & transfers to review',
                    'trend' => null,
                    // the accountant reviews expense bills on the Expenses page (Pending Approval/Confirmation tab)
                    'href' => route('expenses.index').'#pendingExpensesTable',
                ],
                [
                    'key' => 'expenses',
                    'label' => 'Cleared Expenses',
                    'value' => 'AED '.number_format($clearedExpenses, 2),
                    'icon' => 'wallet',
                    'note' => 'Total approved costs',
                    'trend' => null,
                    'href' => route('finance.index').'#expensesTable',
                ],
                [
                    'key' => 'invoiced',
                    'label' => 'Total Invoiced',
                    'value' => 'AED '.number_format($totalInvoiced, 2),
                    'icon' => 'file-text',
                    'note' => 'Client billings issued',
                    'trend' => null,
                    'href' => route('finance.index'),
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
                    fn ($a, $b) => (float) (clone $expenseQuery)->where('status', '!=', 'rejected')->whereBetween('date', $this->dateBounds($a, $b))->sum('grand_total'),
                    // the expense history sits on Finance for super admins (as for accountants)
                    true, route('finance.index').'#expensesTable', 'Excluding rejected claims'),
                $kpi('invoiced', 'Total Invoiced', 'invoice',
                    fn ($a, $b) => (float) Invoice::accessibleBy($user)->whereNotIn('status', ['draft', 'void'])->whereBetween('invoice_date', $this->dateBounds($a, $b))->sum('grand_total'),
                    true, route('finance.index'), 'Client billings issued'),
            ];
        }

        // Estimation KPIs
        $activeLeads = (clone $leadQuery)->whereNotIn('status', ['won', 'lost'])->count();
        $pipelineValue = (clone $leadQuery)->whereNotIn('status', ['won', 'lost'])->sum('estimated_value');
        $draftQuotes = (clone $quoteQuery)->whereIn('status', ['draft', 'submitted'])->count();
        $sentQuotes = (clone $quoteQuery)->where('status', 'sent')->count();
        $awardedQuotes = (clone $quoteQuery)->where('status', 'awarded')->count();
        $totalQuotes = (clone $quoteQuery)->count();
        $winRate = $totalQuotes > 0 ? round(($awardedQuotes / $totalQuotes) * 100) : 0;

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
                'key' => 'pipeline_value',
                'label' => 'Pipeline Value',
                'value' => 'AED '.number_format($pipelineValue, 0),
                'icon' => 'trending-up',
                'note' => 'Estimated open quotation value',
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
                'key' => 'sent_quotes',
                'label' => 'Sent to Client',
                'value' => number_format($sentQuotes),
                'icon' => 'clock',
                'note' => 'Awaiting customer award',
                'trend' => null,
                'href' => route('quotations.index', ['tab' => 'sent']),
            ],
            [
                'key' => 'awarded',
                'label' => "Awarded ({$winRate}% Win)",
                'value' => number_format($awardedQuotes),
                'icon' => 'briefcase',
                'note' => 'Won commercial contracts',
                'trend' => null,
                'href' => route('quotations.index', ['tab' => 'awarded']),
            ],
        ];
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
            $this->periodKpi($period, 'leads', 'Total Leads', 'users',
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
        $quoteQuery = Quotation::accessibleBy($user)->withoutEngineerDraftsFor($user);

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
     * Draft / Sent / Awarded quotation tiles shared by the Lead Management and Quotations pages.
     */
    protected function quotationStageKpis(User $user, string $period): array
    {
        $quoteQuery = Quotation::accessibleBy($user)->withoutEngineerDraftsFor($user);
        $dates = fn ($a, $b) => $this->dateBounds($a, $b);

        return [
            $this->periodKpi($period, 'draft_quotes', 'Draft Quotations', 'file-text',
                fn ($a, $b) => (clone $quoteQuery)->whereIn('status', ['draft', 'pending', 'approved', 'rejected'])->whereBetween('quote_date', $dates($a, $b))->count(),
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
            ->with(['assignedEngineer', 'createdBy', 'branch', 'latestQuotation', 'projects']);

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

        return $query->latest('created_at')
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

        return $query->latest('quote_date')
            ->orderByDesc('id')
            ->paginate(5)
            ->withQueryString();
    }

    /**
     * Return complete dashboard summary data for mobile app and API.
     */
    public function getDashboardPayload(User $user): array
    {
        return [
            'kpis' => $this->getKpis($user),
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
