<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_authenticated_user_can_view_dashboard(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/');
        $response->assertOk();
        $response->assertViewHas(['kpis', 'pipeline', 'recentLeads', 'branches']);
        $response->assertSee('Lead Pipeline');
        $response->assertSee('Recent Leads');
    }

    public function test_engineer_dashboard_shows_role_tailored_kpis(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $response = $this->get('/');
        $response->assertOk();

        /** @var array $kpis */
        $kpis = $response->viewData('kpis');
        $keys = array_column($kpis, 'key');

        $this->assertSame(['my_leads', 'my_quotes', 'my_projects', 'transfers_pending', 'expenses_rejected'], $keys);

        // no money figures on the engineer dashboard: cash in hand lives on the Expenses page
        foreach ($kpis as $kpi) {
            $this->assertStringNotContainsString('AED', $kpi['value']);
        }
    }

    public function test_engineer_dashboard_counts_only_their_own_pending_transfers_and_rejected_expenses(): void
    {
        $engineer = User::where('email', 'ali.khan@richmount.ae')->firstOrFail();
        $otherEngineer = User::where('role_name', 'engineer')->whereKeyNot($engineer->id)->firstOrFail();
        $kpiValue = fn (string $key) => collect($this->actingAs($engineer)->get('/')->viewData('kpis'))->firstWhere('key', $key)['value'];

        $pendingBefore = (int) $kpiValue('transfers_pending');
        $rejectedBefore = (int) $kpiValue('expenses_rejected');

        $transfer = fn (User $from, User $to, string $status, string $number) => Transfer::create([
            'transfer_number' => $number,
            'from_user_id' => $from->id,
            'to_user_id' => $to->id,
            'branch_id' => $from->branch_id,
            'amount' => 100,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => $status,
        ]);
        $transfer($engineer, $otherEngineer, 'pending', 'TRF-DASH-1');
        $transfer($otherEngineer, $engineer, Transfer::STATUS_RECEIVER_APPROVED, 'TRF-DASH-2');
        $transfer($engineer, $otherEngineer, 'approved', 'TRF-DASH-3');
        $transfer($otherEngineer, User::where('role_name', 'engineer')->whereKeyNot([$engineer->id, $otherEngineer->id])->firstOrFail(), 'pending', 'TRF-DASH-4');

        $expense = fn (User $owner, string $status, string $number) => Expense::create([
            'expense_number' => $number,
            'branch_id' => $owner->branch_id,
            'user_id' => $owner->id,
            'category' => 'purchase',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'description' => 'Dashboard count expense',
            'status' => $status,
        ]);
        $expense($engineer, 'rejected', 'EXP-DASH-1');
        $expense($engineer, 'approved', 'EXP-DASH-2');
        $expense($otherEngineer, 'rejected', 'EXP-DASH-3');

        $this->assertSame($pendingBefore + 2, (int) $kpiValue('transfers_pending'));
        $this->assertSame($rejectedBefore + 1, (int) $kpiValue('expenses_rejected'));
    }

    public function test_accountant_dashboard_shows_financial_approval_kpis(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $response = $this->get('/');
        $response->assertOk();

        /** @var array $kpis */
        $kpis = $response->viewData('kpis');
        $keys = array_column($kpis, 'key');

        $this->assertContains('awarded', $keys);
        $this->assertContains('pending_approvals', $keys);
        $this->assertContains('invoiced', $keys);

        // Pending Approvals opens the Expense Bills section on the Expenses page
        $pendingApprovals = collect($kpis)->firstWhere('key', 'pending_approvals');
        $this->assertSame(route('expenses.index').'#pendingExpensesTable', $pendingApprovals['href']);
    }

    public function test_estimation_dashboard_shows_lead_and_quotation_kpis_with_an_empty_slot(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();

        $response = $this->actingAs($estimator)->get('/');

        $response->assertOk()->assertSee('kpi-placeholder', false);
        $kpis = collect($response->viewData('kpis'))->keyBy('key');
        $this->assertSame(['active_leads', 'draft_quotes', 'total_leads', 'total_quotes', 'placeholder'], $kpis->keys()->all());
        $this->assertSame(number_format(Lead::accessibleBy($estimator)->count()), $kpis['total_leads']['value']);
        $this->assertSame(number_format(Quotation::accessibleBy($estimator)->count()), $kpis['total_quotes']['value']);

        $token = $estimator->createToken('dashboard-test-token')->plainTextToken;
        $apiKeys = array_column($this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/dashboard')->assertOk()->json('data.kpis'), 'key');
        $this->assertSame(['active_leads', 'draft_quotes', 'total_leads', 'total_quotes'], $apiKeys);
    }

    public function test_accountant_does_not_see_leads_and_only_sees_approved_and_awarded_quotations(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $response = $this->get('/');
        $response->assertOk();

        // The accountant dashboard lists only awarded (won) quotations, not leads
        $response->assertSee('Awarded &amp; Won Quotations', false);
        $response->assertDontSee('Recent Leads');

        $awardedQuotes = $response->viewData('awardedQuotations');
        $this->assertNotNull($awardedQuotes);

        foreach ($awardedQuotes as $quote) {
            $this->assertSame('awarded', $quote->status);
        }

        // Accountant cannot view /leads or any lead details page
        $this->get(route('leads.index'))->assertForbidden();

        $anyLead = Lead::first();
        if ($anyLead) {
            $this->get(route('leads.show', $anyLead))->assertForbidden();
        }

        // Accountant on quotations page only sees approved and awarded quotes
        $quotesResponse = $this->get(route('quotations.index'));
        $quotesResponse->assertOk();
        $accessibleQuotes = Quotation::accessibleBy($accountant)->get();
        foreach ($accessibleQuotes as $q) {
            $this->assertContains($q->status, ['approved', 'awarded']);
        }
    }

    public function test_dashboard_recent_leads_filters_by_search_and_status(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $lead = Lead::first();
        $this->assertNotNull($lead);

        // Test search query
        $resSearch = $this->get("/?search={$lead->customer_name}");
        $resSearch->assertOk();
        $resSearch->assertSee($lead->customer_name);

        // Test status query
        $resStatus = $this->get('/?status=won');
        $resStatus->assertOk();
    }

    public function test_engineer_recent_leads_do_not_show_edit_button(): void
    {
        $engineer = User::where('email', 'ali.khan@richmount.ae')->first();
        $this->actingAs($engineer);

        $response = $this->get('/?period=all');
        $response->assertOk();
        $response->assertSee('class="lead-row', false);
        $response->assertDontSee('class="act edit"', false);
    }

    public function test_dashboard_pipeline_structure(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/');
        $response->assertOk();

        /** @var array $pipeline */
        $pipeline = $response->viewData('pipeline');

        $this->assertArrayHasKey('new', $pipeline);
        $this->assertArrayHasKey('draft', $pipeline);
        $this->assertArrayHasKey('sent', $pipeline);
        $this->assertArrayHasKey('awarded', $pipeline);

        $this->assertEquals('New Leads', $pipeline['new']['name']);
        $this->assertEquals('Draft Quotation', $pipeline['draft']['name']);
        $this->assertEquals('Sent to Client', $pipeline['sent']['name']);
        $this->assertEquals('Awarded', $pipeline['awarded']['name']);
    }

    public function test_api_v1_dashboard_json_endpoint(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $token = $engineer->createToken('dashboard-test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/dashboard');

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'data' => [
                'kpis' => [
                    '*' => ['key', 'label', 'value', 'icon', 'note', 'href'],
                ],
                'pipeline' => [
                    'new' => ['id', 'name', 'count', 'items', 'foot_label'],
                    'draft' => ['id', 'name', 'count', 'items', 'foot_label'],
                    'sent' => ['id', 'name', 'count', 'items', 'foot_label'],
                    'awarded' => ['id', 'name', 'count', 'items', 'foot_label'],
                ],
                'recent_leads' => [
                    'data' => [
                        '*' => ['id', 'lead_number', 'customer_name', 'status'],
                    ],
                ],
            ],
        ]);
    }
}
