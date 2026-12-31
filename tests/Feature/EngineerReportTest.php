<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EngineerReportTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    private User $otherEngineer;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->engineer = User::where('email', 'ali.khan@richmount.ae')->firstOrFail();
        $this->otherEngineer = User::where('role_name', 'engineer')->whereKeyNot($this->engineer->id)->firstOrFail();
        $this->branch = Branch::firstOrFail();
    }

    private function expense(User $owner, string $number, string $status, string $type = 'cash', ?Project $project = null, float $total = 105): Expense
    {
        return Expense::create([
            'expense_number' => $number,
            'project_id' => $project?->id,
            'branch_id' => $this->branch->id,
            'user_id' => $owner->id,
            'category' => 'purchase',
            'vendor_name' => 'Report Vendor',
            'date' => now()->toDateString(),
            'type' => $type,
            'subtotal' => $total,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'grand_total' => $total,
            'description' => 'Engineer report expense',
            'status' => $status,
            'rejection_reason' => $status === 'rejected' ? 'Bill photo is blurred' : null,
        ]);
    }

    private function transfer(?User $from, User $to, string $status, string $number, float $amount = 100): Transfer
    {
        return Transfer::create([
            'transfer_number' => $number,
            'from_user_id' => $from?->id,
            'to_user_id' => $to->id,
            'branch_id' => $this->branch->id,
            'amount' => $amount,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => $status,
        ]);
    }

    public function test_my_work_lists_only_the_engineers_pending_quotes_transfers_and_rejected_expenses(): void
    {
        $unquoted = Lead::create([
            'lead_number' => Lead::nextLeadNumber(),
            'lead_date' => now()->toDateString(),
            'company_name' => 'Quoteless Client',
            'subject' => 'Quoteless works',
            'branch_id' => $this->branch->id,
            'assigned_engineer_id' => $this->engineer->id,
            'source' => 'Website',
            'status' => 'New',
            'stage' => 'new',
        ]);
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-MINE-PENDING');
        $this->transfer($this->engineer, $this->otherEngineer, 'approved', 'TRF-MINE-DONE');
        $this->transfer($this->otherEngineer, User::where('role_name', 'engineer')->whereKeyNot([$this->engineer->id, $this->otherEngineer->id])->firstOrFail(), 'pending', 'TRF-NOT-MINE');
        $this->expense($this->engineer, 'EXP-MINE-REJECTED', 'rejected');
        $this->expense($this->otherEngineer, 'EXP-OTHER-REJECTED', 'rejected');

        $this->actingAs($this->engineer)->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.engineer')
            ->assertSee($unquoted->lead_number)
            ->assertSee('TRF-MINE-PENDING')
            ->assertDontSee('TRF-MINE-DONE')
            ->assertDontSee('TRF-NOT-MINE')
            ->assertSee('EXP-MINE-REJECTED')
            ->assertSee('Bill photo is blurred')
            ->assertDontSee('EXP-OTHER-REJECTED')
            ->assertDontSee('kpi-grid', false);

        $counts = $this->getJson(route('reports.index', ['type' => 'work']))->assertOk()->json('counts');
        $this->assertGreaterThanOrEqual(1, $counts['pending_quote']);
        $this->assertSame(Lead::where('assigned_engineer_id', $this->engineer->id)->count(), $counts['leads']);
    }

    public function test_cash_book_shows_own_cash_in_and_out_only(): void
    {
        $this->transfer(null, $this->engineer, 'approved', 'TRF-FLOAT-IN', 900);
        $this->expense($this->engineer, 'EXP-CASH-OUT', 'approved', 'cash', null, 250);
        $this->transfer(null, $this->otherEngineer, 'approved', 'TRF-OTHER-FLOAT', 777);

        $this->actingAs($this->engineer)->get(route('reports.index', ['type' => 'cashbook']))
            ->assertOk()
            ->assertSee('Dr. In (AED)')
            ->assertSee('Cr. Out (AED)')
            ->assertSeeInOrder(['EXP-CASH-OUT', '250.00'])
            ->assertSeeInOrder(['TRF-FLOAT-IN', '900.00'])
            ->assertDontSee('TRF-OTHER-FLOAT');
    }

    public function test_spend_totals_cash_and_card_per_project_without_rejected_bills(): void
    {
        $project = Project::create([
            'project_number' => 'PRJ-SPEND-001',
            'name' => 'Spend Report Project',
            'branch_id' => $this->branch->id,
            'client_name' => 'Spend Client',
            'contract_value' => 10000,
            'status' => 'open',
        ]);
        $this->expense($this->engineer, 'EXP-SPEND-CASH', 'approved', 'cash', $project, 200);
        $this->expense($this->engineer, 'EXP-SPEND-CARD', 'pending', 'card', $project, 300);
        $this->expense($this->engineer, 'EXP-SPEND-CREDIT', 'approved', 'credit_bill', $project, 150);
        $this->expense($this->engineer, 'EXP-SPEND-REJECTED', 'rejected', 'cash', $project, 999);
        $this->expense($this->otherEngineer, 'EXP-SPEND-OTHER', 'approved', 'cash', $project, 444);

        $response = $this->actingAs($this->engineer)->get(route('reports.index', ['type' => 'spend']))
            ->assertOk()
            ->assertSee('EXP-SPEND-CASH')
            ->assertSee('EXP-SPEND-CARD')
            ->assertDontSee('EXP-SPEND-REJECTED')
            ->assertDontSee('EXP-SPEND-OTHER');

        $projectRow = $response->viewData('spend')['projects']->firstWhere('project_number', 'PRJ-SPEND-001');
        $this->assertSame(['cash' => 200.0, 'card' => 300.0, 'credit' => 150.0, 'total' => 650.0, 'count' => 3], [
            'cash' => $projectRow['cash'],
            'card' => $projectRow['card'],
            'credit' => $projectRow['credit'],
            'total' => $projectRow['total'],
            'count' => $projectRow['count'],
        ]);
    }

    public function test_engineer_report_shows_no_company_financials(): void
    {
        $this->actingAs($this->engineer);

        foreach (['profitability', 'vat', 'cash'] as $type) {
            $this->get(route('reports.index', ['type' => $type]))->assertOk()
                ->assertViewIs('reports.engineer')
                ->assertDontSee('Net Profit')
                ->assertDontSee('VAT 201')
                ->assertDontSee($this->otherEngineer->email);
        }

        $project = Project::firstOrFail();
        $this->get(route('reports.project', $project))->assertForbidden();
        $this->get(route('reports.export', ['type' => 'profitability']))->assertForbidden();
        $this->get(route('reports.pdf'))->assertForbidden();
    }

    public function test_my_work_tables_filter_by_search_and_status(): void
    {
        foreach (['Alpha Towers' => 'New', 'Beta Mall' => 'Contacted'] as $company => $status) {
            Lead::create([
                'lead_number' => Lead::nextLeadNumber(),
                'lead_date' => now()->toDateString(),
                'company_name' => $company,
                'subject' => $company.' fit-out',
                'branch_id' => $this->branch->id,
                'assigned_engineer_id' => $this->engineer->id,
                'source' => 'Website',
                'status' => $status,
                'stage' => 'new',
            ]);
        }
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-FIND-ME');
        $this->transfer($this->engineer, $this->otherEngineer, Transfer::STATUS_RECEIVER_APPROVED, 'TRF-VERIFYING');
        $this->expense($this->engineer, 'EXP-REJ-PURCHASE', 'rejected');
        $this->expense($this->engineer, 'EXP-REJ-FUEL', 'rejected')->update(['category' => 'fuel']);

        $this->actingAs($this->engineer)->get(route('reports.index', [
            'quote_search' => 'Alpha',
            'transfer_status' => Transfer::STATUS_RECEIVER_APPROVED,
            'rejected_category' => 'fuel',
        ]))
            ->assertOk()
            ->assertSee('Alpha Towers fit-out')
            ->assertDontSee('Beta Mall fit-out')
            ->assertSee('TRF-VERIFYING')
            ->assertDontSee('TRF-FIND-ME')
            ->assertSee('EXP-REJ-FUEL')
            ->assertDontSee('EXP-REJ-PURCHASE');

        $this->get(route('reports.index', ['quote_status' => 'Contacted', 'transfer_search' => 'FIND-ME', 'rejected_search' => 'REJ-PURCHASE']))
            ->assertOk()
            ->assertSee('Beta Mall fit-out')
            ->assertDontSee('Alpha Towers fit-out')
            ->assertSee('TRF-FIND-ME')
            ->assertDontSee('TRF-VERIFYING')
            ->assertSee('EXP-REJ-PURCHASE')
            ->assertDontSee('EXP-REJ-FUEL');
    }

    public function test_work_flow_lists_rejected_transfers_the_user_has_to_resubmit(): void
    {
        $before = $this->actingAs($this->engineer)->getJson(route('reports.index', ['type' => 'work']))->json('counts.transfers_pending');
        $this->transfer($this->engineer, $this->otherEngineer, 'rejected', 'TRF-TO-RESUBMIT');
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-WAITING');
        $this->transfer($this->otherEngineer, $this->engineer, 'rejected', 'TRF-SENDER-RESUBMITS');
        $this->transfer($this->otherEngineer, User::where('role_name', 'estimation')->firstOrFail(), 'rejected', 'TRF-NOT-MINE');

        $this->get(route('reports.index'))->assertOk()
            ->assertSee(['TRF-TO-RESUBMIT', 'TRF-WAITING', 'Pending to Resubmit</a>', 'TRF-SENDER-RESUBMITS', 'Waiting for Sender to Resubmit</a>'], false)
            ->assertDontSee('TRF-NOT-MINE');
        $this->get(route('reports.index', ['transfer_status' => 'rejected']))->assertOk()
            ->assertSee('TRF-TO-RESUBMIT')
            ->assertDontSee('TRF-WAITING');
        $this->assertSame($before + 3, $this->getJson(route('reports.index', ['type' => 'work']))->json('counts.transfers_pending'));

        $rows = $this->workbook($this->get(route('reports.export', ['type' => 'work', 'table' => 'transfers-pending', 'transfer_status' => 'rejected']))->assertOk())
            ->getActiveSheet()->toArray();
        $this->assertContains('TRF-TO-RESUBMIT', array_column($rows, 1));
        $this->assertContains('Rejected - Pending to Resubmit', array_column($rows, 6));
    }

    public function test_recorded_bills_filter_by_search_and_status(): void
    {
        $this->expense($this->engineer, 'EXP-BILL-APPROVED', 'approved');
        $this->expense($this->engineer, 'EXP-BILL-PENDING', 'pending');

        $this->actingAs($this->engineer)->get(route('reports.index', ['type' => 'spend', 'bill_status' => 'pending']))
            ->assertOk()
            ->assertSee('EXP-BILL-PENDING')
            ->assertDontSee('EXP-BILL-APPROVED');

        $this->get(route('reports.index', ['type' => 'spend', 'bill_search' => 'BILL-APPROVED']))
            ->assertOk()
            ->assertSee('EXP-BILL-APPROVED')
            ->assertDontSee('EXP-BILL-PENDING');
    }

    public function test_spend_by_project_filters_by_search_and_payment_and_pages(): void
    {
        foreach (range(1, 12) as $index) {
            $project = Project::create([
                'project_number' => sprintf('PRJ-SBP-%02d', $index),
                'name' => 'Spend Page Project '.$index,
                'branch_id' => $this->branch->id,
                'client_name' => $index === 1 ? 'Unique Harbour Client' : 'Spend Page Client',
                'contract_value' => 1000,
                'status' => 'open',
            ]);
            $this->expense($this->engineer, sprintf('EXP-SBP-%02d', $index), 'approved', $index === 2 ? 'card' : 'cash', $project, 100 + $index);
        }

        $this->actingAs($this->engineer);

        $allProjects = $this->get(route('reports.index', ['type' => 'spend']))->assertOk()->viewData('spend')['projects']->count();

        $this->get(route('reports.index', ['type' => 'spend', 'project_search' => 'PRJ-SBP']))
            ->assertOk()
            ->assertViewHas('spendProjects', fn ($rows) => $rows->total() === 12 && $rows->count() === 10 && $rows->lastPage() === 2)
            ->assertViewHas('spend', fn ($spend) => $spend['projects']->count() === $allProjects);

        $this->get(route('reports.index', ['type' => 'spend', 'project_search' => 'harbour']))
            ->assertViewHas('spendProjects', fn ($rows) => $rows->pluck('project_number')->all() === ['PRJ-SBP-01']);

        $this->get(route('reports.index', ['type' => 'spend', 'project_search' => 'PRJ-SBP', 'project_paid_by' => 'card']))
            ->assertViewHas('spendProjects', fn ($rows) => $rows->pluck('project_number')->all() === ['PRJ-SBP-02']);
    }

    private function workbook(TestResponse $response): Spreadsheet
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname());
    }

    public function test_work_flow_excel_has_a_sheet_per_table_with_the_page_filters_and_only_own_records(): void
    {
        foreach (range(1, 12) as $index) {
            $this->expense($this->engineer, sprintf('EXP-XL-%02d', $index), 'rejected');
        }
        $this->expense($this->engineer, 'EXP-SKIP-ME', 'rejected');
        $this->expense($this->otherEngineer, 'EXP-XL-OTHER', 'rejected');
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-XL-MINE', 321);

        $workbook = $this->workbook($this->actingAs($this->engineer)
            ->get(route('reports.export', ['type' => 'work', 'rejected_search' => 'EXP-XL']))
            ->assertOk()
            ->assertDownload('work_flow_'.now()->format('Y-m-d').'.xlsx'));

        $this->assertSame(['Leads Pending to Quote', 'Transfers Pending', 'Rejected Expenses'], $workbook->getSheetNames());
        $rejected = array_column(array_slice($workbook->getSheetByName('Rejected Expenses')->toArray(), 1), 1);
        $this->assertCount(12, $rejected); // more than one 10-row page
        $this->assertNotContains('EXP-SKIP-ME', $rejected);
        $this->assertNotContains('EXP-XL-OTHER', $rejected);
        $this->assertContains('TRF-XL-MINE', array_column($workbook->getSheetByName('Transfers Pending')->toArray(), 1));
    }

    public function test_petty_cash_and_spend_excel_have_only_the_engineers_own_money(): void
    {
        $this->expense($this->engineer, 'EXP-OWN-CASH', 'approved', 'cash', null, 250);
        $this->expense($this->engineer, 'EXP-OWN-CARD', 'pending', 'card', null, 300);
        $this->expense($this->otherEngineer, 'EXP-NOT-OWN', 'approved', 'cash', null, 444);
        $this->actingAs($this->engineer);

        $cash = array_column($this->workbook($this->get(route('reports.export', ['type' => 'cashbook']))->assertOk())->getActiveSheet()->toArray(), 2);
        $this->assertContains('EXP-OWN-CASH', $cash);
        $this->assertNotContains('EXP-NOT-OWN', $cash);

        $spend = $this->workbook($this->get(route('reports.export', ['type' => 'spend', 'bill_status' => 'pending']))->assertOk());
        $this->assertSame(['Spend by Project', 'Recorded Bills'], $spend->getSheetNames());
        $bills = array_column($spend->getSheetByName('Recorded Bills')->toArray(), 1);
        $this->assertContains('EXP-OWN-CARD', $bills);
        $this->assertNotContains('EXP-OWN-CASH', $bills);
        $this->assertNotContains('EXP-NOT-OWN', $bills);
    }

    public function test_every_tab_downloads_as_pdf_and_uses_the_new_names(): void
    {
        $this->actingAs($this->engineer);

        foreach (['work', 'cashbook', 'spend'] as $type) {
            $response = $this->get(route('reports.pdf', ['type' => $type]))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());

            $this->get(route('reports.index', ['type' => $type]))->assertOk()
                ->assertSeeInOrder(['Work Flow', 'My Petty Cash', 'Spend by Project'])
                ->assertDontSee('Cash Book')
                ->assertDontSee('My Work');
        }
    }

    public function test_page_export_links_keep_the_filters(): void
    {
        $bills = ['bill_status' => 'pending', 'type' => 'spend', 'table' => 'recorded-bills'];
        $projects = ['type' => 'spend', 'table' => 'spend-by-project'];

        $this->actingAs($this->engineer)->get(route('reports.index', ['type' => 'spend', 'bill_status' => 'pending']))->assertOk()
            ->assertSee([route('reports.export', $bills), route('reports.pdf', $bills), route('reports.export', $projects), route('reports.pdf', $projects)]);
    }

    public function test_each_table_downloads_on_its_own(): void
    {
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-ONE-TABLE', 321);
        $tables = [
            'work' => ['leads-pending-to-quote' => 'Leads Pending to Quote', 'transfers-pending' => 'Transfers Pending', 'rejected-expenses' => 'Rejected Expenses'],
            'spend' => ['spend-by-project' => 'Spend by Project', 'recorded-bills' => 'Recorded Bills'],
        ];
        $this->actingAs($this->engineer);

        foreach ($tables as $type => $names) {
            $page = $this->get(route('reports.index', ['type' => $type]))->assertOk();
            foreach ($names as $key => $name) {
                $query = ['type' => $type, 'table' => $key];
                $page->assertSee([route('reports.export', $query), route('reports.pdf', $query)]);

                $workbook = $this->workbook($this->get(route('reports.export', $query))->assertOk()
                    ->assertDownload(str_replace('-', '_', $key).'_'.now()->format('Y-m-d').'.xlsx'));
                $this->assertSame([$name], $workbook->getSheetNames());
                if ($key === 'transfers-pending') {
                    $this->assertContains('TRF-ONE-TABLE', array_column($workbook->getActiveSheet()->toArray(), 1));
                }
                $this->assertStringStartsWith('%PDF', $this->get(route('reports.pdf', $query))->assertOk()->getContent());
            }
        }

        $this->get(route('reports.export', ['type' => 'work', 'table' => 'no-such-table']))->assertNotFound();
    }

    public function test_site_in_charge_gets_only_own_work_flow_and_petty_cash(): void
    {
        $role = Role::create(['name' => 'site_in_charge', 'guard_name' => 'web']);
        $role->syncPermissions(['dashboard.view', 'projects.view', 'expenses.view', 'expenses.create', 'transfers.view', 'transfers.create', 'reports.view', 'reports.export']);
        $user = User::factory()->create(['role_name' => 'site_in_charge', 'branch_id' => $this->branch->id]);
        $user->syncRoles(['site_in_charge']);
        $this->expense($user, 'EXP-SITE-REJ', 'rejected');
        $this->expense($user, 'EXP-SITE-OK', 'approved');
        $this->expense($this->otherEngineer, 'EXP-OTHER-REJ', 'rejected');
        $this->transfer($user, $this->otherEngineer, 'pending', 'TRF-SITE-PEND');
        $this->transfer($this->engineer, $this->otherEngineer, 'pending', 'TRF-OTHER-PEND');
        $this->actingAs($user);

        // company reports and the spend tab fall back to the user's own Work Flow
        foreach ([[], ['type' => 'work'], ['type' => 'spend'], ['type' => 'profitability'], ['type' => 'vat'], ['type' => 'cash']] as $query) {
            $this->get(route('reports.index', $query))->assertOk()
                ->assertViewIs('reports.engineer')
                ->assertViewHas('reportType', 'work')
                ->assertSeeInOrder(['Work Flow', 'My Petty Cash', 'Transfers Pending', 'TRF-SITE-PEND', 'Rejected Expenses', 'EXP-SITE-REJ'])
                ->assertDontSee('Spend by Project')
                ->assertDontSee('Leads Pending to Quote')
                ->assertDontSee('EXP-OTHER-REJ')
                ->assertDontSee('TRF-OTHER-PEND');
        }

        $this->get(route('reports.index', ['type' => 'cashbook']))->assertOk()
            ->assertViewHas('reportType', 'cashbook')
            ->assertSee($user->name.'_Petty Cash')
            ->assertSee('EXP-SITE-OK');

        $workbook = $this->workbook($this->get(route('reports.export', ['type' => 'work']))->assertOk());
        $this->assertSame(['Transfers Pending', 'Rejected Expenses'], $workbook->getSheetNames());
        $this->get(route('reports.pdf', ['type' => 'cashbook']))->assertOk();
        foreach (['reports.export', 'reports.pdf'] as $download) {
            foreach (['spend', 'profitability', 'vat', 'cash'] as $type) {
                $this->get(route($download, ['type' => $type]))->assertForbidden();
            }
        }
        $this->get(route('reports.project', Project::firstOrFail()))->assertForbidden();
    }
}
