<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use App\Support\ExpenseCategory;
use App\Support\ReportCell;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    /**
     * Quotation statuses that still have to go out to the client.
     */
    public const QUOTE_STATUSES_PENDING_TO_SEND = ['draft', 'pending', 'approved', 'rejected'];

    /**
     * Lead list filters on the estimation report, keyed by the ?view= value.
     */
    public const ESTIMATION_LEAD_VIEWS = ['all', 'open', 'sent', 'awarded', 'pending'];

    /**
     * Figure names on the estimation report, keyed by the ?view= value.
     */
    public const ESTIMATION_LEAD_VIEW_LABELS = [
        'all' => 'Number of Leads',
        'open' => 'Not Assigned / Not Quoted',
        'sent' => 'Quotes Sent',
        'awarded' => 'Quotes Awarded',
        'pending' => 'Quotes Pending to Send',
    ];

    /**
     * Search box name for screen readers on the estimation report, keyed by the ?view= value.
     */
    public const ESTIMATION_LEAD_SEARCH_LABELS = [
        'all' => 'Search leads',
        'open' => 'Search not assigned / not quoted',
        'sent' => 'Search quotes sent',
        'awarded' => 'Search quotes awarded',
        'pending' => 'Search quotes pending to send',
    ];

    /**
     * Leads the estimation user can see, within the report's date range and search (lead fields or current quote number).
     *
     * @param  array{search?: ?string, date_from?: ?string, date_to?: ?string}  $filters
     */
    public function estimationLeadsQuery(User $user, array $filters = []): Builder
    {
        return Lead::accessibleBy($user)
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $q, string $term) => $q->where(fn (Builder $match) => $match
                ->search($term)
                ->orWhereHas('latestQuotation', fn (Builder $quote) => $quote->where('quote_number', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->when($filters['date_from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('lead_date', '>=', $from))
            ->when($filters['date_to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('lead_date', '<=', $to));
    }

    /**
     * Narrows the estimation leads to one figure on the report: not assigned or not quoted, or by the status of
     * the lead's current (latest) quotation.
     */
    public function applyEstimationLeadView(Builder $query, string $view): Builder
    {
        return match ($view) {
            'open' => $query->where(fn (Builder $q) => $q->whereNull('assigned_engineer_id')->orWhereDoesntHave('quotations')),
            'sent' => $this->whereLatestQuoteStatus($query, ['sent']),
            'awarded' => $this->whereLatestQuoteStatus($query, ['awarded']),
            'pending' => $this->whereLatestQuoteStatus($query, self::QUOTE_STATUSES_PENDING_TO_SEND),
            default => $query,
        };
    }

    /**
     * Lead and quotation counts for the estimation report figures (one current quotation per lead).
     *
     * @param  array{search?: ?string, date_from?: ?string, date_to?: ?string}  $filters
     * @return array{all: int, open: int, sent: int, awarded: int, pending: int}
     */
    public function estimationLeadCounts(User $user, array $filters = []): array
    {
        $counts = [];
        foreach (self::ESTIMATION_LEAD_VIEWS as $view) {
            $counts[$view] = $this->applyEstimationLeadView($this->estimationLeadsQuery($user, $filters), $view)->count();
        }

        return $counts;
    }

    /**
     * Every row of the estimation Leads & Quotations report, for the Excel and PDF exports.
     *
     * @param  Collection<int, Lead>  $leads  with assignedEngineer, createdBy and latestQuotation loaded
     * @param  array{search?: ?string, date_from?: ?string, date_to?: ?string}  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function estimationLeadReport(Collection $leads, array $filters, string $view): array
    {
        $rows = $leads->values()
            ->map(fn (Lead $lead, int $index) => [
                $index + 1,
                $lead->lead_number,
                $lead->lead_date,
                $lead->customer_name ?: $lead->company_name,
                $lead->subject,
                $lead->departmentLabel(),
                $lead->assignedEngineer?->name ?? ReportCell::pill('Not Assigned', 'red'),
                $lead->createdBy?->name,
                $lead->latestQuotation?->quote_number,
                ReportCell::pill($lead->latestQuotation?->statusLabel() ?? 'Not Quoted', $lead->latestQuotation?->statusTone() ?? 'gray'),
                $lead->latestQuotation ? (float) $lead->latestQuotation->grand_total : null,
            ])
            ->all();

        $title = $view === 'all' ? 'Leads and Quotations' : str_replace('/', '-', self::ESTIMATION_LEAD_VIEW_LABELS[$view]);

        return [
            'title' => $title,
            'filters' => array_values(array_filter([
                ($filters['date_from'] ?? null) ? "From: {$filters['date_from']}" : null,
                ($filters['date_to'] ?? null) ? "To: {$filters['date_to']}" : null,
                ($filters['search'] ?? null) ? "Search: {$filters['search']}" : null,
            ])),
            'summary' => [],
            'tables' => [
                [
                    'title' => $title,
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Lead No', 'type' => 'code'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Client Name', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Department', 'type' => 'text', 'under' => true],
                        ['label' => 'Assigned Engineer', 'type' => 'person'],
                        ['label' => 'Estimation User', 'type' => 'person'],
                        ['label' => 'Quotation', 'type' => 'code'],
                        ['label' => 'Quote Status', 'type' => 'text'],
                        ['label' => 'Quote Value (AED)', 'type' => 'amount'],
                    ],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * A user's petty cash ledger for the Excel and PDF exports, in the order given.
     *
     * @param  list<array<string, mixed>>  $history  rows of engineerCashLedger()
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function pettyCashReport(User $user, array $history): array
    {
        // the engineer's and site in charge's page has no notes column
        $withNotes = ! $user->isEngineer() && ! $user->isSiteInCharge();
        $totalDebit = round(array_sum(array_column($history, 'in')), 2);
        $totalCredit = round(array_sum(array_column($history, 'out')), 2);

        return [
            'title' => "{$user->name}_Petty Cash",
            'filters' => [],
            'summary' => [],
            'tables' => [
                [
                    'title' => 'Petty Cash',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Reference No', 'type' => 'reference'],
                        ['label' => 'Entry', 'type' => 'text'],
                        ['label' => 'Particulars', 'type' => 'particulars'],
                        ...($withNotes ? [['label' => 'Notes', 'type' => 'text']] : []),
                        ['label' => 'Dr. In (AED)', 'type' => 'money_in'],
                        ['label' => 'Cr. Out (AED)', 'type' => 'money_out'],
                        ['label' => 'Balance (AED)', 'type' => 'balance'],
                    ],
                    'rows' => array_map(fn (array $entry, int $index): array => [
                        $index + 1,
                        Carbon::parse($entry['date']),
                        $entry['reference'],
                        ReportCell::pill($entry['type_label'], ...self::ledgerEntryStyle($entry['type'])),
                        $entry['description'],
                        ...($withNotes ? [self::ledgerEntryNotes($entry)] : []),
                        $entry['in'] > 0 ? $entry['in'] : null,
                        $entry['out'] > 0 ? $entry['out'] : null,
                        $entry['balance'],
                    ], $history, array_keys($history)),
                    // printed under the table in the PDF
                    'totals' => [
                        ['label' => 'Total Debit', 'type' => 'money_in', 'value' => $totalDebit],
                        ['label' => 'Total Credit', 'type' => 'money_out', 'value' => $totalCredit],
                        ['label' => 'Closing Balance', 'type' => 'balance', 'value' => round($totalDebit - $totalCredit, 2)],
                    ],
                ],
            ],
        ];
    }

    /**
     * The Work Flow report of a project engineer or estimation user for the Excel and PDF exports, one table per list on the page.
     *
     * @param  Collection<int, Lead>  $leads
     * @param  Collection<int, Transfer>  $transfers
     * @param  Collection<int, Expense>  $rejectedExpenses
     * @param  list<string>  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function workFlowReport(User $user, Collection $leads, Collection $transfers, Collection $rejectedExpenses, array $filters): array
    {
        $counts = $this->workFlowCounts($user);
        $labels = $this->workFlowLabels($user);

        $report = [
            'title' => 'Work Flow',
            'filters' => $filters,
            'summary' => [
                $labels['leads'] => number_format($counts['leads']),
                $labels['quotes'] => number_format($counts['quotes']),
                'Pending to Quote' => number_format($counts['pending_quote']),
                'Transfers Pending' => number_format($counts['transfers_pending']),
                'Rejected Expenses' => number_format($counts['expenses_rejected']),
            ],
            'tables' => [
                [
                    'title' => 'Leads Pending to Quote',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Lead No', 'type' => 'code'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Client Name', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Department', 'type' => 'text', 'under' => true],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $leads->values()->map(fn (Lead $lead, int $index) => [
                        $index + 1,
                        $lead->lead_number,
                        $lead->lead_date,
                        $lead->customer_name ?: $lead->company_name,
                        $lead->subject,
                        $lead->departmentLabel(),
                        ReportCell::pill($lead->statusLabel(), $lead->statusTone()),
                    ])->all(),
                ],
                [
                    'title' => 'Transfers Pending',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Transfer No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'From', 'type' => 'person'],
                        ['label' => 'To', 'type' => 'person'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $transfers->values()->map(fn (Transfer $transfer, int $index) => [
                        $index + 1,
                        $transfer->transfer_number,
                        $transfer->date,
                        $transfer->fromUser?->name ?? 'Main Float / Company',
                        $transfer->recipientLabel(),
                        (float) $transfer->amount,
                        ReportCell::pill($transfer->status === 'rejected' ? 'Rejected - '.$transfer->resubmitLabelFor($user) : $transfer->statusLabel(), $transfer->statusTone()),
                    ])->all(),
                ],
                [
                    'title' => 'Rejected Expenses',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Expense No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Project No', 'type' => 'code', 'pdf_label' => 'Project'],
                        ['label' => 'Project', 'type' => 'text', 'under' => true],
                        ['label' => 'Category', 'type' => 'text'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Rejection Reason', 'type' => 'text'],
                    ],
                    'rows' => $rejectedExpenses->values()->map(fn (Expense $expense, int $index) => [
                        $index + 1,
                        $expense->expense_number,
                        $expense->date,
                        $expense->project?->project_number,
                        $expense->project?->name ?? 'General / Overhead',
                        $expense->categoryLabel(),
                        (float) $expense->grand_total,
                        $expense->rejection_reason ? ReportCell::pill($expense->rejection_reason, 'red') : null,
                    ])->all(),
                ],
            ],
        ];

        // site in charge users do not work with leads or quotations
        if ($user->isSiteInCharge()) {
            unset($report['summary'][$labels['leads']], $report['summary'][$labels['quotes']], $report['summary']['Pending to Quote']);
            array_shift($report['tables']);
        }

        return $report;
    }

    /**
     * The project engineer's Spend by Project report for the Excel and PDF exports: totals per project, then the bills.
     *
     * @param  array{cash: float, card: float, credit: float, total: float, count: int}  $spend
     * @param  Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, credit: float, total: float, count: int}>  $projects
     * @param  Collection<int, Expense>  $bills
     * @param  list<string>  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function engineerSpendReport(array $spend, Collection $projects, Collection $bills, array $filters): array
    {
        return [
            'title' => 'Spend by Project',
            'filters' => $filters,
            'summary' => [
                'Total Spend Recorded' => 'AED '.number_format($spend['total'], 2),
                'Cash Spend' => 'AED '.number_format($spend['cash'], 2),
                'Card Spend' => 'AED '.number_format($spend['card'], 2),
                'Credit Bills' => 'AED '.number_format($spend['credit'], 2),
                'Bills Recorded' => number_format($spend['count']),
            ],
            'tables' => [
                [
                    'title' => 'Spend by Project',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Project No', 'type' => 'reference'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Client', 'type' => 'person'],
                        ['label' => 'Bills', 'type' => 'count'],
                        ['label' => 'Cash (AED)', 'type' => 'money'],
                        ['label' => 'Card (AED)', 'type' => 'money'],
                        ['label' => 'Credit Bill (AED)', 'type' => 'money'],
                        ['label' => 'Total (AED)', 'type' => 'amount'],
                    ],
                    'rows' => $projects->values()->map(fn (array $row, int $index) => [
                        $index + 1,
                        $row['project_number'],
                        $row['name'],
                        $row['client'],
                        $row['count'],
                        $row['cash'],
                        $row['card'],
                        $row['credit'],
                        $row['total'],
                    ])->all(),
                ],
                [
                    'title' => 'Recorded Bills',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Expense No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Project No', 'type' => 'code', 'pdf_label' => 'Project'],
                        ['label' => 'Project', 'type' => 'text', 'under' => true],
                        ['label' => 'Category', 'type' => 'text'],
                        ['label' => 'Vendor', 'type' => 'text'],
                        ['label' => 'Paid By', 'type' => 'text'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $bills->values()->map(fn (Expense $expense, int $index) => [
                        $index + 1,
                        $expense->expense_number,
                        $expense->date,
                        $expense->project?->project_number,
                        $expense->project?->name ?? 'General / Overhead',
                        $expense->categoryLabel(),
                        $expense->vendor_name,
                        ReportCell::pill($expense->paymentLabel(), ...$expense->paymentStyle()),
                        (float) $expense->grand_total,
                        ReportCell::pill(ucfirst($expense->status), $expense->statusTone()),
                    ])->all(),
                ],
            ],
        ];
    }

    /**
     * Leads on the user's Work Flow tab: an estimation user's branch leads, or the leads assigned to an engineer.
     */
    private function workFlowLeadsQuery(User $user): Builder
    {
        return $user->isEstimation() ? Lead::accessibleBy($user) : Lead::where('assigned_engineer_id', $user->id);
    }

    /**
     * The user's Work Flow leads that have no quotation yet and are still open.
     */
    public function leadsPendingToQuoteQuery(User $user): Builder
    {
        return $this->workFlowLeadsQuery($user)
            ->whereNotIn('stage', ['awarded', 'lost'])
            ->where('status', '!=', 'Closed')
            ->whereDoesntHave('quotations');
    }

    /**
     * Names of the lead and quotation figures on the Work Flow tab: an estimation user's cover their whole branch.
     *
     * @return array{leads: string, quotes: string}
     */
    public function workFlowLabels(User $user): array
    {
        return $user->isEstimation()
            ? ['leads' => 'Number of Leads', 'quotes' => 'Quotations']
            : ['leads' => 'Leads Assigned', 'quotes' => 'Quotes Prepared'];
    }

    /**
     * Work Flow figures. Transfers and expenses are always the user's own.
     *
     * @return array{leads: int, quotes: int, pending_quote: int, transfers_pending: int, expenses_rejected: int}
     */
    public function workFlowCounts(User $user): array
    {
        $quotations = $user->isEstimation() ? Quotation::accessibleBy($user) : Quotation::where('prepared_by_id', $user->id);

        return [
            'leads' => $this->workFlowLeadsQuery($user)->count(),
            'quotes' => $quotations->count(),
            'pending_quote' => $this->leadsPendingToQuoteQuery($user)->count(),
            'transfers_pending' => Transfer::openInWorkFlowOf($user)->count(),
            'expenses_rejected' => Expense::where('user_id', $user->id)->where('status', 'rejected')->count(),
        ];
    }

    /**
     * Spend the engineer recorded (cash and card, rejected bills left out), totalled per project.
     *
     * @return array{cash: float, card: float, credit: float, total: float, count: int, projects: Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, credit: float, total: float, count: int}>}
     */
    public function engineerSpendByProject(User $engineer): array
    {
        $expenses = Expense::where('user_id', $engineer->id)
            ->whereNotIn('status', ['rejected', 'void'])
            ->with('project')
            ->get();

        $projects = $expenses
            ->groupBy(fn (Expense $expense) => $expense->project_id ?? 0)
            ->map(fn (Collection $rows) => [
                'project_number' => $rows->first()->project?->project_number ?? '—',
                'name' => $rows->first()->project?->name ?? 'General / Overhead',
                'client' => $rows->first()->project?->client_name,
                'cash' => round((float) $rows->where('type', 'cash')->sum('grand_total'), 2),
                'card' => round((float) $rows->where('type', 'card')->sum('grand_total'), 2),
                'credit' => round((float) $rows->where('type', Expense::TYPE_CREDIT_BILL)->sum('grand_total'), 2),
                'total' => round((float) $rows->sum('grand_total'), 2),
                'count' => $rows->count(),
            ])
            ->sortByDesc('total')
            ->values();

        return [
            'cash' => round((float) $expenses->where('type', 'cash')->sum('grand_total'), 2),
            'card' => round((float) $expenses->where('type', 'card')->sum('grand_total'), 2),
            'credit' => round((float) $expenses->where('type', Expense::TYPE_CREDIT_BILL)->sum('grand_total'), 2),
            'total' => round((float) $expenses->sum('grand_total'), 2),
            'count' => $expenses->count(),
            'projects' => $projects,
        ];
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function whereLatestQuoteStatus(Builder $query, array $statuses): Builder
    {
        return $query->whereHas('quotations', fn (Builder $q) => $q->latestPerLead()->whereIn('status', $statuses));
    }

    /**
     * Get Cash in Hand ledger for a specific engineer.
     */
    public function engineerCashLedger(User $engineer): array
    {
        $transfersIn = Transfer::where('to_user_id', $engineer->id)
            ->where('status', 'approved')
            ->with('fromUser')
            ->get()
            ->map(fn ($t) => [
                'date' => $t->date->toDateString(),
                'sort_at' => $t->date->timestamp * 1000000 + $t->id,
                'type' => 'transfer_in',
                'type_label' => 'Float Received',
                'ref' => $t->transfer_number,
                'reference' => $t->transfer_number,
                'description' => $t->fromUser ? "Cash transferred from {$t->fromUser->name}" : 'Allocated from Main Float / Company',
                'notes' => $t->notes ?: ($t->fromUser ? "Cash transferred from {$t->fromUser->name}" : 'Main Float / Company allocation'),
                'amount' => (float) $t->amount,
                'is_credit' => true,
                'in' => (float) $t->amount,
                'out' => 0.00,
                'credit' => (float) $t->amount,
                'debit' => 0.00,
            ]);

        $transfersOut = Transfer::where('from_user_id', $engineer->id)
            ->where('status', 'approved')
            ->with(['toUser', 'companyCard'])
            ->get()
            ->map(fn ($t) => [
                'date' => $t->date->toDateString(),
                'sort_at' => $t->date->timestamp * 1000000 + $t->id,
                'type' => 'transfer_out',
                'type_label' => $t->isCardBillPayment() ? 'Card Bill Payment' : 'Transfer Out',
                'ref' => $t->transfer_number,
                'reference' => $t->transfer_number,
                'description' => $t->isCardBillPayment()
                    ? "Credit card bill payment ({$t->recipientLabel()})"
                    : "Cash transferred to {$t->toUser?->name}",
                'notes' => $t->notes ?: ($t->isCardBillPayment()
                    ? "Credit card bill payment ({$t->recipientLabel()})"
                    : "Cash transferred to {$t->toUser?->name}"),
                'amount' => (float) $t->amount,
                'is_credit' => false,
                'in' => 0.00,
                'out' => (float) $t->amount,
                'credit' => 0.00,
                'debit' => (float) $t->amount,
            ]);

        $cashExpenses = Expense::where('user_id', $engineer->id)
            ->where('type', 'cash')
            ->where('status', 'approved')
            ->with('project')
            ->get()
            ->map(fn ($e) => [
                'date' => $e->date->toDateString(),
                'sort_at' => $e->date->timestamp * 1000000 + $e->id,
                'type' => 'expense_out',
                'type_label' => 'Cash Expense',
                'ref' => $e->expense_number,
                'reference' => $e->expense_number,
                'description' => implode(' - ', array_filter([$e->category, $e->vendor_name])).($e->project ? " ({$e->project->project_number})" : ''),
                'notes' => "{$e->category}: {$e->description}",
                'amount' => (float) $e->grand_total,
                'is_credit' => false,
                'in' => 0.00,
                'out' => (float) $e->grand_total,
                'credit' => 0.00,
                'debit' => (float) $e->grand_total,
            ]);

        $runningBalance = 0.0;
        $ledger = $transfersIn
            ->concat($transfersOut)
            ->concat($cashExpenses)
            ->sortBy('sort_at')
            ->values()
            ->map(function (array $entry) use (&$runningBalance) {
                $runningBalance = round($runningBalance + $entry['in'] - $entry['out'], 2);
                $entry['balance'] = $runningBalance;
                unset($entry['sort_at']);

                return $entry;
            })
            ->all();

        $totalCredited = (float) $transfersIn->sum('in');
        $totalSpent = (float) ($cashExpenses->sum('out') + $transfersOut->sum('out'));

        return [
            'engineer' => $engineer,
            'engineer_name' => $engineer->name,
            'email' => $engineer->email,
            'branch' => $engineer->branch?->name ?? 'All Branches',
            'current_balance' => (float) $engineer->cash_balance,
            'current_cash_balance' => (float) $engineer->cash_balance,
            'total_credited' => $totalCredited,
            'total_received' => $totalCredited,
            'total_spent' => $totalSpent,
            'entries' => $ledger,
            'history' => $ledger,
        ];
    }

    /**
     * Project Profitability Report with real invoice/payment/expense totals.
     */
    public function projectProfitability(array $filters = []): array
    {
        $query = Project::query()->with(['branch', 'invoices.payments', 'expenses.branch', 'expenses.user', 'purchaseOrders']);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('project_number', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['project_id'])) {
            $query->where('id', $filters['project_id']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (! empty($filters['client'])) {
            $query->where('client_name', 'like', "%{$filters['client']}%");
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('start_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('start_date', '<=', $filters['date_to']);
        }

        return $query->get()->map(function (Project $project) {
            return $this->projectFinancialSummaryRow($project);
        })->values()->all();
    }

    public function projectFinancialSummaryRow(Project $project): array
    {
        $contractValue = (float) $project->contract_value;
        $totalInvoiced = (float) $project->totalInvoiced();
        $totalReceived = (float) $this->projectReceivedPayments($project);
        $totalExpenses = (float) $project->expenses()->where('status', 'approved')->sum('grand_total');
        $vendorPos = (float) $project->purchaseOrders()->where('status', 'approved')->sum('grand_total');
        $totalProjectCost = $totalExpenses + $vendorPos;
        $outstanding = max(0.0, $totalInvoiced - $totalReceived);
        $contractProfit = $contractValue - $totalProjectCost;
        $invoicedProfit = $totalInvoiced - $totalProjectCost;
        $profitMargin = $totalInvoiced > 0 ? round(($invoicedProfit / $totalInvoiced) * 100, 2) : 0.0;
        $cashPosition = $totalReceived - $totalProjectCost;

        return [
            'id' => $project->id,
            'project_id' => $project->id,
            'project_number' => $project->project_number,
            'name' => $project->name,
            'client' => $project->client_name,
            'branch' => $project->branch?->short_name ?? $project->branch?->name,
            'status' => $project->statusLabel(),
            'status_tone' => $project->statusTone(),
            'contract_value' => $contractValue,
            'total_invoiced' => $totalInvoiced,
            'total_received' => $totalReceived,
            'total_expenses' => $totalExpenses,
            'vendor_pos' => $vendorPos,
            'total_project_cost' => $totalProjectCost,
            'outstanding_amount' => $outstanding,
            'contract_profit' => $contractProfit,
            'invoiced_profit' => $invoicedProfit,
            'net_profit' => $invoicedProfit,
            'profit_margin' => $profitMargin,
            'cash_position' => $cashPosition,
            'invoiced' => $totalInvoiced,
            'expenses' => $totalExpenses,
            'total_cost' => $totalProjectCost,
            'profit' => $invoicedProfit,
            'margin_pct' => $profitMargin,
        ];
    }

    public function projectFinancialDetail(Project $project): array
    {
        $projectInvoices = $project->invoices()->with('payments', 'branch')->orderByDesc('invoice_date')->get();
        $approvedExpenses = $project->expenses()->with('branch', 'user')->where('status', 'approved')->orderByDesc('date')->get();
        $pendingExpenses = $project->expenses()->with('branch', 'user')->where('status', 'pending')->orderByDesc('date')->get();
        $allProjectExpenses = $project->expenses()->with('branch', 'user')->orderByDesc('date')->get();

        $invoiceRows = $projectInvoices->map(function (Invoice $invoice) {
            $paidAmount = (float) $invoice->payments()->sum('amount');
            $paymentStatus = $paidAmount >= (float) $invoice->grand_total ? 'Received' : ($paidAmount > 0 ? 'Partially Received' : 'Unpaid');

            return [
                'date' => $invoice->invoice_date?->format('d M Y') ?? '—',
                'invoice_number' => $invoice->invoice_number,
                'description' => $invoice->notes ?: ($invoice->is_final ? 'Final invoice' : 'Project invoice'),
                'client' => $invoice->client_name ?: $project->client_name,
                'invoice_amount' => (float) $invoice->grand_total,
                'tax_amount' => (float) $invoice->vat_amount,
                'invoice_status' => ucfirst($invoice->status),
                'payment_status' => $paymentStatus,
                'is_payment' => false,
            ];
        })->values()->all();

        $paymentRows = InvoicePayment::query()
            ->whereIn('invoice_id', $projectInvoices->pluck('id'))
            ->with('invoice')
            ->orderByDesc('payment_date')
            ->get()
            ->map(function (InvoicePayment $payment) {
                return [
                    'date' => $payment->payment_date?->format('d M Y') ?? '—',
                    'invoice_number' => $payment->invoice?->invoice_number ?? '—',
                    'description' => $payment->payment_method ? 'Payment received via '.ucfirst(str_replace('_', ' ', $payment->payment_method)) : 'Payment received',
                    'client' => $payment->invoice?->client_name ?: '—',
                    'invoice_amount' => (float) $payment->amount,
                    'tax_amount' => 0.0,
                    'invoice_status' => $payment->invoice?->status ? ucfirst($payment->invoice->status) : 'Received',
                    'payment_status' => 'Received',
                    'is_payment' => true,
                    'reference' => $payment->payment_reference,
                ];
            })->values()->all();

        $expenseRows = $allProjectExpenses->map(function (Expense $expense) {
            return [
                'date' => $expense->date?->format('d M Y') ?? '—',
                'expense_number' => $expense->expense_number,
                'category' => $this->expenseCategoryLabel($expense->category),
                'description' => $expense->description ?: 'Project expense',
                'vendor' => $expense->vendor_name ?: '—',
                'quantity' => '—',
                'unit' => '—',
                'amount' => (float) $expense->grand_total,
                'tax' => (float) $expense->vat_amount,
                'payment_method' => $expense->paymentLabel(),
                'payment_style' => $expense->paymentStyle(),
                'receipt' => $expense->receipt_file ? asset('storage/'.$expense->receipt_file) : null,
                'branch' => $expense->branch?->name ?? '—',
                'created_by' => $expense->user?->name ?? '—',
                'status' => ucfirst($expense->status),
            ];
        })->values()->all();

        $categoryTotals = collect($expenseRows)->groupBy('category')->map(function ($items, $category) {
            return [
                'label' => $category,
                'amount' => round((float) collect($items)->sum('amount'), 2),
                'count' => count($items),
            ];
        })->sortByDesc('amount')->values()->all();

        $summary = [
            'contract_amount' => (float) $project->contract_value,
            'total_invoiced' => (float) $projectInvoices->sum('grand_total'),
            'total_received' => $this->projectReceivedPayments($project),
            'total_expenses' => (float) $approvedExpenses->sum('grand_total'),
            'outstanding_amount' => max(0.0, ((float) $projectInvoices->sum('grand_total')) - $this->projectReceivedPayments($project)),
            'contract_profit' => (float) $project->contract_value - (float) $approvedExpenses->sum('grand_total'),
            'invoiced_profit' => ((float) $projectInvoices->sum('grand_total')) - (float) $approvedExpenses->sum('grand_total'),
            'cash_position' => $this->projectReceivedPayments($project) - (float) $approvedExpenses->sum('grand_total'),
        ];
        $summary['profit_margin'] = $summary['total_invoiced'] > 0 ? round(($summary['invoiced_profit'] / $summary['total_invoiced']) * 100, 2) : 0.0;
        $summary['net_profit'] = $summary['invoiced_profit'];

        return [
            'project' => $project,
            'summary' => $summary,
            'income_rows' => $invoiceRows,
            'payment_rows' => $paymentRows,
            'expense_rows' => $expenseRows,
            'category_totals' => $categoryTotals,
            'approved_expenses' => $approvedExpenses,
            'pending_expenses' => $pendingExpenses,
            'project_expense_total' => (float) $approvedExpenses->sum('grand_total'),
        ];
    }

    protected function projectReceivedPayments(Project $project): float
    {
        $invoiceIds = $project->invoices()->whereNotIn('status', ['draft', 'void'])->pluck('id');

        return (float) InvoicePayment::query()->whereIn('invoice_id', $invoiceIds)->sum('amount');
    }

    protected function expenseCategoryLabel(?string $category): string
    {
        return match ($category) {
            'purchase', 'materials' => 'Material Costs',
            'wages', 'labor' => 'Labour Costs',
            'transport', 'travelling', 'fuel', 'parking' => 'Transportation Costs',
            'asset_purchase', 'asset_purchase_vehicle', 'tools' => 'Equipment / Tools Costs',
            'meals', 'permits', 'housekeeping', 'digital_it', 'other', 'miscellaneous' => 'Other Expenses',
            default => ucfirst((string) $category ?: 'Other Expenses'),
        };
    }

    /**
     * VAT Return Summary (UAE FTA 5%).
     */
    public function vatSummary(): array
    {
        $taxPeriod = now()->startOfQuarter()->format('d M Y').' - '.now()->endOfQuarter()->format('d M Y');
        $standardRatedSupplies = (float) Invoice::whereNotIn('status', ['draft', 'void'])->sum('subtotal');
        $outputVat = (float) Invoice::whereNotIn('status', ['draft', 'void'])->sum('vat_amount');

        $standardRatedExpenses = (float) Expense::where('status', 'approved')->sum('subtotal') + (float) PurchaseOrder::where('status', 'approved')->sum('subtotal');
        $inputVatExpenses = (float) Expense::where('status', 'approved')->sum('vat_amount');
        $inputVatPos = (float) PurchaseOrder::where('status', 'approved')->sum('vat_amount');
        $totalInputVat = $inputVatExpenses + $inputVatPos;
        $netVatPayable = $outputVat - $totalInputVat;

        return [
            'tax_period' => $taxPeriod,
            'standard_rated_supplies' => $standardRatedSupplies,
            'output_vat' => $outputVat,
            'standard_rated_expenses' => $standardRatedExpenses,
            'input_vat' => $totalInputVat,
            'input_vat_expenses' => $inputVatExpenses,
            'input_vat_pos' => $inputVatPos,
            'total_input_vat' => $totalInputVat,
            'net_vat_payable' => $netVatPayable,
        ];
    }

    /**
     * The VAT 201 return as shown on the page, for the Excel and PDF downloads.
     *
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function vatReport(): array
    {
        $vat = $this->vatSummary();

        return [
            'title' => 'VAT 201 Return',
            'filters' => ["Tax period: {$vat['tax_period']}"],
            'summary' => [],
            'tables' => [
                [
                    'title' => 'VAT 201 Return',
                    'row_colors' => ['#F6FBF8', '#FDF7F7', '#F8F9FB'],
                    'columns' => [
                        ['label' => 'VAT Return Box', 'type' => 'text'],
                        ['label' => 'Amount (AED)', 'type' => 'money'],
                        ['label' => 'VAT Amount (AED)', 'type' => 'money'],
                    ],
                    'rows' => [
                        [ReportCell::withNote('Box 1: Standard Rated Supplies (Tax Invoices)', 'Output VAT collected on awarded contracting works'), $vat['standard_rated_supplies'], ReportCell::amount($vat['output_vat'], 'green')],
                        [ReportCell::withNote('Box 9: Standard Rated Expenses (Purchases & Receipts)', 'Input VAT paid on site materials, fuel, and supplies'), $vat['standard_rated_expenses'], ReportCell::amount($vat['input_vat'], 'red')],
                        [ReportCell::withNote('Box 14: Net VAT Payable to Federal Tax Authority', '(Output VAT minus Input VAT Recoverable)'), null, ReportCell::amount($vat['net_vat_payable'], $vat['net_vat_payable'] >= 0 ? 'primary' : 'green')],
                    ],
                ],
            ],
        ];
    }

    /**
     * Pill colour and icon of a petty cash entry, on the page and in the PDF.
     *
     * @return array{0: string, 1: string}
     */
    public static function ledgerEntryStyle(string $type): array
    {
        return match ($type) {
            'transfer_in' => ['green', 'arrow-down'],
            'transfer_out' => ['blue', 'arrow-up'],
            default => ['amber', 'receipt'],
        };
    }

    /**
     * Notes of a petty cash entry; null when they only repeat the description.
     *
     * @param  array{notes: ?string, description: ?string}  $entry
     */
    public static function ledgerEntryNotes(array $entry): ?string
    {
        return trim((string) $entry['notes']) !== trim((string) $entry['description']) ? $entry['notes'] : null;
    }

    /**
     * The Project Financial Report for the PDF download, with the page's filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function projectFinancialReport(array $filters): array
    {
        return [
            'title' => 'Project Financial Report',
            'filters' => array_values(array_filter([
                ($filters['date_from'] ?? null) ? "From: {$filters['date_from']}" : null,
                ($filters['date_to'] ?? null) ? "To: {$filters['date_to']}" : null,
                ($filters['search'] ?? null) ? "Search: {$filters['search']}" : null,
                ($filters['status'] ?? null) ? 'Status: '.ucfirst((string) $filters['status']) : null,
            ])),
            'summary' => [],
            'tables' => [
                [
                    'title' => 'Project Financial Report',
                    'columns' => [
                        ['label' => 'Project No', 'type' => 'project'],
                        ['label' => 'Project Title', 'type' => 'title'],
                        ['label' => 'Client', 'type' => 'text'],
                        ['label' => 'Branch', 'type' => 'text'],
                        ['label' => 'Status', 'type' => 'text'],
                        ['label' => 'Contract (AED)', 'type' => 'money'],
                        ['label' => 'Invoiced (AED)', 'type' => 'money'],
                        ['label' => 'Received (AED)', 'type' => 'money'],
                        ['label' => 'Expenses (AED)', 'type' => 'money'],
                        ['label' => 'Outstanding (AED)', 'type' => 'money'],
                        ['label' => 'Net Profit (AED)', 'type' => 'amount'],
                        ['label' => 'Margin %', 'type' => 'amount'],
                    ],
                    'rows' => collect($this->projectProfitability($filters))->map(fn (array $row): array => [
                        $row['project_number'],
                        $row['name'],
                        $row['client'],
                        $row['branch'],
                        ReportCell::pill((string) $row['status'], $row['status_tone'] ?? 'gray'),
                        $row['contract_value'],
                        $row['total_invoiced'],
                        $row['total_received'],
                        $row['total_expenses'],
                        $row['outstanding_amount'],
                        ReportCell::amount((float) $row['net_profit'], $row['net_profit'] >= 0 ? 'green' : 'red'),
                        ReportCell::amount((float) $row['profit_margin'], match (true) {
                            $row['profit_margin'] >= 15 => 'green',
                            $row['profit_margin'] >= 5 => 'amber',
                            default => 'red',
                        }),
                    ])->values()->all(),
                ],
            ],
        ];
    }

    /**
     * Petty cash ledgers for all staff holding petty cash (engineers, estimation, accountants, and custom petty-cash roles).
     *
     * @param  array{search?: ?string, branch_id?: mixed}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function accountantCashLedgers(array $filters = []): Collection
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $branchId = $filters['branch_id'] ?? null;

        return User::query()
            ->whereIn('role_name', User::pettyCashRoleNames())
            ->with('branch')
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('role_name', 'like', $term));
            })
            ->when(filled($branchId), fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('name')
            ->get()
            ->map(function (User $user): array {
                $ledger = $this->engineerCashLedger($user);
                $ledger['role_label'] = $user->role_label;

                return $ledger;
            });
    }

    /**
     * All-users Petty Cash summary workbook/PDF export for Accounts.
     *
     * @param  Collection<int, array<string, mixed>>  $ledgers
     * @param  list<string>  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function pettyCashSummaryReport(Collection $ledgers, array $filters = []): array
    {
        $totalCredited = round((float) $ledgers->sum('total_credited'), 2);
        $totalSpent = round((float) $ledgers->sum('total_spent'), 2);
        $totalBalance = round((float) $ledgers->sum('current_cash_balance'), 2);

        return [
            'title' => 'All Users Petty Cash',
            'filters' => $filters,
            'summary' => [
                'Users Shown' => number_format($ledgers->count()),
                'Total Float Credited' => 'AED '.number_format($totalCredited, 2),
                'Total Cash Spent' => 'AED '.number_format($totalSpent, 2),
                'Total Cash in Hand' => 'AED '.number_format($totalBalance, 2),
            ],
            'tables' => [
                [
                    'title' => 'All Users Petty Cash',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Staff Member', 'type' => 'person'],
                        ['label' => 'Role', 'type' => 'text'],
                        ['label' => 'Branch', 'type' => 'text'],
                        ['label' => 'Float Credited (AED)', 'type' => 'money_in'],
                        ['label' => 'Cash Spent (AED)', 'type' => 'money_out'],
                        ['label' => 'Cash in Hand (AED)', 'type' => 'balance'],
                    ],
                    'rows' => $ledgers->values()->map(fn (array $ledger, int $index): array => [
                        $index + 1,
                        $ledger['engineer_name'],
                        $ledger['role_label'] ?? $ledger['engineer']->role_label,
                        $ledger['branch'],
                        (float) $ledger['total_credited'],
                        (float) $ledger['total_spent'],
                        (float) $ledger['current_cash_balance'],
                    ])->all(),
                ],
            ],
        ];
    }

    /**
     * Awarded quotations query for the Accountant Work Flow tab.
     *
     * @param  array{awarded_search?: ?string, awarded_branch?: mixed, awarded_sort?: ?string}  $filters
     */
    public function accountantAwardedQuotesQuery(array $filters = []): Builder
    {
        $search = trim((string) ($filters['awarded_search'] ?? ''));
        $branchId = $filters['awarded_branch'] ?? null;
        $direction = ($filters['awarded_sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return Quotation::query()
            ->with(['lead', 'branch', 'preparedBy', 'project'])
            ->where('status', 'awarded')
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('quote_number', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('lead', fn (Builder $lq) => $lq
                        ->where('lead_number', 'like', $term)
                        ->orWhere('company_name', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)));
            })
            ->when(filled($branchId), fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderByRaw('COALESCE(award_date, quote_date) '.$direction)
            ->orderBy('id', $direction);
    }

    /**
     * Payment totals (to receive vs to send) and line-by-line detail rows for Accountant Work Flow.
     *
     * @param  array{payment_direction?: ?string, payment_search?: ?string, payment_sort?: ?string}  $filters
     * @return array{
     *     summary: array{
     *         total_invoiced: float,
     *         total_received: float,
     *         total_receivable: float,
     *         credit_bills_total: float,
     *         vendor_pos_total: float,
     *         pending_transfers_total: float,
     *         total_payable: float
     *     },
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function accountantPaymentFlow(array $filters = []): array
    {
        $invoices = Invoice::query()
            ->with(['project', 'payments'])
            ->whereNotIn('status', ['draft', 'void'])
            ->get();

        $totalInvoiced = round((float) $invoices->sum('grand_total'), 2);
        $totalReceived = 0.0;
        $totalReceivable = 0.0;

        $rows = collect();

        foreach ($invoices as $invoice) {
            $paid = round((float) $invoice->payments->sum('amount'), 2);
            $grandTotal = round((float) $invoice->grand_total, 2);
            $balance = max(0.0, round($grandTotal - $paid, 2));
            $totalReceived += $paid;
            $totalReceivable += $balance;

            $isSettled = $balance <= 0.001;
            $rows->push([
                'direction' => 'receive',
                'direction_label' => $isSettled ? 'Received' : 'To Receive',
                'direction_tone' => $isSettled ? 'green' : 'blue',
                'reference' => $invoice->invoice_number,
                'kind' => 'Client Invoice',
                'date' => $invoice->due_date ?? $invoice->invoice_date,
                'date_label' => ($invoice->due_date ?? $invoice->invoice_date)?->format('d M Y') ?? '—',
                'party' => $invoice->client_name ?: ($invoice->project?->client_name ?? '—'),
                'project_id' => $invoice->project_id,
                'project_number' => $invoice->project?->project_number,
                'project_name' => $invoice->project?->name,
                'total' => $grandTotal,
                'settled' => $paid,
                'balance' => $balance,
                'status' => ucfirst(str_replace('_', ' ', $invoice->status)),
                'status_tone' => $invoice->statusTone(),
            ]);
        }

        $creditBills = Expense::query()
            ->with(['project'])
            ->where('type', Expense::TYPE_CREDIT_BILL)
            ->whereIn('status', ['pending', 'approved'])
            ->get();

        $creditBillsTotal = 0.0;
        foreach ($creditBills as $bill) {
            $amount = round((float) $bill->grand_total, 2);
            $creditBillsTotal += $amount;
            $rows->push([
                'direction' => 'send',
                'direction_label' => 'To Send',
                'direction_tone' => 'red',
                'reference' => $bill->expense_number,
                'kind' => 'Vendor Credit Bill',
                'date' => $bill->payment_due_date ?? $bill->date,
                'date_label' => ($bill->payment_due_date ?? $bill->date)?->format('d M Y') ?? '—',
                'party' => $bill->vendor_name ?: '—',
                'project_id' => $bill->project_id,
                'project_number' => $bill->project?->project_number,
                'project_name' => $bill->project?->name ?? 'General / Overhead',
                'total' => $amount,
                'settled' => 0.0,
                'balance' => $amount,
                'status' => ucfirst($bill->status),
                'status_tone' => $bill->statusTone(),
            ]);
        }

        $vendorPos = PurchaseOrder::query()
            ->with(['project'])
            ->whereIn('status', ['pending', 'approved'])
            ->get();

        $vendorPosTotal = 0.0;
        foreach ($vendorPos as $po) {
            $amount = round((float) $po->grand_total, 2);
            $vendorPosTotal += $amount;
            $rows->push([
                'direction' => 'send',
                'direction_label' => 'To Send',
                'direction_tone' => 'amber',
                'reference' => $po->po_number,
                'kind' => 'Vendor PO',
                'date' => $po->delivery_date ?? $po->po_date,
                'date_label' => ($po->delivery_date ?? $po->po_date)?->format('d M Y') ?? '—',
                'party' => $po->vendor_name ?: '—',
                'project_id' => $po->project_id,
                'project_number' => $po->project?->project_number,
                'project_name' => $po->project?->name,
                'total' => $amount,
                'settled' => 0.0,
                'balance' => $amount,
                'status' => ucfirst($po->status),
                'status_tone' => $po->status === 'approved' ? 'primary' : 'amber',
            ]);
        }

        $pendingTransfers = Transfer::query()
            ->with(['fromUser', 'toUser', 'companyCard'])
            ->whereIn('status', ['pending', Transfer::STATUS_RECEIVER_APPROVED])
            ->get();

        $pendingTransfersTotal = 0.0;
        foreach ($pendingTransfers as $transfer) {
            $amount = round((float) $transfer->amount, 2);
            $pendingTransfersTotal += $amount;
            $rows->push([
                'direction' => 'send',
                'direction_label' => 'Transfer Out',
                'direction_tone' => 'amber',
                'reference' => $transfer->transfer_number,
                'kind' => $transfer->isCardBillPayment() ? 'Pending Card Payment' : 'Pending Transfer',
                'date' => $transfer->date,
                'date_label' => $transfer->date?->format('d M Y') ?? '—',
                'party' => ($transfer->fromUser?->name ?? 'Main Float / Company').' → '.$transfer->recipientLabel(),
                'project_id' => null,
                'project_number' => null,
                'project_name' => 'Staff Petty Cash Transfer',
                'total' => $amount,
                'settled' => 0.0,
                'balance' => $amount,
                'status' => $transfer->statusLabel(),
                'status_tone' => $transfer->statusTone(),
            ]);
        }

        $directionFilter = (string) ($filters['payment_direction'] ?? '');
        $search = mb_strtolower(trim((string) ($filters['payment_search'] ?? '')));
        $sortAsc = ($filters['payment_sort'] ?? 'desc') === 'asc';

        $filtered = $rows
            ->when($directionFilter === 'receive', fn (Collection $c) => $c->where('direction', 'receive'))
            ->when($directionFilter === 'outstanding', fn (Collection $c) => $c->where('direction', 'receive')->where('balance', '>', 0))
            ->when($directionFilter === 'send', fn (Collection $c) => $c->where('direction', 'send'))
            ->when($search !== '', fn (Collection $c) => $c->filter(fn (array $row) => str_contains(
                mb_strtolower($row['reference'].' '.$row['kind'].' '.$row['party'].' '.($row['project_number'] ?? '').' '.($row['project_name'] ?? '')),
                $search
            )))
            ->sortBy(fn (array $row) => ($row['date']?->timestamp ?? 0), SORT_REGULAR, ! $sortAsc)
            ->values();

        return [
            'summary' => [
                'total_invoiced' => round($totalInvoiced, 2),
                'total_received' => round($totalReceived, 2),
                'total_receivable' => round($totalReceivable, 2),
                'credit_bills_total' => round($creditBillsTotal, 2),
                'vendor_pos_total' => round($vendorPosTotal, 2),
                'pending_transfers_total' => round($pendingTransfersTotal, 2),
                'total_payable' => round($creditBillsTotal + $vendorPosTotal + $pendingTransfersTotal, 2),
            ],
            'rows' => $filtered,
        ];
    }

    /**
     * Full company Lead Report query for Accountant Work Flow.
     *
     * @param  array{lead_search?: ?string, lead_view?: ?string, lead_branch?: mixed, lead_date_from?: ?string, lead_date_to?: ?string, lead_sort?: ?string}  $filters
     */
    public function accountantLeadsQuery(array $filters = []): Builder
    {
        $search = trim((string) ($filters['lead_search'] ?? ''));
        $view = in_array($filters['lead_view'] ?? null, self::ESTIMATION_LEAD_VIEWS, true)
            ? (string) $filters['lead_view']
            : 'all';
        $branchId = $filters['lead_branch'] ?? null;
        $direction = ($filters['lead_sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = Lead::query()
            ->with(['assignedEngineer', 'createdBy', 'latestQuotation', 'branch'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $match) => $match
                ->search($search)
                ->orWhereHas('latestQuotation', fn (Builder $quote) => $quote->where('quote_number', 'like', '%'.addcslashes($search, '%_\\').'%'))))
            ->when(filled($branchId), fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($filters['lead_date_from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('lead_date', '>=', $from))
            ->when($filters['lead_date_to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('lead_date', '<=', $to));

        return $this->applyEstimationLeadView($query, $view)
            ->orderBy('lead_date', $direction)
            ->orderBy('id', $direction);
    }

    /**
     * Full Expense Report query filterable by individual project for Accountant Work Flow.
     *
     * @param  array{exp_project_id?: mixed, exp_search?: ?string, exp_category?: ?string, exp_type?: ?string, exp_status?: ?string, exp_sort?: ?string}  $filters
     */
    public function accountantProjectExpensesQuery(array $filters = []): Builder
    {
        $projectFilter = $filters['exp_project_id'] ?? null;
        $search = trim((string) ($filters['exp_search'] ?? ''));
        $category = (string) ($filters['exp_category'] ?? '');
        $type = (string) ($filters['exp_type'] ?? '');
        $status = (string) ($filters['exp_status'] ?? '');
        $direction = ($filters['exp_sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return Expense::query()
            ->with(['project', 'branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy', 'verifiedBy'])
            ->whereNotIn('status', ['rejected', 'void'])
            ->when($projectFilter === 'overhead', fn (Builder $q) => $q->whereNull('project_id'))
            ->when(filled($projectFilter) && $projectFilter !== 'overhead', fn (Builder $q) => $q->where('project_id', $projectFilter))
            ->when($search !== '', function (Builder $query) use ($search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('expense_number', 'like', $term)
                    ->orWhere('vendor_name', 'like', $term)
                    ->orWhere('bill_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', $term))
                    ->orWhereHas('project', fn (Builder $pq) => $pq->where('project_number', 'like', $term)->orWhere('name', 'like', $term)));
            })
            ->when(array_key_exists($category, ExpenseCategory::options()), fn (Builder $q) => $q->where('category', $category))
            ->when(array_key_exists($type, Expense::PAYMENT_TYPES), fn (Builder $q) => $q->where('type', $type))
            ->when(in_array($status, ['pending', 'approved'], true), fn (Builder $q) => $q->where('status', $status))
            ->orderBy('date', $direction)
            ->orderBy('id', $direction);
    }

    /**
     * Totals across the matched Project Expense Report query.
     *
     * @return array{count: int, subtotal: float, vat_amount: float, grand_total: float}
     */
    public function accountantProjectExpenseTotals(Builder $query): array
    {
        $totals = (clone $query)
            ->toBase()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(subtotal), 0) as sub, COALESCE(SUM(vat_amount), 0) as vat, COALESCE(SUM(grand_total), 0) as grand')
            ->first();

        return [
            'count' => (int) ($totals->cnt ?? 0),
            'subtotal' => round((float) ($totals->sub ?? 0), 2),
            'vat_amount' => round((float) ($totals->vat ?? 0), 2),
            'grand_total' => round((float) ($totals->grand ?? 0), 2),
        ];
    }

    /**
     * Accountant Work Flow workbook/PDF export covering VAT, Awarded Quotations, Payments, Leads, Project Expenses, Transfers Pending, and Rejected Expenses.
     *
     * @param  array{
     *     vat: array<string, mixed>,
     *     awarded_quotes: Collection<int, Quotation>,
     *     payment_flow: array{summary: array<string, float>, rows: Collection<int, array<string, mixed>>},
     *     leads: Collection<int, Lead>,
     *     expenses: Collection<int, Expense>,
     *     expense_totals: array{count: int, subtotal: float, vat_amount: float, grand_total: float},
     *     pending_transfers: Collection<int, Transfer>,
     *     rejected_expenses: Collection<int, Expense>
     * }  $payload
     * @param  list<string>  $filters
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    public function accountantWorkFlowReport(array $payload, array $filters = []): array
    {
        $vat = $payload['vat'];
        $paySummary = $payload['payment_flow']['summary'];
        $expTotals = $payload['expense_totals'];

        return [
            'title' => 'Accountant Work Flow',
            'filters' => $filters,
            'summary' => [
                'Awarded Quotations' => number_format($payload['awarded_quotes']->count()),
                'Payment to Receive' => 'AED '.number_format($paySummary['total_receivable'], 2),
                'Payment Received' => 'AED '.number_format($paySummary['total_received'], 2),
                'Payment to Send' => 'AED '.number_format($paySummary['total_payable'], 2),
                'Project Expenses' => 'AED '.number_format($expTotals['grand_total'], 2),
                'Transfers Pending' => number_format($payload['pending_transfers']->count()),
                'Rejected Expenses' => number_format($payload['rejected_expenses']->count()),
            ],
            'tables' => [
                $this->vatReport()['tables'][0],
                [
                    'title' => 'Awarded Quotations',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Quote No', 'type' => 'code'],
                        ['label' => 'Award Date', 'type' => 'date'],
                        ['label' => 'Lead No', 'type' => 'code'],
                        ['label' => 'Client Name', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Branch', 'type' => 'text'],
                        ['label' => 'Prepared By', 'type' => 'person'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Project Status', 'type' => 'text'],
                    ],
                    'rows' => $payload['awarded_quotes']->values()->map(fn (Quotation $q, int $i): array => [
                        $i + 1,
                        $q->displayNumber(),
                        $q->award_date ?? $q->quote_date,
                        $q->lead?->lead_number,
                        $q->customer_name ?: $q->lead?->company_name,
                        $q->subject ?: $q->lead?->subject,
                        $q->branch?->name,
                        $q->preparedBy?->name,
                        (float) $q->grand_total,
                        $q->project
                            ? ReportCell::pill($q->project->project_number, 'green')
                            : ReportCell::pill('Awaiting Project', 'amber'),
                    ])->all(),
                ],
                [
                    'title' => 'Payment Details',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Direction', 'type' => 'text'],
                        ['label' => 'Reference No', 'type' => 'reference'],
                        ['label' => 'Type', 'type' => 'text'],
                        ['label' => 'Date / Due', 'type' => 'date'],
                        ['label' => 'Party', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Total (AED)', 'type' => 'money'],
                        ['label' => 'Settled (AED)', 'type' => 'money_in'],
                        ['label' => 'Balance Due (AED)', 'type' => 'amount'],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $payload['payment_flow']['rows']->values()->map(fn (array $row, int $i): array => [
                        $i + 1,
                        ReportCell::pill($row['direction_label'], $row['direction_tone']),
                        $row['reference'],
                        $row['kind'],
                        $row['date'],
                        $row['party'],
                        $row['project_number'] ? "{$row['project_number']} · {$row['project_name']}" : ($row['project_name'] ?? '—'),
                        (float) $row['total'],
                        (float) $row['settled'],
                        (float) $row['balance'],
                        ReportCell::pill($row['status'], $row['status_tone']),
                    ])->all(),
                ],
                [
                    'title' => 'Lead Report',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Lead No', 'type' => 'code'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Client Name', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Branch', 'type' => 'text'],
                        ['label' => 'Assigned Engineer', 'type' => 'person'],
                        ['label' => 'Quotation', 'type' => 'code'],
                        ['label' => 'Quote Status', 'type' => 'text'],
                        ['label' => 'Quote Value (AED)', 'type' => 'amount'],
                    ],
                    'rows' => $payload['leads']->values()->map(fn (Lead $lead, int $i): array => [
                        $i + 1,
                        $lead->lead_number,
                        $lead->lead_date,
                        $lead->customer_name ?: $lead->company_name,
                        $lead->subject,
                        $lead->branch?->name,
                        $lead->assignedEngineer?->name ?? ReportCell::pill('Not Assigned', 'red'),
                        $lead->latestQuotation?->quote_number,
                        ReportCell::pill($lead->latestQuotation?->statusLabel() ?? 'Not Quoted', $lead->latestQuotation?->statusTone() ?? 'gray'),
                        $lead->latestQuotation ? (float) $lead->latestQuotation->grand_total : null,
                    ])->all(),
                ],
                [
                    'title' => 'Project Expense Report',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Expense No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Submitted By', 'type' => 'person'],
                        ['label' => 'Category', 'type' => 'text'],
                        ['label' => 'Vendor', 'type' => 'text'],
                        ['label' => 'Paid By', 'type' => 'text'],
                        ['label' => 'Subtotal (AED)', 'type' => 'money'],
                        ['label' => 'VAT (AED)', 'type' => 'money'],
                        ['label' => 'Total (AED)', 'type' => 'amount'],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $payload['expenses']->values()->map(fn (Expense $exp, int $i): array => [
                        $i + 1,
                        $exp->expense_number,
                        $exp->date,
                        $exp->project ? "{$exp->project->project_number} · {$exp->project->name}" : 'General / Overhead',
                        $exp->user?->name,
                        $exp->categoryLabel(),
                        $exp->vendor_name ?: '—',
                        ReportCell::pill($exp->paymentLabel(), ...$exp->paymentStyle()),
                        (float) $exp->subtotal,
                        (float) $exp->vat_amount,
                        (float) $exp->grand_total,
                        ReportCell::pill(ucfirst($exp->status), $exp->statusTone()),
                    ])->all(),
                ],
                [
                    'title' => 'Transfers Pending',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Transfer No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'From', 'type' => 'person'],
                        ['label' => 'To', 'type' => 'person'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Status', 'type' => 'text'],
                    ],
                    'rows' => $payload['pending_transfers']->values()->map(fn (Transfer $tr, int $i): array => [
                        $i + 1,
                        $tr->transfer_number,
                        $tr->date,
                        $tr->fromUser?->name ?? 'Main Float / Company',
                        $tr->recipientLabel(),
                        (float) $tr->amount,
                        ReportCell::pill($tr->statusLabel(), $tr->statusTone()),
                    ])->all(),
                ],
                [
                    'title' => 'Rejected Expenses',
                    'columns' => [
                        ['label' => 'Sl No', 'type' => 'text'],
                        ['label' => 'Expense No', 'type' => 'reference'],
                        ['label' => 'Date', 'type' => 'date'],
                        ['label' => 'Submitted By', 'type' => 'person'],
                        ['label' => 'Project', 'type' => 'text'],
                        ['label' => 'Category', 'type' => 'text'],
                        ['label' => 'Amount (AED)', 'type' => 'amount'],
                        ['label' => 'Rejection Reason', 'type' => 'text'],
                    ],
                    'rows' => $payload['rejected_expenses']->values()->map(fn (Expense $exp, int $i): array => [
                        $i + 1,
                        $exp->expense_number,
                        $exp->date,
                        $exp->user?->name,
                        $exp->project ? "{$exp->project->project_number} · {$exp->project->name}" : 'General / Overhead',
                        $exp->categoryLabel(),
                        (float) $exp->grand_total,
                        $exp->rejection_reason ? ReportCell::pill($exp->rejection_reason, 'red') : null,
                    ])->all(),
                ],
            ],
        ];
    }
}
