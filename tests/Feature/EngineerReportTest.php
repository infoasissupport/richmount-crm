<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertViewHas('counts', fn (array $counts) => $counts['pending_quote'] >= 1
                && $counts['leads'] === Lead::where('assigned_engineer_id', $this->engineer->id)->count());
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
        $this->expense($this->engineer, 'EXP-SPEND-REJECTED', 'rejected', 'cash', $project, 999);
        $this->expense($this->otherEngineer, 'EXP-SPEND-OTHER', 'approved', 'cash', $project, 444);

        $response = $this->actingAs($this->engineer)->get(route('reports.index', ['type' => 'spend']))
            ->assertOk()
            ->assertSee('EXP-SPEND-CASH')
            ->assertSee('EXP-SPEND-CARD')
            ->assertDontSee('EXP-SPEND-REJECTED')
            ->assertDontSee('EXP-SPEND-OTHER');

        $projectRow = $response->viewData('spend')['projects']->firstWhere('project_number', 'PRJ-SPEND-001');
        $this->assertSame(['cash' => 200.0, 'card' => 300.0, 'total' => 500.0, 'count' => 2], [
            'cash' => $projectRow['cash'],
            'card' => $projectRow['card'],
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
}
