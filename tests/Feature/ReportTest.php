<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use App\Services\ReportService;
use App\Support\ReportTableExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_project_financial_report_lists_projects_with_view_details_action(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        $project = Project::create([
            'project_number' => 'PRJ-REPORT-001',
            'name' => 'Financial Report Project',
            'branch_id' => $branch->id,
            'client_name' => 'Alpha Client',
            'contract_value' => 20000,
            'status' => 'open',
        ]);

        $this->actingAs($admin);

        $response = $this->get(route('reports.index'));

        $response->assertOk();
        $response->assertSee('Project Job-Costing & Profit Margin Analysis');
        $response->assertSee(route('reports.project', $project), false);
        $response->assertSee('View Details', false);
    }

    public function test_profitability_report_paginates_projects_without_changing_summary_totals(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        foreach (range(1, 11) as $index) {
            Project::create([
                'project_number' => sprintf('PRJ-PAGE-%02d', $index),
                'name' => sprintf('Pagination Regression Project %02d', $index),
                'branch_id' => $branch->id,
                'client_name' => 'Pagination Regression Client',
                'contract_value' => 100,
                'status' => 'open',
            ]);
        }

        $this->actingAs($admin);

        $response = $this->get(route('reports.index', [
            'search' => 'Pagination Regression',
            'projects_page' => 2,
        ]));

        $response->assertOk();
        $response->assertSee('11 projects');
        $response->assertSee('projects_page=2', false);
        $response->assertViewHas('projectRows', fn ($projectRows) => $projectRows->total() === 11
            && $projectRows->currentPage() === 2
            && $projectRows->count() === 1
        );
    }

    public function test_engineer_cash_ledgers_paginate_history_independently(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::firstOrFail();

        foreach (range(1, 11) as $index) {
            Expense::create([
                'expense_number' => sprintf('EXP-CASH-PAGE-%02d', $index),
                'branch_id' => $branch->id,
                'user_id' => $engineer->id,
                'category' => 'purchase',
                'vendor_name' => 'Cash Pagination Supplier',
                'date' => now()->subDays($index),
                'type' => 'cash',
                'subtotal' => 50,
                'vat_rate' => 0.05,
                'vat_amount' => 2.5,
                'grand_total' => 52.5,
                'description' => 'Cash pagination expense',
                'status' => 'approved',
            ]);
        }

        $pageName = 'cash_page_'.$engineer->id;
        $this->actingAs($accountant);

        $response = $this->get(route('reports.index', [
            'type' => 'cash',
            $pageName => 2,
        ]));

        $response->assertOk();
        $response->assertSee($pageName.'=1', false); // the pager's link back to page 1
        $response->assertViewHas('data', function ($ledgers) use ($engineer): bool {
            $ledger = $ledgers->first(fn (array $ledger): bool => $ledger['engineer']->id === $engineer->id);

            return $ledger !== null
                && $ledger['history']->total() >= 11
                && $ledger['history']->currentPage() === 2;
        });
    }

    public function test_project_detail_report_displays_financial_summary_and_transactions(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();
        $user = User::where('role_name', 'engineer')->firstOrFail();

        $project = Project::create([
            'project_number' => 'PRJ-DETAIL-001',
            'name' => 'Detailed Project',
            'branch_id' => $branch->id,
            'engineer_id' => $user->id,
            'client_name' => 'Beta Client',
            'contract_value' => 10000,
            'status' => 'inprogress',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-2026-0001',
            'project_id' => $project->id,
            'branch_id' => $branch->id,
            'created_by_id' => $accountant->id,
            'client_name' => 'Beta Client',
            'invoice_date' => now()->subDays(5),
            'subtotal' => 8000,
            'vat_rate' => 0.05,
            'vat_amount' => 400,
            'grand_total' => 8400,
            'status' => 'paid',
        ]);

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'recorded_by_id' => $accountant->id,
            'payment_reference' => 'REF-100',
            'payment_date' => now()->subDays(4),
            'amount' => 8400,
            'payment_method' => 'bank_transfer',
        ]);

        Expense::create([
            'expense_number' => 'EXP-2026-0001',
            'project_id' => $project->id,
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'category' => 'purchase',
            'vendor_name' => 'BuildMart',
            'date' => now()->subDays(2),
            'type' => 'cash',
            'subtotal' => 3000,
            'vat_rate' => 0.05,
            'vat_amount' => 150,
            'grand_total' => 3150,
            'description' => 'Concrete and cement',
            'status' => 'approved',
        ]);

        $this->actingAs($accountant);

        $response = $this->get(route('reports.project', $project));

        $response->assertOk();
        $response->assertSee('Project Financial Overview');
        $response->assertSee('Contract Amount');
        $response->assertSee('Total Invoiced');
        $response->assertSee('Total Received');
        $response->assertSee('Total Expenses');
        $response->assertSee('Outstanding Amount');
        $response->assertSee('Net Profit');
        $response->assertSee('Profit Margin');
        $response->assertSee('Project Income Details');
        $response->assertSee('Project Expense Details');
    }

    public function test_project_detail_report_paginates_income_and_expenses_independently(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();
        $user = User::where('role_name', 'engineer')->firstOrFail();
        $project = Project::create([
            'project_number' => 'PRJ-PAGES-001',
            'name' => 'Paginated Project',
            'branch_id' => $branch->id,
            'engineer_id' => $user->id,
            'client_name' => 'Pagination Client',
            'contract_value' => 10000,
            'status' => 'inprogress',
        ]);

        foreach (range(1, 11) as $index) {
            Invoice::create([
                'invoice_number' => sprintf('INV-PAGE-%02d', $index),
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'created_by_id' => $accountant->id,
                'client_name' => 'Pagination Client',
                'invoice_date' => now()->subDays($index),
                'subtotal' => 100,
                'vat_rate' => 0.05,
                'vat_amount' => 5,
                'grand_total' => 105,
                'status' => 'sent',
            ]);

            Expense::create([
                'expense_number' => sprintf('EXP-PAGE-%02d', $index),
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'category' => 'purchase',
                'vendor_name' => 'Pagination Supplier',
                'date' => now()->subDays($index),
                'type' => 'cash',
                'subtotal' => 50,
                'vat_rate' => 0.05,
                'vat_amount' => 2.5,
                'grand_total' => 52.5,
                'description' => 'Pagination expense',
                'status' => 'approved',
            ]);
        }

        $this->actingAs($accountant);

        $response = $this->get(route('reports.project', [
            'project' => $project,
            'income_page' => 2,
            'expense_page' => 2,
        ]));

        $response->assertOk();
        $response->assertSee('INV-PAGE-11');
        $response->assertDontSee('INV-PAGE-01');
        $response->assertSee('EXP-PAGE-11');
        $response->assertDontSee('EXP-PAGE-01');
        $response->assertSee('income_page=2', false);
        $response->assertSee('expense_page=2', false);
    }

    public function test_profitability_report_filters_projects_by_search_branch_and_status(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        [$dubai, $otherBranch] = Branch::orderBy('id')->take(2)->get()->all();
        $project = fn (string $number, Branch $branch, string $status) => Project::create([
            'project_number' => $number,
            'name' => $number.' works',
            'branch_id' => $branch->id,
            'client_name' => 'Filter Client',
            'contract_value' => 1000,
            'status' => $status,
        ]);
        $project('PRJ-FILTER-OPEN', $dubai, 'open');
        $project('PRJ-FILTER-CLOSED', $dubai, 'closed');
        $project('PRJ-FILTER-ELSEWHERE', $otherBranch, 'open');

        $this->actingAs($admin)
            ->get(route('reports.index', ['search' => 'PRJ-FILTER', 'branch_id' => $dubai->id, 'status' => 'open']))
            ->assertOk()
            ->assertSee('PRJ-FILTER-OPEN')
            ->assertDontSee('PRJ-FILTER-CLOSED')
            ->assertDontSee('PRJ-FILTER-ELSEWHERE');

        $this->get(route('reports.index', ['search' => 'FILTER-CLOSED']))
            ->assertOk()
            ->assertSee('PRJ-FILTER-CLOSED')
            ->assertDontSee('PRJ-FILTER-OPEN');
    }

    public function test_engineer_cash_ledgers_filter_by_search_and_branch(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        [$found, $other] = User::where('role_name', 'engineer')->orderBy('id')->take(2)->get()->all();

        $this->actingAs($accountant)
            ->get(route('reports.index', ['type' => 'cash', 'search' => $found->email]))
            ->assertOk()
            ->assertSee($found->email)
            ->assertDontSee($other->email);

        $this->get(route('reports.index', ['type' => 'cash', 'branch_id' => $other->branch_id]))
            ->assertOk()
            ->assertViewHas('data', fn ($ledgers) => $ledgers->isNotEmpty()
                && $ledgers->every(fn (array $ledger) => $ledger['engineer']->branch_id === $other->branch_id));
    }

    public function test_project_detail_expenses_filter_by_search_and_category(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();
        $project = Project::create([
            'project_number' => 'PRJ-FILTER-001',
            'name' => 'Filter Report Project',
            'branch_id' => $branch->id,
            'client_name' => 'Filter Client',
            'contract_value' => 5000,
            'status' => 'inprogress',
        ]);

        foreach ([['EXP-FLT-FUEL', 'fuel', 'Harbour Fuel Station'], ['EXP-FLT-WAGE', 'wages', 'Site Crew']] as [$number, $category, $vendor]) {
            Expense::create([
                'expense_number' => $number,
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'user_id' => $admin->id,
                'category' => $category,
                'vendor_name' => $vendor,
                'date' => now()->toDateString(),
                'type' => 'cash',
                'subtotal' => 100,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'grand_total' => 100,
                'status' => 'approved',
            ]);
        }

        $this->actingAs($admin);
        $numbers = fn ($response) => collect($response->viewData('detail')['expense_rows']->items())->pluck('expense_number')->all();

        $searched = $this->get(route('reports.project', ['project' => $project, 'expense_search' => 'harbour']))->assertOk();
        $this->assertSame(['EXP-FLT-FUEL'], $numbers($searched));

        $wageCategory = collect($searched->viewData('detail')['category_totals'])->firstWhere('count', 1)['label'];
        $this->assertCount(2, $searched->viewData('detail')['category_totals']);

        $byCategory = $this->get(route('reports.project', ['project' => $project, 'expense_category' => $wageCategory]))->assertOk();
        $this->assertCount(1, $numbers($byCategory));
    }

    public function test_vat_return_and_each_cash_ledger_download_from_their_own_table(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        // only the super admin still has the VAT page
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());

        foreach ([['type' => 'vat'], ['type' => 'cash', 'engineer' => $engineer->id]] as $query) {
            $this->get(route('reports.index', ['type' => $query['type']]))->assertOk()
                ->assertSee([route('reports.export', $query), route('reports.pdf', $query)]);
            $this->assertStringStartsWith('%PDF', $this->get(route('reports.pdf', $query))->assertOk()->getContent());
        }

        $this->actingAs($accountant);
        $this->get(route('reports.export', ['type' => 'vat']))->assertOk()
            ->assertDownload('vat_201_return_'.now()->format('Y-m-d').'.xlsx');
        $this->get(route('reports.export', ['type' => 'cash', 'engineer' => $engineer->id]))->assertOk()
            ->assertDownload(Str::slug("{$engineer->name}_Petty Cash", '_').'_'.now()->format('Y-m-d').'.xlsx');
        $this->get(route('reports.export', ['type' => 'cash', 'engineer' => User::where('role_name', 'super_admin')->firstOrFail()->id]))->assertNotFound();

        // an engineer can't reach another user's ledger or the VAT return
        $this->actingAs($engineer)->get(route('reports.export', ['type' => 'cash', 'engineer' => $engineer->id]))->assertForbidden();
        $this->get(route('reports.pdf', ['type' => 'vat']))->assertForbidden();
    }

    public function test_project_financial_report_downloads_as_pdf(): void
    {
        $this->actingAs(User::where('role_name', 'accountant')->firstOrFail())
            ->get(route('reports.pdf', ['type' => 'profitability']))->assertOk()
            ->assertDownload('Project_Financial_Report.pdf');
    }

    public function test_vat_excel_keeps_plain_numbers_and_text(): void
    {
        $rows = app(ReportService::class)->vatReport()['tables'][0];
        $sheet = (new ReportTableExport($rows))->array();

        $this->assertSame('Box 1: Standard Rated Supplies (Tax Invoices)', $sheet[0][0]);
        $this->assertIsFloat($sheet[0][2]);
    }

    public function test_accountant_reports_display_work_flow_and_petty_cash_tabs_across_all_users(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimation = User::where('role_name', 'estimation')->firstOrFail();

        $this->actingAs($accountant)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder(['Work Flow', 'Petty Cash'])
            ->assertDontSee('Project Profitability')
            ->assertDontSee('UAE FTA VAT 201 Return');
        // the hidden reports open the Work Flow tab instead
        foreach (['profitability', 'vat'] as $hiddenType) {
            $this->get(route('reports.index', ['type' => $hiddenType]))->assertOk()->assertViewHas('reportType', 'work');
        }
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail())
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder(['Work Flow', 'Petty Cash', 'Project Profitability', 'UAE FTA VAT 201 Return']);
        $this->actingAs($accountant);

        // Petty Cash shows all petty cash holders (engineer, estimation, accountant) + summary exports
        $this->get(route('reports.index', ['type' => 'cash']))
            ->assertOk()
            ->assertSee('All Users Petty Cash')
            ->assertSee($engineer->name)
            ->assertSee($estimation->name)
            ->assertSee($accountant->name)
            ->assertSee(route('reports.export', ['type' => 'cash']), false)
            ->assertSee(route('reports.pdf', ['type' => 'cash']), false);

        $this->get(route('reports.export', ['type' => 'cash']))
            ->assertOk()
            ->assertDownload('all_users_petty_cash_'.now()->format('Y-m-d').'.xlsx');
        $this->assertStringStartsWith('%PDF', $this->get(route('reports.pdf', ['type' => 'cash']))->assertOk()->getContent());
    }

    public function test_accountant_work_flow_displays_all_six_sections_filters_and_exports(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimation = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();

        $lead = Lead::create([
            'lead_number' => 'LD-WF-1001',
            'lead_date' => now()->toDateString(),
            'company_name' => 'WorkFlow Lead Co',
            'customer_name' => 'WorkFlow Lead Co',
            'subject' => 'WorkFlow MEP Works',
            'branch_id' => $branch->id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $estimation->id,
            'status' => 'Quoted',
            'stage' => 'quoted',
        ]);

        Quotation::create([
            'quote_number' => 'QTN-WF-1001',
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $engineer->id,
            'customer_name' => 'WorkFlow Awarded Client',
            'subject' => 'Awarded Fitout Scope',
            'quote_date' => now()->toDateString(),
            'award_date' => now()->toDateString(),
            'subtotal' => 5000,
            'vat_rate' => 0.05,
            'vat_amount' => 250,
            'grand_total' => 5250,
            'status' => 'awarded',
        ]);

        $projectA = Project::create([
            'project_number' => 'PRJ-WF-A',
            'name' => 'WorkFlow Project Alpha',
            'branch_id' => $branch->id,
            'client_name' => 'Alpha Client',
            'contract_value' => 10000,
            'status' => 'inprogress',
        ]);

        $projectB = Project::create([
            'project_number' => 'PRJ-WF-B',
            'name' => 'WorkFlow Project Beta',
            'branch_id' => $branch->id,
            'client_name' => 'Beta Client',
            'contract_value' => 8000,
            'status' => 'inprogress',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-WF-1001',
            'project_id' => $projectA->id,
            'branch_id' => $branch->id,
            'created_by_id' => $accountant->id,
            'client_name' => 'Alpha Client',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'subtotal' => 4000,
            'vat_rate' => 0.05,
            'vat_amount' => 200,
            'grand_total' => 4200,
            'status' => 'partially_paid',
        ]);

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'recorded_by_id' => $accountant->id,
            'payment_reference' => 'PAY-WF-1',
            'payment_date' => now()->toDateString(),
            'amount' => 1200,
            'payment_method' => 'bank_transfer',
        ]);

        PurchaseOrder::create([
            'po_number' => 'PO-WF-1001',
            'project_id' => $projectA->id,
            'branch_id' => $branch->id,
            'vendor_name' => 'Steel Supply LLC',
            'po_date' => now()->toDateString(),
            'subtotal' => 500,
            'vat_rate' => 0.05,
            'vat_amount' => 25,
            'grand_total' => 525,
            'status' => 'approved',
            'prepared_by_id' => $accountant->id,
        ]);

        Expense::create([
            'expense_number' => 'EXP-WF-A',
            'project_id' => $projectA->id,
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'vendor_name' => 'Alpha Credit Supplier',
            'date' => now()->toDateString(),
            'type' => Expense::TYPE_CREDIT_BILL,
            'subtotal' => 1000,
            'vat_rate' => 0.05,
            'vat_amount' => 50,
            'grand_total' => 1050,
            'status' => 'approved',
        ]);

        Expense::create([
            'expense_number' => 'EXP-WF-B',
            'project_id' => $projectB->id,
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'vendor_name' => 'Beta Cash Supplier',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 200,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'grand_total' => 200,
            'status' => 'approved',
        ]);

        Expense::create([
            'expense_number' => 'EXP-WF-VOID',
            'project_id' => $projectA->id,
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'vendor_name' => 'Voided Supplier',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 999,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'grand_total' => 999,
            'status' => 'void',
        ]);

        foreach (['EXP-WF-REJ' => 'fuel', 'EXP-WF-REJ-OTHER' => 'purchase'] as $number => $category) {
            Expense::create([
                'expense_number' => $number,
                'project_id' => $projectA->id,
                'branch_id' => $branch->id,
                'user_id' => $engineer->id,
                'category' => $category,
                'vendor_name' => 'Rejected Supplier',
                'date' => now()->toDateString(),
                'type' => 'cash',
                'subtotal' => 80,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'grand_total' => 80,
                'status' => 'rejected',
                'rejection_reason' => 'Bill photo is blurred',
            ]);
        }

        Transfer::create([
            'transfer_number' => 'TRF-WF-PENDING',
            'from_user_id' => $accountant->id,
            'to_user_id' => $engineer->id,
            'branch_id' => $branch->id,
            'amount' => 750,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($accountant);

        $this->get(route('reports.index', ['type' => 'work']))
            ->assertOk()
            ->assertSee('VAT Report')
            ->assertSee('Awarded Quotations')
            ->assertSee('QTN-WF-1001')
            ->assertSee('Payments — To Receive')
            ->assertSee('INV-WF-1001')
            ->assertSee('PO-WF-1001')
            ->assertSee('Lead Report')
            ->assertSee('LD-WF-1001')
            ->assertSee('Project Expense Report')
            ->assertSee('EXP-WF-A')
            ->assertSee('EXP-WF-B')
            ->assertDontSee('EXP-WF-VOID')
            ->assertSee('Transfers Pending')
            ->assertSee('TRF-WF-PENDING')
            ->assertSeeInOrder(['Rejected Expenses - Pending to Resubmit', 'EXP-WF-REJ', 'Bill photo is blurred']);

        // Rejected Expenses: found by the submitter's name, narrowed by category
        $this->get(route('reports.index', ['type' => 'work', 'rejected_search' => $engineer->name, 'rejected_category' => 'fuel', 'rejected_sort' => 'submitted_by-asc']))
            ->assertOk()
            ->assertViewHas('rejectedExpenses', fn ($rows) => $rows->contains('expense_number', 'EXP-WF-REJ')
                && ! $rows->contains('expense_number', 'EXP-WF-REJ-OTHER')
                && $rows->every(fn (Expense $expense) => $expense->status === 'rejected'));

        // Individual project filter on Project Expense Report
        $this->get(route('reports.index', ['type' => 'work', 'exp_project_id' => $projectA->id]))
            ->assertOk()
            ->assertSee('EXP-WF-A')
            ->assertDontSee('EXP-WF-B')
            ->assertDontSee('EXP-WF-VOID');

        // JSON response for mobile Accountant Work Flow
        $this->getJson(route('reports.index', ['type' => 'work', 'exp_project_id' => $projectA->id]))
            ->assertOk()
            ->assertJsonPath('report_type', 'work')
            ->assertJsonPath('data.project_expenses.totals.grand_total', 1050)
            ->assertJsonStructure([
                'success',
                'report_type',
                'data' => [
                    'vat',
                    'awarded_quotations',
                    'payments' => ['summary', 'rows'],
                    'leads',
                    'project_expenses' => ['totals', 'items'],
                    'pending_transfers',
                    'rejected_expenses',
                ],
            ]);

        // Exports (whole Work Flow + individual table slugs)
        $this->get(route('reports.export', ['type' => 'work']))
            ->assertOk()
            ->assertDownload('accountant_work_flow_'.now()->format('Y-m-d').'.xlsx');
        $this->assertStringStartsWith('%PDF', $this->get(route('reports.pdf', ['type' => 'work']))->assertOk()->getContent());

        foreach (['vat-201-return', 'awarded-quotations', 'payment-details', 'lead-report', 'project-expense-report', 'transfers-pending', 'rejected-expenses'] as $tableSlug) {
            $this->get(route('reports.export', ['type' => 'work', 'table' => $tableSlug]))->assertOk();
            $this->assertStringStartsWith('%PDF', $this->get(route('reports.pdf', ['type' => 'work', 'table' => $tableSlug]))->assertOk()->getContent());
        }
    }
}
