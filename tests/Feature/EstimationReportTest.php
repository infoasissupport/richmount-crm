<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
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

        // checked on the lead table itself: other tables on the tab can list the same leads
        $lists = fn (string $wanted, array $hidden) => fn ($leads) => $leads->contains('company_name', $wanted)
            && $leads->whereIn('company_name', $hidden)->isEmpty();
        $this->actingAs($this->estimator);

        $this->get(route('reports.index', ['view' => 'open']))->assertOk()
            ->assertViewHas('leads', $lists('Zeta Unassigned Co', ['Zeta Sent Co']))
            ->assertSeeInOrder(['Estimation User', 'Zeta Unassigned Co', $this->estimator->name]);

        $this->get(route('reports.index', ['view' => 'sent']))->assertOk()
            ->assertViewHas('leads', $lists('Zeta Sent Co', ['Zeta Awarded Co', 'Zeta Revised Co']));

        $this->get(route('reports.index', ['view' => 'awarded']))->assertOk()
            ->assertViewHas('leads', $lists('Zeta Awarded Co', ['Zeta Sent Co']));

        // the revised lead's current quotation is the newer draft, so it is still pending to send
        $this->get(route('reports.index', ['view' => 'pending']))->assertOk()
            ->assertViewHas('leads', $lists('Zeta Revised Co', ['Zeta Sent Co']));

        // old links to the removed Leads & Quotations tab open the Work Flow tab
        $this->get(route('reports.index', ['type' => 'leads']))->assertOk()
            ->assertViewHas('reportType', 'work')
            ->assertDontSee('kpi-grid', false);

        $counts = $this->getJson(route('reports.index'))->assertOk()->json('counts');
        $this->assertSame(Lead::count(), $counts['all']);
        $this->assertGreaterThanOrEqual(1, min($counts));
    }

    public function test_work_flow_is_the_first_tab_with_branch_leads_and_only_own_transfers_and_expenses(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->estimator->update(['branch_id' => $this->branch->id, 'all_branches' => false]);
        $otherBranch = Branch::where('id', '!=', $this->branch->id)->firstOrFail();

        $this->makeLead('Zeta Unquoted Co', $engineer->id);
        $this->quote($this->makeLead('Zeta Quoted Co'), 'draft');
        $this->makeLead('Zeta Closed Co')->update(['status' => 'Closed']);
        $this->makeLead('Zeta Other Branch Co')->update(['branch_id' => $otherBranch->id]);

        foreach (['OWN' => $this->estimator, 'OTHER' => $engineer] as $owner => $user) {
            Transfer::create([
                'transfer_number' => "TRF-WF-{$owner}",
                'from_user_id' => null,
                'to_user_id' => $user->id,
                'branch_id' => $this->branch->id,
                'amount' => 100,
                'payment_method' => 'cash',
                'date' => now()->toDateString(),
                'status' => 'pending',
            ]);
            Expense::create([
                'expense_number' => "EXP-WF-{$owner}",
                'branch_id' => $this->branch->id,
                'user_id' => $user->id,
                'category' => 'purchase',
                'vendor_name' => 'Zeta Vendor',
                'date' => now(),
                'type' => 'cash',
                'subtotal' => 100,
                'vat_rate' => 0.05,
                'vat_amount' => 5,
                'grand_total' => 105,
                'status' => 'rejected',
                'rejection_reason' => 'Bill not clear',
            ]);
        }

        $this->actingAs($this->estimator)->get(route('reports.index'))->assertOk()
            ->assertViewIs('reports.estimation')
            ->assertViewHas('reportType', 'work')
            ->assertSeeInOrder(['Work Flow', 'My Petty Cash', 'Detailed Lead Report', 'Leads Pending to Quote'])
            ->assertDontSee('Leads & Quotations')
            ->assertSee(['Zeta Unquoted Co', 'Zeta Quoted Co', 'TRF-WF-OWN', 'EXP-WF-OWN'])
            ->assertViewHas('pendingToQuote', fn ($leads) => $leads->contains('company_name', 'Zeta Unquoted Co')
                && $leads->whereIn('company_name', ['Zeta Quoted Co', 'Zeta Closed Co'])->isEmpty())
            ->assertDontSee(['Zeta Other Branch Co', 'TRF-WF-OTHER', 'EXP-WF-OTHER']);

        $this->getJson(route('reports.index', ['type' => 'work']))->assertOk()
            ->assertJsonPath('counts.leads', Lead::where('branch_id', $this->branch->id)->count())
            ->assertJsonPath('counts.quotes', Quotation::where('branch_id', $this->branch->id)->count());

        $this->get(route('reports.index', ['type' => 'work', 'quote_search' => 'no such lead']))->assertOk()
            ->assertViewHas('pendingToQuote', fn ($leads) => $leads->isEmpty())
            ->assertSee('No leads match your search.');

        $workbook = IOFactory::load($this->get(route('reports.export', ['type' => 'work']))->assertOk()->baseResponse->getFile()->getPathname());
        $clients = array_column($workbook->getSheet(0)->toArray(), 3);
        $this->assertContains('Zeta Unquoted Co', $clients);
        $this->assertNotContains('Zeta Other Branch Co', $clients);

        // the mobile app asks without a type and still gets the lead list
        $this->getJson(route('reports.index'))->assertOk()->assertJsonPath('report_type', 'leads');
    }

    public function test_work_flow_lists_rejected_transfers_sent_or_received_by_the_estimator(): void
    {
        [$engineer, $otherEngineer] = User::where('role_name', 'engineer')->take(2)->get()->all();

        foreach ([
            'TRF-EST-SENT' => [$this->estimator, $engineer],
            'TRF-EST-RECEIVED' => [$engineer, $this->estimator],
            'TRF-EST-OTHERS' => [$engineer, $otherEngineer],
        ] as $number => [$from, $to]) {
            Transfer::create([
                'transfer_number' => $number,
                'from_user_id' => $from->id,
                'to_user_id' => $to->id,
                'created_by_id' => $from->id,
                'branch_id' => $this->branch->id,
                'amount' => 100,
                'payment_method' => 'cash',
                'date' => now()->toDateString(),
                'status' => 'rejected',
            ]);
        }

        $this->actingAs($this->estimator)->get(route('reports.index', ['transfer_status' => 'rejected', 'transfer_sort' => 'number-desc']))->assertOk()
            ->assertSeeInOrder(['TRF-EST-SENT', '>Pending to Resubmit</a>', 'TRF-EST-RECEIVED', 'Waiting for Sender to Resubmit</a>'], false)
            ->assertDontSee('TRF-EST-OTHERS');
    }

    public function test_search_box_names_the_table_columns_and_finds_a_lead_by_its_quote_number(): void
    {
        $quote = $this->quote($this->makeLead('Zeta Wanted Co'), 'sent');
        $this->quote($this->makeLead('Zeta Other Co'), 'sent');
        $this->actingAs($this->estimator);

        foreach (['all' => 'lead no', 'open' => 'lead no', 'sent' => 'quote no', 'awarded' => 'quote no', 'pending' => 'quote no'] as $view => $number) {
            $this->get(route('reports.index', ['view' => $view]))->assertOk()
                ->assertSee('placeholder="Search by '.$number.', client, project..."', false);
        }

        $this->get(route('reports.index', ['view' => 'sent', 'search' => $quote->quote_number]))->assertOk()
            ->assertSee('Zeta Wanted Co')
            ->assertDontSee('Zeta Other Co');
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
            ->assertSee("{$this->estimator->name}_Petty Cash")
            ->assertSee('TRF-EST-OWN')
            ->assertSee("Cash transferred from {$superAdmin->name}")
            ->assertDontSee('TRF-EST-OTHER')
            ->assertDontSee($engineer->email);
    }

    private function sheet(TestResponse $response): Worksheet
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    public function test_leads_excel_has_every_matching_row_and_respects_the_open_figure_and_search(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            $this->quote($this->makeLead("Zeta Sent {$i}"), 'sent');
        }
        $this->makeLead('Zeta Not Quoted');
        $this->quote($this->makeLead('Other Sent'), 'sent');

        $response = $this->actingAs($this->estimator)
            ->get(route('reports.export', ['type' => 'leads', 'view' => 'sent', 'search' => 'Zeta']))
            ->assertOk()
            ->assertDownload('quotes_sent_'.now()->format('Y-m-d').'.xlsx');

        $sheet = $this->sheet($response);
        $clients = array_column(array_slice($sheet->toArray(), 1), 3);
        $this->assertCount(17, $clients); // more than one 15-row page
        $this->assertNotContains('Zeta Not Quoted', $clients);
        $this->assertNotContains('Other Sent', $clients);
        $this->assertSame('Quote Value (AED)', $sheet->getCell('K1')->getValue());
        $this->assertEquals(1050, $sheet->getCell('K2')->getValue());
        $this->assertSame(now()->format('d M Y'), $sheet->getCell('C2')->getFormattedValue());
    }

    public function test_leads_excel_writes_formula_like_names_as_text(): void
    {
        $this->makeLead('=1+1');

        $sheet = $this->sheet($this->actingAs($this->estimator)
            ->get(route('reports.export', ['type' => 'leads', 'search' => '=1+1']))->assertOk());

        $this->assertSame('=1+1', $sheet->getCell('D2')->getValue());
        $this->assertSame('s', $sheet->getCell('D2')->getDataType());
    }

    public function test_petty_cash_excel_has_only_the_estimators_own_cash(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        foreach (['TRF-XL-OWN' => $this->estimator, 'TRF-XL-OTHER' => $engineer] as $number => $receiver) {
            Transfer::create([
                'transfer_number' => $number,
                'from_user_id' => $superAdmin->id,
                'to_user_id' => $receiver->id,
                'branch_id' => $this->branch->id,
                'amount' => 750,
                'payment_method' => 'cash',
                'date' => now()->toDateString(),
                'status' => 'approved',
            ]);
        }

        $sheet = $this->sheet($this->actingAs($this->estimator)
            ->get(route('reports.export', ['type' => 'cash']))->assertOk());

        $references = array_column($sheet->toArray(), 2);
        $this->assertContains('TRF-XL-OWN', $references);
        $this->assertNotContains('TRF-XL-OTHER', $references);
        $this->assertEquals(750, $sheet->getCell('G'.(array_search('TRF-XL-OWN', $references, true) + 1))->getValue());
    }

    public function test_every_report_downloads_as_pdf_and_the_page_links_keep_the_filters(): void
    {
        $this->quote($this->makeLead('Zeta Pdf Co'), 'sent');
        $this->actingAs($this->estimator);

        foreach (['work', 'leads', 'cash'] as $type) {
            $response = $this->get(route('reports.pdf', ['type' => $type]))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $query = ['search' => 'Zeta', 'type' => 'leads', 'view' => 'sent'];
        $this->get(route('reports.index', $query))->assertOk()
            ->assertSee(route('reports.export', $query))
            ->assertSee(route('reports.pdf', $query));
    }

    public function test_project_engineers_cannot_export_the_estimation_reports(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->firstOrFail());

        $this->get(route('reports.export', ['type' => 'leads']))->assertForbidden();
        $this->get(route('reports.pdf', ['type' => 'cash']))->assertForbidden();
    }

    public function test_other_roles_still_get_the_financial_reports(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();

        $this->actingAs($accountant)->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.index');
    }
}
