<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Services\ReportService;
use App\Support\ExpenseCategory;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(protected ReportService $reportService) {}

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

        if ($user->isEngineer()) {
            return $this->engineerReport($request, $user);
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

        $data = match ($reportType) {
            'profitability' => $this->reportService->projectProfitability($filters),
            'vat' => $this->reportService->vatSummary(),
            'cash' => User::whereIn('role_name', User::PETTY_CASH_ROLES)->get()->map(fn ($e) => $this->reportService->engineerCashLedger($e)),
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
        if ($reportType === 'cash') {
            $data = $data->map(function (array $ledger) use ($request): array {
                $pageName = 'cash_page_'.$ledger['engineer']->id;
                $ledger['history'] = $this->paginateReportRows($ledger['history'], $request, $pageName);

                return $ledger;
            });
        }

        return view('reports.index', compact('reportType', 'data', 'filters', 'projectOptions', 'branchOptions', 'projectRows'));
    }

    /**
     * Estimation users' report: their leads and quotations, and only their own petty cash.
     * Project profit, VAT and other users' ledgers are not part of it.
     */
    private function estimationReport(Request $request, User $user): View|JsonResponse
    {
        $reportType = $request->get('type') === 'cash' ? 'cash' : 'leads';
        $filters = [
            'search' => $request->get('search'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];
        $leadView = in_array($request->get('view'), ReportService::ESTIMATION_LEAD_VIEWS, true) ? $request->get('view') : 'all';

        if ($reportType === 'cash') {
            $ledger = $this->reportService->engineerCashLedger($user);
            unset($ledger['engineer']);

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'cash', 'data' => $ledger]);
            }

            // newest first; each row keeps the running balance worked out oldest-first
            $ledger['history'] = $this->paginateReportRows(array_reverse($ledger['history']), $request, 'cash_page', 15);

            return view('reports.estimation', compact('reportType', 'filters', 'leadView', 'ledger'));
        }

        $counts = $this->reportService->estimationLeadCounts($user, $filters);
        $leads = $this->reportService
            ->applyEstimationLeadView($this->reportService->estimationLeadsQuery($user, $filters), $leadView)
            ->with(['assignedEngineer', 'createdBy', 'latestQuotation'])
            ->orderByDesc('lead_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'report_type' => 'leads', 'counts' => $counts, 'leads' => $leads]);
        }

        return view('reports.estimation', compact('reportType', 'filters', 'leadView', 'counts', 'leads'));
    }

    /**
     * Project engineers' report: their own work figures, cash book and recorded spend only.
     * Project profit, VAT and other users' figures are not part of it.
     */
    private function engineerReport(Request $request, User $user): View|JsonResponse
    {
        $reportType = in_array($request->get('type'), ['cashbook', 'spend'], true) ? $request->get('type') : 'work';

        if ($reportType === 'cashbook') {
            $ledger = $this->reportService->engineerCashLedger($user);
            unset($ledger['engineer']);

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'cashbook', 'data' => $ledger]);
            }

            // newest first; each row keeps the running balance worked out oldest-first
            $ledger['history'] = $this->paginateReportRows(array_reverse($ledger['history']), $request, 'cash_page', 15);

            return view('reports.engineer', compact('reportType', 'ledger'));
        }

        if ($reportType === 'spend') {
            $spend = $this->reportService->engineerSpendByProject($user);
            $billSearch = trim((string) $request->query('bill_search'));
            $billStatus = (string) $request->query('bill_status');
            $expenses = Expense::where('user_id', $user->id)
                ->where('status', '!=', 'rejected')
                ->when($billSearch !== '', fn (Builder $query) => $this->searchExpenses($query, $billSearch))
                ->when(in_array($billStatus, ['pending', 'approved'], true), fn (Builder $query) => $query->where('status', $billStatus))
                ->with(['project', 'companyCard'])
                ->latest('date')
                ->latest('id')
                ->paginate(15, ['*'], 'spend_page')
                ->withQueryString()
                ->fragment('recordedBills');

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'report_type' => 'spend', 'data' => $spend, 'expenses' => $expenses]);
            }

            $spendProjects = $this->paginateSpendProjects($request, $spend['projects']);

            return view('reports.engineer', compact('reportType', 'spend', 'expenses', 'spendProjects'));
        }

        $counts = $this->reportService->engineerWorkCounts($user);
        $quoteSearch = trim((string) $request->query('quote_search'));
        $quoteStatus = (string) $request->query('quote_status');
        $quoteStatuses = $this->reportService->engineerLeadsPendingToQuoteQuery($user)
            ->distinct()
            ->orderBy('status')
            ->pluck('status')
            ->filter()
            ->values();
        $pendingToQuote = $this->reportService->engineerLeadsPendingToQuoteQuery($user)
            ->when($quoteSearch !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('lead_number', 'like', "%{$quoteSearch}%")
                ->orWhere('customer_name', 'like', "%{$quoteSearch}%")
                ->orWhere('company_name', 'like', "%{$quoteSearch}%")
                ->orWhere('subject', 'like', "%{$quoteSearch}%")))
            ->when($quoteStatus !== '' && $quoteStatuses->contains($quoteStatus), fn (Builder $query) => $query->where('status', $quoteStatus))
            ->orderByDesc('lead_date')
            ->paginate(10, ['*'], 'quote_page')
            ->withQueryString()
            ->fragment('pendingQuote');
        $transferSearch = trim((string) $request->query('transfer_search'));
        $transferStatus = (string) $request->query('transfer_status');
        $pendingTransfers = Transfer::pendingInvolving($user)
            ->when($transferSearch !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('transfer_number', 'like', "%{$transferSearch}%")
                ->orWhereHas('fromUser', fn (Builder $u) => $u->where('name', 'like', "%{$transferSearch}%"))
                ->orWhereHas('toUser', fn (Builder $u) => $u->where('name', 'like', "%{$transferSearch}%"))))
            ->when(in_array($transferStatus, ['pending', Transfer::STATUS_RECEIVER_APPROVED], true), fn (Builder $query) => $query->where('status', $transferStatus))
            ->with(['fromUser', 'toUser'])
            ->latest('date')
            ->latest('id')
            ->paginate(10, ['*'], 'transfer_page')
            ->withQueryString()
            ->fragment('pendingTransfers');
        $rejectedSearch = trim((string) $request->query('rejected_search'));
        $rejectedCategory = (string) $request->query('rejected_category');
        $rejectedExpenses = Expense::where('user_id', $user->id)
            ->where('status', 'rejected')
            ->when($rejectedSearch !== '', fn (Builder $query) => $this->searchExpenses($query, $rejectedSearch))
            ->when(array_key_exists($rejectedCategory, ExpenseCategory::options()), fn (Builder $query) => $query->where('category', $rejectedCategory))
            ->with('project')
            ->latest('date')
            ->latest('id')
            ->paginate(10, ['*'], 'rejected_page')
            ->withQueryString()
            ->fragment('rejectedExpenses');

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'report_type' => 'work', 'counts' => $counts]);
        }

        return view('reports.engineer', compact('reportType', 'counts', 'pendingToQuote', 'quoteStatuses', 'pendingTransfers', 'rejectedExpenses'));
    }

    /**
     * Spend by Project table: search by project number / name / client, filter to rows with cash or card spend, 10 rows a page.
     *
     * @param  Collection<int, array{project_number: string, name: string, client: ?string, cash: float, card: float, total: float, count: int}>  $projects
     */
    private function paginateSpendProjects(Request $request, Collection $projects): LengthAwarePaginator
    {
        $search = mb_strtolower(trim((string) $request->query('project_search')));
        $paidBy = (string) $request->query('project_paid_by');

        $rows = $projects
            ->when($search !== '', fn (Collection $rows) => $rows->filter(
                fn (array $row) => str_contains(mb_strtolower($row['project_number'].' '.$row['name'].' '.$row['client']), $search)
            ))
            ->when($paidBy === 'cash', fn (Collection $rows) => $rows->filter(fn (array $row) => $row['cash'] > 0))
            ->when($paidBy === 'card', fn (Collection $rows) => $rows->filter(fn (array $row) => $row['card'] > 0))
            ->values();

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
        // project financials (profit, invoices, VAT) are not shown to estimation or project engineers
        abort_if($user->isEstimation() || $user->isEngineer(), 403, 'Unauthorized access to reports.');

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
     * Export Report to CSV.
     */
    public function export(Request $request): Response
    {
        $user = $request->user();
        if (! $user->can('reports.export') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized to export reports.');
        }
        // these exports are project financials, which estimation and project engineers do not see
        abort_if($user->isEstimation() || $user->isEngineer(), 403, 'Unauthorized to export reports.');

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
        // these exports are project financials, which estimation and project engineers do not see
        abort_if($user->isEstimation() || $user->isEngineer(), 403, 'Unauthorized to export reports.');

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

        $data = $this->reportService->projectProfitability($filters);
        $html = view('reports.pdf', [
            'reportType' => $reportType,
            'data' => $data,
            'filters' => $filters,
        ])->render();

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Project_Financial_Report.pdf"',
        ]);
    }
}
