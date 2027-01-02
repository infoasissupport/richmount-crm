<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use App\Services\PdfService;
use App\Services\ReportService;
use App\Support\DateSort;
use App\Support\ExpenseCategory;
use App\Support\ReportWorkbookExport;
use App\Support\TableSort;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(protected ReportService $reportService, protected PdfService $pdfService) {}

    /**
     * Display Report Library and Interactive Reports.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('reports.view') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized access to reports.');
        }

        if ($user->isEstimation()) {
            return $this->estimationReport($request, $user);
        }

        if ($user->isEngineer() || $user->isSiteInCharge()) {
            return $this->engineerReport($request, $user);
        }

        $reportType = $request->get('type', 'profitability');
        // the accountant's page has only the Work Flow and Petty Cash tabs; the mobile app still gets every report
        if ($user->isAccountant() && ! $request->wantsJson() && $reportType !== 'cash') {
            $reportType = 'work';
        }
        $filters = [
            'search' => $request->get('search'),
            'project_id' => $request->get('project_id'),
            'branch_id' => $request->get('branch_id'),
            'client' => $request->get('client'),
            'status' => $request->get('status'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        if ($reportType === 'work') {
            return $this->accountantWorkFlow($request);
        }

        $data = match ($reportType) {
            'profitability' => $this->reportService->projectProfitability($filters),
            'vat' => $this->reportService->vatSummary(),
            'cash' => $this->reportService->accountantCashLedgers($filters),
            default => $this->reportService->projectProfitability($filters),
        };

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'report_type' => $reportType,
                'data' => $data,
            ]);
        }

        $projectOptions = Project::orderBy('project_number')->get();
        $branchOptions = Branch::orderBy('name')->get();
        $projectRows = $reportType === 'profitability'
            ? $this->paginateReportRows($data, $request, 'projects_page')
            : null;
        $cashSummary = null;
        if ($reportType === 'cash') {
            $cashSummary = [
                'count' => $data->count(),
                'total_credited' => round((float) $data->sum('total_credited'), 2),
                'total_spent' => round((float) $data->sum('total_spent'), 2),
                'total_balance' => round((float) $data->sum('current_cash_balance'), 2),
            ];
            $data = $data->map(function (array $ledger) use ($request): array {
                $pageName = 'cash_page_'.$ledger['engineer']->id;
                $history = $this->sortedHistory($ledger['history'], 'cash_'.$ledger['engineer']->id.'_sort');
                $ledger['history'] = $this->paginateReportRows($history, $request, $pageName);

                return $ledger;
            });
        }

        return view('reports.index', compact('reportType', 'data', 'filters', 'projectOptions', 'branchOptions', 'projectRows', 'cashSummary'));
    }

    /**
     * Work Flow tab for Accountant / Super Admin: VAT, Awarded Quotations, Receivable & Payable Details,
     * Lead Report, Individual Project Full Expense Report, Pending Transfers, and Rejected Expenses.
     */
    private function accountantWorkFlow(Request $request): View|JsonResponse
    {
        $reportType = 'work';
        $payload = $this->accountantWorkFlowPayload($request);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'report_type' => $reportType,
                'data' => [
                    'vat' => $payload['vat'],
                    'awarded_quotations' => $payload['awarded_quotes']->get(),
                    'payments' => $payload['payment_flow'],
                    'leads' => $payload['leads']->get(),
                    'project_expenses' => [
                        'totals' => $payload['expense_totals'],
                        'items' => $payload['expenses']->get(),
                    ],
                    'pending_transfers' => $payload['pending_transfers']->get(),
                    'rejected_expenses' => $payload['rejected_expenses']->get(),
                ],
            ]);
        }

        $vat = $payload['vat'];
        $awardedQuotes = $payload['awarded_quotes']->paginate(10, ['*'], 'awarded_page')->withQueryString()->fragment('workAwardedQuotes');
        $paymentSummary = $payload['payment_flow']['summary'];
        $paymentRows = $this->paginateReportRows($payload['payment_flow']['rows']->all(), $request, 'payment_page')->fragment('workPayments');
        $leadView = in_array($request->get('lead_view'), ReportService::ESTIMATION_LEAD_VIEWS, true) ? $request->get('lead_view') : 'all';
        $leads = $payload['leads']->paginate(15, ['*'], 'lead_page')->withQueryString()->fragment('workLeads');
        $expenseTotals = $payload['expense_totals'];
        $projectExpenses = $payload['expenses']->paginate(15, ['*'], 'exp_page')->withQueryString()->fragment('workProjectExpenses');
        $pendingTransfers = $payload['pending_transfers']->paginate(10, ['*'], 'transfer_page')->withQueryString()->fragment('workTransfers');
        $rejectedExpenses = $payload['rejected_expenses']->paginate(10, ['*'], 'rejected_page')->withQueryString()->fragment('workRejectedExpenses');

        $projectOptions = Project::orderBy('project_number')->get(['id', 'project_number', 'name']);
        $branchOptions = Branch::orderBy('name')->get(['id', 'name']);
        $filters = [];
        $data = [];
        $projectRows = null;

        return view('reports.index', compact(
            'reportType',
            'data',
            'filters',
            'projectRows',
            'projectOptions',
            'branchOptions',
            'vat',
            'awardedQuotes',
            'paymentSummary',
            'paymentRows',
            'leadView',
            'leads',
            'expenseTotals',
            'projectExpenses',
            'pendingTransfers',
            'rejectedExpenses'
        ));
    }

    /**
     * Queries and summary totals powering Accountant Work Flow (shared by HTML view, JSON API, and Excel/PDF exports).
     *
     * @return array{
     *     vat: array<string, mixed>,
     *     awarded_quotes: Builder,
     *     payment_flow: array{summary: array<string, float>, rows: Collection<int, array<string, mixed>>},
     *     leads: Builder,
     *     expenses: Builder,
     *     expense_totals: array{count: int, subtotal: float, vat_amount: float, grand_total: float},
     *     pending_transfers: Builder,
     *     rejected_expenses: Builder
     * }
     */
    private function accountantWorkFlowPayload(Request $request): array
    {
        $awardedQuotes = $this->reportService->accountantAwardedQuotesQuery([
            'awarded_search' => $request->query('awarded_search'),
            'awarded_branch' => $request->query('awarded_branch'),
            'awarded_sort' => DateSort::direction('awarded_sort'),
        ]);

        $paymentFlow = $this->reportService->accountantPaymentFlow([
            'payment_direction' => $request->query('payment_direction'),
            'payment_search' => $request->query('payment_search'),
            'payment_sort' => DateSort::direction('payment_sort'),
        ]);

        $leads = $this->reportService->accountantLeadsQuery([
            'lead_search' => $request->query('lead_search'),
            'lead_view' => $request->query('lead_view'),
            'lead_branch' => $request->query('lead_branch'),
            'lead_date_from' => $request->query('lead_date_from'),
            'lead_date_to' => $request->query('lead_date_to'),
            'lead_sort' => DateSort::direction('lead_sort'),
        ]);

        $expenses = $this->reportService->accountantProjectExpensesQuery([
            'exp_project_id' => $request->query('exp_project_id'),
            'exp_search' => $request->query('exp_search'),
            'exp_category' => $request->query('exp_category'),
            'exp_type' => $request->query('exp_type'),
            'exp_status' => $request->query('exp_status'),
            'exp_sort' => DateSort::direction('exp_sort'),
        ]);

        return [
            'vat' => $this->reportService->vatSummary(),
            'awarded_quotes' => $awardedQuotes,
            'payment_flow' => $paymentFlow,
            'leads' => $leads,
            'expenses' => $expenses,
            'expense_totals' => $this->reportService->accountantProjectExpenseTotals($expenses),
            'pending_transfers' => $this->accountantPendingTransfersQuery($request),
            'rejected_expenses' => $this->accountantRejectedExpensesQuery($request),
        ];
    }

    /**
     * Every rejected expense the viewer may see, whoever still has to resubmit it, for Accountant Work Flow.
     *
     * @return Builder<Expense>
     */
    private function accountantRejectedExpensesQuery(Request $request): Builder
    {
        return $this->filterRejectedExpenses($request, Expense::accessibleBy($request->user()), true)
            ->with(['branch', 'user', 'vehicle', 'companyCard', 'items', 'approvedBy', 'verifiedBy']);
    }

    /**
     * All transfers awaiting receiver confirmation or Accountant verification, for Accountant Work Flow.
     *
     * @return Builder<Transfer>
     */
    private function accountantPendingTransfersQuery(Request $request): Builder
    {
        $search = trim((string) $request->query('transfer_search'));
        $status = (string) $request->query('transfer_status');

        return Transfer::query()
            ->whereIn('status', ['pending', Transfer::STATUS_RECEIVER_APPROVED])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('transfer_number', 'like', "%{$search}%")
                ->orWhereHas('fromUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('toUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('companyCard', fn (Builder $c) => $c->where('card_name', 'like', "%{$search}%")->orWhere('last_four', 'like', "%{$search}%"))))
            ->when(in_array($status, ['pending', Transfer::STATUS_RECEIVER_APPROVED], true), fn (Builder $query) => $query->where('status', $status))
            ->with(['fromUser', 'toUser', 'companyCard'])
            ->orderBy('date', DateSort::direction('transfer_sort'))
            ->orderBy('id', DateSort::direction('transfer_sort'));
    }

    /**
     * Estimation users' report: their work flow with their leads and quotations, and only their own petty cash.
     * Project profit, VAT and other users' ledgers are not part of it.
     */
    private function estimationReport(Request $request, User $user): View|JsonResponse
    {
        if ($request->get('type') === 'cash') {
            $reportType = 'cash';
            $ledger = $this->reportService->engineerCashLedger($user);
            unset($ledger['engineer']);

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'cash', 'data' => $ledger]);
            }

            $ledger['history'] = $this->paginateReportRows($this->sortedHistory($ledger['history'], 'cash_sort'), $request, 'cash_page', 15);

            return view('reports.estimation', compact('reportType', 'ledger'));
        }

        // the mobile app's default is the lead list on its own
        if ($request->wantsJson() && $request->get('type') !== 'work') {
            ['filters' => $filters, 'leads' => $leads] = $this->estimationLeads($request, $user, 'page');
            $counts = $this->reportService->estimationLeadCounts($user, $filters);

            return response()->json(['success' => true, 'report_type' => 'leads', 'counts' => $counts, 'leads' => $leads]);
        }

        return $this->workFlowReport($request, $user);
    }

    /**
     * The estimation user's Detailed Lead Report, with its search, dates and chosen quote stage.
     *
     * @return array{filters: array{search: ?string, date_from: ?string, date_to: ?string}, leadView: string, leads: LengthAwarePaginator}
     */
    private function estimationLeads(Request $request, User $user, string $pageName): array
    {
        $filters = [
            'search' => $request->get('search'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];
        $leadView = in_array($request->get('view'), ReportService::ESTIMATION_LEAD_VIEWS, true) ? $request->get('view') : 'all';

        return [
            'filters' => $filters,
            'leadView' => $leadView,
            'leads' => $this->estimationLeadsTable($user, $filters, $leadView)
                ->paginate(15, ['*'], $pageName)
                ->withQueryString(),
        ];
    }

    /**
     * Project engineers' report: their own work flow, petty cash and recorded spend only.
     * Site in charge users get the same report without the spend tab and the leads.
     * Project profit, VAT and other users' figures are not part of it.
     */
    private function engineerReport(Request $request, User $user): View|JsonResponse
    {
        $tabs = $user->isSiteInCharge() ? ['cashbook'] : ['cashbook', 'spend'];
        $reportType = in_array($request->get('type'), $tabs, true) ? $request->get('type') : 'work';

        if ($reportType === 'cashbook') {
            $ledger = $this->reportService->engineerCashLedger($user);
            unset($ledger['engineer']);

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'cashbook', 'data' => $ledger]);
            }

            $ledger['history'] = $this->paginateReportRows($this->sortedHistory($ledger['history'], 'cash_sort'), $request, 'cash_page', 15);

            return view('reports.engineer', compact('reportType', 'ledger'));
        }

        if ($reportType === 'spend') {
            $spend = $this->reportService->engineerSpendByProject($user);
            $expenses = $this->recordedBillsQuery($request, $user)
                ->paginate(15, ['*'], 'spend_page')
                ->withQueryString()
                ->fragment('recordedBills');

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'spend', 'data' => $spend, 'expenses' => $expenses]);
            }

            $spendProjects = $this->paginateSpendProjects($request, $this->filterSpendProjects($request, $spend['projects']));

            return view('reports.engineer', compact('reportType', 'spend', 'expenses', 'spendProjects'));
        }

        return $this->workFlowReport($request, $user);
    }

    /**
     * Work Flow tab of the project engineer and estimation reports: leads pending to quote,
     * and the user's own pending transfers and rejected expenses.
     */
    private function workFlowReport(Request $request, User $user): View|JsonResponse
    {
        $reportType = 'work';
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'report_type' => 'work', 'counts' => $this->reportService->workFlowCounts($user)]);
        }

        $quoteStatuses = $this->pendingQuoteStatuses($user);
        $pendingToQuote = $this->pendingToQuoteQuery($request, $user)
            ->paginate(10, ['*'], 'quote_page')
            ->withQueryString()
            ->fragment('pendingQuote');
        $pendingTransfers = $this->pendingTransfersQuery($request, $user)
            ->paginate(10, ['*'], 'transfer_page')
            ->withQueryString()
            ->fragment('pendingTransfers');
        $rejectedExpenses = $this->rejectedExpensesQuery($request, $user)
            ->paginate(10, ['*'], 'rejected_page')
            ->withQueryString()
            ->fragment('rejectedExpenses');

        $data = compact('reportType', 'pendingToQuote', 'quoteStatuses', 'pendingTransfers', 'rejectedExpenses');
        if (! $user->isEstimation()) {
            return view('reports.engineer', $data);
        }

        $leadData = $this->estimationLeads($request, $user, 'lead_page');
        $leadData['leads']->fragment('detailedLeads');

        return view('reports.estimation', $data + $leadData);
    }

    /**
     * Statuses of the user's leads that are still to be quoted, for the status filter.
     *
     * @return Collection<int, string>
     */
    private function pendingQuoteStatuses(User $user): Collection
    {
        return $this->reportService->leadsPendingToQuoteQuery($user)
            ->distinct()
            ->orderBy('status')
            ->pluck('status')
            ->filter()
            ->values();
    }

    /**
     * Leads Pending to Quote table with its search and status filter.
     *
     * @return Builder<Lead>
     */
    private function pendingToQuoteQuery(Request $request, User $user): Builder
    {
        $search = trim((string) $request->query('quote_search'));
        $status = (string) $request->query('quote_status');

        return $this->reportService->leadsPendingToQuoteQuery($user)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('lead_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%")))
            ->when($status !== '' && $this->pendingQuoteStatuses($user)->contains($status), fn (Builder $query) => $query->where('status', $status))
            ->tap(fn (Builder $query) => TableSort::query($query, 'quote_sort', 'lead_date', [
                'number' => 'lead_number',
                'client' => $this->leadClientName(),
                'project' => 'subject',
                'status' => 'status',
            ]));
    }

    /**
     * Transfers Pending table with its search and status filter.
     *
     * @return Builder<Transfer>
     */
    private function pendingTransfersQuery(Request $request, User $user): Builder
    {
        $search = trim((string) $request->query('transfer_search'));
        $status = (string) $request->query('transfer_status');

        return Transfer::openInWorkFlowOf($user)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('transfer_number', 'like', "%{$search}%")
                ->orWhereHas('fromUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('toUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('companyCard', fn (Builder $c) => $c->where('card_name', 'like', "%{$search}%")->orWhere('last_four', 'like', "%{$search}%"))))
            ->when(in_array($status, ['pending', Transfer::STATUS_RECEIVER_APPROVED, 'rejected'], true), fn (Builder $query) => $query->where('status', $status))
            ->with(['fromUser', 'toUser', 'companyCard'])
            ->tap(fn (Builder $query) => TableSort::query($query, 'transfer_sort', 'date', [
                'number' => 'transfer_number',
                'from' => User::select('name')->whereColumn('users.id', 'transfers.from_user_id'),
                'to' => User::select('name')->whereColumn('users.id', 'transfers.to_user_id'),
                'amount' => 'amount',
                'status' => 'status',
            ]));
    }

    /**
     * Rejected Expenses table with its search and category filter.
     *
     * @return Builder<Expense>
     */
    private function rejectedExpensesQuery(Request $request, User $user): Builder
    {
        return $this->filterRejectedExpenses($request, Expense::where('user_id', $user->id));
    }

    /**
     * @param  Builder<Expense>  $expenses
     * @return Builder<Expense>
     */
    private function filterRejectedExpenses(Request $request, Builder $expenses, bool $searchSubmitter = false): Builder
    {
        $search = trim((string) $request->query('rejected_search'));
        $category = (string) $request->query('rejected_category');

        return $expenses
            ->where('status', 'rejected')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $this->searchExpenses($q, $search)
                ->when($searchSubmitter, fn (Builder $q) => $q->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%")))))
            ->when(array_key_exists($category, ExpenseCategory::options()), fn (Builder $query) => $query->where('category', $category))
            ->with('project')
            ->tap(fn (Builder $query) => TableSort::query($query, 'rejected_sort', 'date', $this->expenseSortColumns()));
    }

    /**
     * Recorded Bills table (rejected bills left out) with its search and status filter.
     *
     * @return Builder<Expense>
     */
    private function recordedBillsQuery(Request $request, User $user): Builder
    {
        $search = trim((string) $request->query('bill_search'));
        $status = (string) $request->query('bill_status');

        return Expense::where('user_id', $user->id)
            ->where('status', '!=', 'rejected')
            ->when($search !== '', fn (Builder $query) => $this->searchExpenses($query, $search))
            ->when(in_array($status, ['pending', 'approved'], true), fn (Builder $query) => $query->where('status', $status))
            ->with(['project', 'companyCard'])
            ->tap(fn (Builder $query) => TableSort::query($query, 'bill_sort', 'date', $this->expenseSortColumns()));
    }

    /**
     * Spend by Project rows matching the table's search (project number / name / client) and cash or card filter.
     *
     * @param  Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, credit: float, total: float, count: int}>  $projects
     * @return Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, credit: float, total: float, count: int}>
     */
    private function filterSpendProjects(Request $request, Collection $projects): Collection
    {
        $search = mb_strtolower(trim((string) $request->query('project_search')));
        $paidBy = (string) $request->query('project_paid_by');

        return $projects
            ->when($search !== '', fn (Collection $rows) => $rows->filter(
                fn (array $row) => str_contains(mb_strtolower($row['project_number'].' '.$row['name'].' '.$row['client']), $search)
            ))
            ->when($paidBy === 'cash', fn (Collection $rows) => $rows->filter(fn (array $row) => $row['cash'] > 0))
            ->when($paidBy === 'card', fn (Collection $rows) => $rows->filter(fn (array $row) => $row['card'] > 0))
            ->when($paidBy === 'credit', fn (Collection $rows) => $rows->filter(fn (array $row) => $row['credit'] > 0))
            ->pipe(fn (Collection $rows) => collect(TableSort::rows($rows->all(), 'project_sort', ['project_number', 'name', 'client', 'count', 'cash', 'card', 'credit', 'total']) ?? $rows))
            ->values();
    }

    /**
     * Spend by Project table, 10 rows a page.
     *
     * @param  Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, credit: float, total: float, count: int}>  $rows
     */
    private function paginateSpendProjects(Request $request, Collection $rows): LengthAwarePaginator
    {
        $perPage = 10;
        $page = max(1, $request->integer('project_page', 1));

        return (new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'pageName' => 'project_page']
        ))->withQueryString()->fragment('spendByProject');
    }

    /**
     * A petty cash ledger in the order of its headings: newest first unless another order is chosen.
     * Each row keeps the running balance worked out oldest-first.
     *
     * @param  list<array<string, mixed>>  $history  oldest first
     * @return list<array<string, mixed>>
     */
    private function sortedHistory(array $history, string $key): array
    {
        $newestFirst = array_reverse($history);

        return TableSort::rows($newestFirst, $key, ['reference', 'type_label', 'description', 'notes', 'in', 'out', 'balance'])
            ?? (DateSort::direction($key) === 'asc' ? $history : $newestFirst);
    }

    /**
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function pettyCashReport(User $user): array
    {
        $history = $this->reportService->engineerCashLedger($user)['history'];

        return $this->reportService->pettyCashReport($user, $this->sortedHistory($history, 'cash_sort'));
    }

    /**
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function estimationLeadReport(Request $request, User $user): array
    {
        $filters = $request->only(['search', 'date_from', 'date_to']);
        $view = in_array($request->get('view'), ReportService::ESTIMATION_LEAD_VIEWS, true) ? $request->get('view') : 'all';

        return $this->reportService->estimationLeadReport($this->estimationLeadsTable($user, $filters, $view)->get(), $filters, $view);
    }

    /**
     * Rows of the Detailed Lead Report in the order of its headings, for the page and its downloads.
     *
     * @param  array{search?: ?string, date_from?: ?string, date_to?: ?string}  $filters
     * @return Builder<Lead>
     */
    private function estimationLeadsTable(User $user, array $filters, string $view): Builder
    {
        $latestQuote = fn (string $column) => Quotation::select($column)
            ->whereColumn('quotations.lead_id', 'leads.id')
            ->latest('created_at')
            ->latest('id')
            ->limit(1);

        return TableSort::query(
            $this->reportService
                ->applyEstimationLeadView($this->reportService->estimationLeadsQuery($user, $filters), $view)
                ->with(['assignedEngineer', 'createdBy', 'latestQuotation']),
            'lead_sort',
            'lead_date',
            [
                'number' => 'lead_number',
                'client' => $this->leadClientName(),
                'project' => 'subject',
                'engineer' => User::select('name')->whereColumn('users.id', 'leads.assigned_engineer_id'),
                'estimator' => User::select('name')->whereColumn('users.id', 'leads.created_by_id'),
                'quote' => $latestQuote('quote_number'),
                'quote_status' => $latestQuote('status'),
                'quote_value' => $latestQuote('grand_total'),
            ]
        );
    }

    /** The client name shown in the lead tables. */
    private function leadClientName(): Expression
    {
        return DB::raw("COALESCE(NULLIF(customer_name, ''), company_name)");
    }

    /**
     * @return array<string, string|Builder<Project>|Builder<User>>
     */
    private function expenseSortColumns(): array
    {
        return [
            'number' => 'expense_number',
            'project' => Project::select('project_number')->whereColumn('projects.id', 'expenses.project_id'),
            'submitted_by' => User::select('name')->whereColumn('users.id', 'expenses.user_id'),
            'category' => 'category',
            'vendor' => 'vendor_name',
            'paid_by' => 'type',
            'amount' => 'grand_total',
            'status' => 'status',
            'reason' => 'rejection_reason',
        ];
    }

    /**
     * Matches an engineer's expense by its number, vendor, description or project.
     *
     * @param  Builder<Expense>  $query
     * @return Builder<Expense>
     */
    private function searchExpenses(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('expense_number', 'like', "%{$search}%")
            ->orWhere('vendor_name', 'like', "%{$search}%")
            ->orWhere('description', 'like', "%{$search}%")
            ->orWhereHas('project', fn (Builder $p) => $p->where('project_number', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")));
    }

    public function project(Project $project, Request $request): View|JsonResponse
    {
        $user = $request->user();
        if (! $user->can('reports.view') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized access to reports.');
        }
        // project financials (profit, invoices, VAT) are not shown to estimation, project engineers or site in charge users
        abort_if($user->isEstimation() || $user->isEngineer() || $user->isSiteInCharge(), 403, 'Unauthorized access to reports.');

        $detail = $this->reportService->projectFinancialDetail($project);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'project' => $project->load(['branch', 'assignedEngineer']),
                'detail' => $detail,
            ]);
        }

        $incomeSearch = mb_strtolower(trim((string) $request->query('income_search')));
        $incomePayment = (string) $request->query('income_payment');
        $incomeRows = array_values(array_filter($detail['income_rows'], fn (array $row) => ($incomeSearch === '' || str_contains(mb_strtolower($row['invoice_number'].' '.$row['description'].' '.$row['client']), $incomeSearch))
            && ($incomePayment === '' || $row['payment_status'] === $incomePayment)));

        $expenseSearch = mb_strtolower(trim((string) $request->query('expense_search')));
        $expenseCategory = (string) $request->query('expense_category');
        $expenseRows = array_values(array_filter($detail['expense_rows'], fn (array $row) => ($expenseSearch === '' || str_contains(mb_strtolower($row['expense_number'].' '.$row['description'].' '.$row['vendor'].' '.$row['created_by']), $expenseSearch))
            && ($expenseCategory === '' || $row['category'] === $expenseCategory)));

        $incomeRows = TableSort::rows($incomeRows, 'income_sort', ['invoice_number', 'description', 'client', 'invoice_amount', 'tax_amount', 'invoice_status', 'payment_status'])
            ?? DateSort::rows($incomeRows, DateSort::direction('income_sort'));
        $expenseRows = TableSort::rows($expenseRows, 'expense_sort', ['expense_number', 'category', 'description', 'vendor', 'amount', 'tax', 'payment_method', 'receipt', 'branch', 'created_by'])
            ?? DateSort::rows($expenseRows, DateSort::direction('expense_sort'));

        $detail['income_rows'] = $this->paginateReportRows($incomeRows, $request, 'income_page')->fragment('projectIncome');
        $detail['expense_rows'] = $this->paginateReportRows($expenseRows, $request, 'expense_page')->fragment('projectExpenses');

        return view('reports.project', [
            'project' => $project,
            'detail' => $detail,
        ]);
    }

    private function paginateReportRows(array $rows, Request $request, string $pageName, int $perPage = 10): LengthAwarePaginator
    {
        $currentPage = LengthAwarePaginator::resolveCurrentPage($pageName);

        return (new LengthAwarePaginator(
            array_slice($rows, ($currentPage - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ],
        ))->appends($request->except($pageName));
    }

    /**
     * Export Report to CSV (estimation users and project engineers: their own report to Excel).
     */
    public function export(Request $request): Response|BinaryFileResponse
    {
        $user = $request->user();
        if (! $user->can('reports.export') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized to export reports.');
        }
        // the exports below are project financials; estimation, project engineers and site in charge users export their own report instead
        if ($user->isEstimation() || $user->isEngineer() || $user->isSiteInCharge()) {
            return $this->reportExcel($this->ownReport($request, $user));
        }
        if ($report = $this->accountsReport($request)) {
            return $this->reportExcel($report);
        }

        $reportType = $request->get('type', 'profitability');
        $filters = [
            'search' => $request->get('search'),
            'project_id' => $request->get('project_id'),
            'branch_id' => $request->get('branch_id'),
            'client' => $request->get('client'),
            'status' => $request->get('status'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        if ($reportType === 'profitability') {
            $rows = $this->reportService->projectProfitability($filters);
            $csv = "Project Number,Project Name,Client,Branch,Status,Contract Amount,Total Invoiced,Total Received,Total Expenses,Outstanding,Net Profit,Profit Margin %\n";
            foreach ($rows as $r) {
                $csv .= "\"{$r['project_number']}\",\"{$r['name']}\",\"{$r['client']}\",\"{$r['branch']}\",\"{$r['status']}\",{$r['contract_value']},{$r['total_invoiced']},{$r['total_received']},{$r['total_expenses']},{$r['outstanding_amount']},{$r['net_profit']},{$r['profit_margin']}\n";
            }

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="Project_Financial_Report.csv"',
            ]);
        }

        return response('Report type not supported for CSV export', 400);
    }

    public function pdf(Request $request): Response
    {
        $user = $request->user();
        if (! $user->can('reports.export') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized to export reports.');
        }
        // the exports below are project financials; estimation, project engineers and site in charge users export their own report instead
        if ($user->isEstimation() || $user->isEngineer() || $user->isSiteInCharge()) {
            return $this->reportPdf($this->ownReport($request, $user), $user);
        }
        if ($report = $this->accountsReport($request)) {
            return $this->reportPdf($report, $user);
        }

        $filters = [
            'search' => $request->get('search'),
            'project_id' => $request->get('project_id'),
            'branch_id' => $request->get('branch_id'),
            'client' => $request->get('client'),
            'status' => $request->get('status'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        $report = $this->reportService->projectFinancialReport($filters);

        return $this->pdfService->generateReportPdf($report, $user, 'Project_Financial_Report.pdf');
    }

    /**
     * @param  array{title: string, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}  $report
     */
    private function reportExcel(array $report): BinaryFileResponse
    {
        return Excel::download(new ReportWorkbookExport($report['tables']), $this->exportFilename($report['title'], 'xlsx'));
    }

    /**
     * @param  array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}  $report
     */
    private function reportPdf(array $report, User $user): Response
    {
        return $this->pdfService->generateReportPdf($report, $user, $this->exportFilename($report['title'], 'pdf'));
    }

    /**
     * The VAT return, Work Flow tables, or petty cash reports for Accounts. Null for the project report, which has its own export.
     *
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}|null
     */
    private function accountsReport(Request $request): ?array
    {
        if ($request->query('type') === 'vat') {
            return $this->reportService->vatReport();
        }

        if ($request->query('type') === 'cash') {
            if ($request->filled('engineer')) {
                $engineer = User::whereIn('role_name', User::pettyCashRoleNames())->findOrFail($request->integer('engineer'));

                return $this->pettyCashReport($engineer);
            }

            $ledgers = $this->reportService->accountantCashLedgers($request->only(['search', 'branch_id']));

            return $this->reportService->pettyCashSummaryReport($ledgers, $this->filterLabels([
                'Search' => $request->query('search'),
                'Branch' => $request->filled('branch_id') ? Branch::find($request->integer('branch_id'))?->name : null,
            ]));
        }

        if ($request->query('type') === 'work') {
            $payload = $this->accountantWorkFlowPayload($request);
            $selectedProject = $request->query('exp_project_id') === 'overhead'
                ? 'General / Overhead'
                : ($request->filled('exp_project_id') ? Project::find($request->integer('exp_project_id'))?->project_number : null);

            $report = $this->reportService->accountantWorkFlowReport([
                'vat' => $payload['vat'],
                'awarded_quotes' => $payload['awarded_quotes']->get(),
                'payment_flow' => $payload['payment_flow'],
                'leads' => $payload['leads']->get(),
                'expenses' => $payload['expenses']->get(),
                'expense_totals' => $payload['expense_totals'],
                'pending_transfers' => $payload['pending_transfers']->get(),
                'rejected_expenses' => $payload['rejected_expenses']->get(),
            ], $this->filterLabels([
                'Awarded search' => $request->query('awarded_search'),
                'Payment direction' => $request->query('payment_direction') ? ucfirst((string) $request->query('payment_direction')) : null,
                'Payment search' => $request->query('payment_search'),
                'Lead search' => $request->query('lead_search'),
                'Project filter' => $selectedProject,
                'Expense search' => $request->query('exp_search'),
                'Transfers search' => $request->query('transfer_search'),
                'Rejected expenses search' => $request->query('rejected_search'),
                'Rejected expenses category' => ExpenseCategory::options()[(string) $request->query('rejected_category')] ?? null,
            ]));

            return $this->extractReportTable($report, $request->query('table'));
        }

        return null;
    }

    /**
     * Narrow a multi-table report to one named table slug when ?table= is present.
     *
     * @param  array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}  $report
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function extractReportTable(array $report, ?string $tableSlug): array
    {
        if (! filled($tableSlug)) {
            return $report;
        }

        $table = collect($report['tables'])->first(fn (array $table) => Str::slug($table['title']) === $tableSlug);
        abort_if($table === null, 404);

        return ['title' => $table['title'], 'filters' => $report['filters'], 'summary' => [], 'tables' => [$table]];
    }

    /**
     * The report being exported: the whole tab, or only the table named in the query, as its own report.
     *
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function ownReport(Request $request, User $user): array
    {
        return $this->extractReportTable($this->ownReportTab($request, $user), $request->query('table'));
    }

    /**
     * The report tab being exported, with the same search and filters as the page. Any other report type is refused.
     *
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function ownReportTab(Request $request, User $user): array
    {
        $reportOwner = match (true) {
            $user->isEstimation() => 'estimation',
            $user->isSiteInCharge() => 'site',
            default => 'engineer',
        };

        return match ($reportOwner.':'.$request->query('type')) {
            'estimation:leads' => $this->estimationLeadReport($request, $user),
            'estimation:cash', 'engineer:cashbook', 'site:cashbook' => $this->pettyCashReport($user),
            'estimation:work', 'engineer:work', 'site:work' => $this->reportService->workFlowReport(
                $user,
                $this->pendingToQuoteQuery($request, $user)->get(),
                $this->pendingTransfersQuery($request, $user)->get(),
                $this->rejectedExpensesQuery($request, $user)->get(),
                $this->filterLabels([
                    'Leads search' => $request->query('quote_search'),
                    'Lead status' => $request->query('quote_status'),
                    'Transfers search' => $request->query('transfer_search'),
                    'Transfer status' => $request->query('transfer_status') ? Transfer::labelForStatus((string) $request->query('transfer_status')) : null,
                    'Rejected expenses search' => $request->query('rejected_search'),
                    'Rejected expenses category' => ExpenseCategory::options()[(string) $request->query('rejected_category')] ?? null,
                ])
            ),
            'engineer:spend' => $this->engineerSpendReport($request, $user),
            default => abort(403, 'Unauthorized to export reports.'),
        };
    }

    /**
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function engineerSpendReport(Request $request, User $user): array
    {
        $spend = $this->reportService->engineerSpendByProject($user);

        return $this->reportService->engineerSpendReport(
            $spend,
            $this->filterSpendProjects($request, $spend['projects']),
            $this->recordedBillsQuery($request, $user)->get(),
            $this->filterLabels([
                'Projects search' => $request->query('project_search'),
                'Projects paid by' => $request->query('project_paid_by') ? ucfirst((string) $request->query('project_paid_by')) : null,
                'Bills search' => $request->query('bill_search'),
                'Bill status' => $request->query('bill_status') ? ucfirst((string) $request->query('bill_status')) : null,
            ])
        );
    }

    /**
     * "Name: value" for each filter in use, printed under the PDF title.
     *
     * @param  array<string, ?string>  $filters
     * @return list<string>
     */
    private function filterLabels(array $filters): array
    {
        return collect($filters)->filter()->map(fn (string $value, string $name) => "{$name}: {$value}")->values()->all();
    }

    private function exportFilename(string $title, string $extension): string
    {
        return Str::slug($title, '_').'_'.now()->format('Y-m-d').'.'.$extension;
    }
}
