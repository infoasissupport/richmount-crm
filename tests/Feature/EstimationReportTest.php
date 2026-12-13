<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimationReportTest extends TestCase
{
    use RefreshDatabase;

    private User $estimator;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->estimator = User::where('role_name', 'estimation')->firstOrFail();
        $this->branch = Branch::firstOrFail();
    }

    private function makeLead(string $company, ?int $engineerId = null): Lead
    {
        return Lead::create([
            'lead_number' => Lead::nextLeadNumber(),
            'lead_date' => now()->toDateString(),
            'company_name' => $company,
            'subject' => "{$company} works",
            'branch_id' => $this->branch->id,
            'assigned_engineer_id' => $engineerId,
            'created_by_id' => $this->estimator->id,
            'source' => 'Website',
            'status' => 'New',
            'stage' => 'new',
        ]);
    }

    private function quote(Lead $lead, string $status): Quotation
    {
        return Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber(),
            'lead_id' => $lead->id,
            'branch_id' => $this->branch->id,
            'prepared_by_id' => $this->estimator->id,
            'status' => $status,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'subtotal' => 1000,
            'vat_amount' => 50,
            'grand_total' => 1050,
        ]);
    }

    public function test_figures_filter_the_lead_list_by_assignment_and_current_quote_status(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $unassigned = $this->makeLead('Zeta Unassigned Co');
        $sent = $this->makeLead('Zeta Sent Co', $engineer->id);
        $this->quote($sent, 'sent');
        $awarded = $this->makeLead('Zeta Awarded Co', $engineer->id);
        $this->quote($awarded, 'awarded');
        $revised = $this->makeLead('Zeta Revised Co', $engineer->id);
        $this->quote($revised, 'sent');
        $this->travel(1)->minutes();
        $this->quote($revised, 'draft');

        $this->actingAs($this->estimator);

        $this->get(route('reports.index', ['view' => 'open']))->assertOk()
            ->assertSee('Zeta Unassigned Co')->assertDontSee('Zeta Sent Co')
            ->assertSeeInOrder(['Estimation User', 'Zeta Unassigned Co', $this->estimator->name]);

        $this->get(route('reports.index', ['view' => 'sent']))->assertOk()
            ->assertSee('Zeta Sent Co')->assertDontSee('Zeta Awarded Co')->assertDontSee('Zeta Revised Co');

        $this->get(route('reports.index', ['view' => 'awarded']))->assertOk()
            ->assertSee('Zeta Awarded Co')->assertDontSee('Zeta Sent Co');

        // the revised lead's current quotation is the newer draft, so it is still pending to send
        $this->get(route('reports.index', ['view' => 'pending']))->assertOk()
            ->assertSee('Zeta Revised Co')->assertDontSee('Zeta Sent Co');

        $this->get(route('reports.index'))->assertOk()
            ->assertViewHas('counts', fn (array $counts) => $counts['all'] === Lead::count()
                && $counts['open'] >= 1 && $counts['sent'] >= 1 && $counts['awarded'] >= 1 && $counts['pending'] >= 1);
    }

    public function test_estimation_report_shows_no_project_financials_or_vat(): void
    {
        $this->actingAs($this->estimator);

        foreach (['profitability', 'vat'] as $type) {
            $this->get(route('reports.index', ['type' => $type]))->assertOk()
                ->assertViewIs('reports.estimation')
                ->assertDontSee('Net Profit')
                ->assertDontSee('VAT 201');
        }

        $project = Project::create([
            'project_number' => 'PRJ-EST-001',
            'name' => 'Estimation Hidden Project',
            'branch_id' => $this->branch->id,
            'client_name' => 'Hidden Client',
            'contract_value' => 5000,
            'status' => 'open',
        ]);

        $this->get(route('reports.project', $project))->assertForbidden();
        $this->get(route('reports.export', ['type' => 'profitability']))->assertForbidden();
        $this->get(route('reports.pdf'))->assertForbidden();
    }

    public function test_petty_cash_shows_only_the_estimators_own_cash(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();

        Transfer::create([
            'transfer_number' => 'TRF-EST-OWN',
            'from_user_id' => $superAdmin->id,
            'to_user_id' => $this->estimator->id,
            'branch_id' => $this->branch->id,
            'amount' => 750,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => 'approved',
        ]);
        Transfer::create([
            'transfer_number' => 'TRF-EST-OTHER',
            'from_user_id' => $superAdmin->id,
            'to_user_id' => $engineer->id,
            'branch_id' => $this->branch->id,
            'amount' => 999,
            'payment_method' => 'cash',
            'date' => now()->toDateString(),
            'status' => 'approved',
        ]);

        $this->actingAs($this->estimator)->get(route('reports.index', ['type' => 'cash']))
            ->assertOk()
            ->assertSee('TRF-EST-OWN')
            ->assertSee("Cash transferred from {$superAdmin->name}")
            ->assertDontSee('TRF-EST-OTHER')
            ->assertDontSee($engineer->email);
    }

    public function test_other_roles_still_get_the_financial_reports(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();

        $this->actingAs($accountant)->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.index');
    }
}
