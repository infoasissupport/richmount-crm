<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Services\PdfService;
use App\Services\ReportService;
use App\Support\ExpenseCategory;
use App\Support\ReportWorkbookExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
     * Estimation users' report: their work flow, leads and quotations, and only their own petty cash.
     * Project profit, VAT and other users' ledgers are not part of it.
     */
    private function estimationReport(Request $request, User $user): View|JsonResponse
    {
        // Work Flow opens first; a lead list link without a type, and the mobile app's default, stay on the leads
        $opensWorkFlow = $request->get('type') === null && ! $request->wantsJson() && ! $request->hasAny(['view', 'search', 'date_from', 'date_to']);
        if ($request->get('type') === 'work' || $opensWorkFlow) {
            return $this->workFlowReport($request, $user);
        }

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
     * Project engineers' report: their own work flow, petty cash and recorded spend only.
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
     * Work Flow tab of the project engineer and estimation reports: figures, leads pending to quote,
     * and the user's own pending transfers and rejected expenses.
     */
    private function workFlowReport(Request $request, User $user): View|JsonResponse
    {
        $reportType = 'work';
        $counts = $this->reportService->workFlowCounts($user);
        $workLabels = $this->reportService->workFlowLabels($user);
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

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'report_type' => 'work', 'counts' => $counts]);
        }

        return view($user->isEstimation() ? 'reports.estimation' : 'reports.engineer', compact('reportType', 'counts', 'workLabels', 'pendingToQuote', 'quoteStatuses', 'pendingTransfers', 'rejectedExpenses'));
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
            ->orderByDesc('lead_date');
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

        return Transfer::pendingInvolving($user)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('transfer_number', 'like', "%{$search}%")
                ->orWhereHas('fromUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                ->orWhereHas('toUser', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))))
            ->when(in_array($status, ['pending', Transfer::STATUS_RECEIVER_APPROVED], true), fn (Builder $query) => $query->where('status', $status))
            ->with(['fromUser', 'toUser'])
            ->latest('date')
            ->latest('id');
    }

    /**
     * Rejected Expenses table with its search and category filter.
     *
     * @return Builder<Expense>
     */
    private function rejectedExpensesQuery(Request $request, User $user): Builder
    {
        $search = trim((string) $request->query('rejected_search'));
        $category = (string) $request->query('rejected_category');

        return Expense::where('user_id', $user->id)
            ->where('status', 'rejected')
            ->when($search !== '', fn (Builder $query) => $this->searchExpenses($query, $search))
            ->when(array_key_exists($category, ExpenseCategory::options()), fn (Builder $query) => $query->where('category', $category))
            ->with('project')
            ->latest('date')
            ->latest('id');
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
            ->latest('date')
            ->latest('id');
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
     * Export Report to CSV (estimation users and project engineers: their own report to Excel).
     */
    public function export(Request $request): Response|BinaryFileResponse
    {
        $user = $request->user();
        if (! $user->can('reports.export') && ! $user->isSuperAdmin() && ! $user->isAccountant()) {
            abort(403, 'Unauthorized to export reports.');
        }
        // the exports below are project financials; estimation users and project engineers export their own report instead
        if ($user->isEstimation() || $user->isEngineer()) {
            return $this->ownReportExcel($request, $user);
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
        // the exports below are project financials; estimation users and project engineers export their own report instead
        if ($user->isEstimation() || $user->isEngineer()) {
            return $this->ownReportPdf($request, $user);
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

    private function ownReportExcel(Request $request, User $user): BinaryFileResponse
    {
        $report = $this->ownReport($request, $user);

        return Excel::download(new ReportWorkbookExport($report['tables']), $this->exportFilename($report['title'], 'xlsx'));
    }

    private function ownReportPdf(Request $request, User $user): Response
    {
        $report = $this->ownReport($request, $user);

        return $this->pdfService->generateReportPdf($report, $user, $this->exportFilename($report['title'], 'pdf'));
    }

    /**
     * The report tab being exported, with the same search and filters as the page. Any other report type is refused.
     *
     * @return array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}
     */
    private function ownReport(Request $request, User $user): array
    {
        return match (($user->isEstimation() ? 'estimation' : 'engineer').':'.$request->query('type')) {
            'estimation:leads' => $this->reportService->estimationLeadReport(
                $user,
                $request->only(['search', 'date_from', 'date_to']),
                in_array($request->get('view'), ReportService::ESTIMATION_LEAD_VIEWS, true) ? $request->get('view') : 'all'
            ),
            'estimation:cash', 'engineer:cashbook' => $this->reportService->pettyCashReport($user),
            'estimation:work', 'engineer:work' => $this->reportService->workFlowReport(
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
