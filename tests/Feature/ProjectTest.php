<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkCompletionCertificate;
use App\Models\WorkCompletionPhoto;
use App\Services\PdfService;
use Database\Seeders\VehicleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();
    }

    public function test_engineer_project_list_hides_contract_values_and_project_links(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertDontSee('<th class="num">Contract Value (AED)</th>', false)
            ->assertDontSee('class="num pj-val"', false)
            ->assertDontSee('class="pj-link"', false)
            ->assertDontSee('title="View Project"', false)
            ->assertDontSee('<th>Client PO</th>', false);

        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('<th class="num">Contract Value (AED)</th>', false)
            ->assertSee('<th>Client PO</th>', false);
    }

    public function test_project_detail_hides_financial_sections_and_timeline_from_estimation_users_only(): void
    {
        $project = Project::firstOrFail();

        $this->actingAs(User::where('role_name', 'estimation')->firstOrFail())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee($project->project_number)
            ->assertDontSee('id="projStats"', false)
            ->assertDontSee('id="projExpenses"', false)
            ->assertDontSee('id="projInvoices"', false)
            ->assertDontSee('id="projTimeline"', false);

        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail())
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('id="projStats"', false)
            ->assertSee('id="projExpenses"', false)
            ->assertSee('id="projInvoices"', false)
            ->assertSee('id="projTimeline"', false);
    }

    public function test_projects_list_hides_total_invoiced_from_estimation_users_only(): void
    {
        $this->actingAs(User::where('role_name', 'estimation')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Completed Projects')
            ->assertDontSee('Total Invoiced');

        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Total Invoiced');
    }

    public function test_engineer_downloads_the_technical_quotation_from_their_project(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $otherEngineer = User::factory()->create(['role_name' => 'engineer', 'branch_id' => $engineer->branch_id]);
        $otherEngineer->assignRole('engineer');
        $project = Project::whereNotNull('quotation_id')->firstOrFail();
        // the project was handed to this engineer; its lead and quotation belong to someone else
        $project->update(['engineer_id' => $engineer->id, 'branch_id' => $engineer->branch_id]);
        $project->quotation->update(['prepared_by_id' => $otherEngineer->id]);
        $project->quotation->lead->update(['assigned_engineer_id' => $otherEngineer->id]);
        $link = route('quotations.pdf', ['quotation' => $project->quotation, 'output' => 'tech']);

        $this->actingAs($engineer);
        $this->get(route('projects.index'))->assertOk()
            ->assertSee('Download Technical Quote')
            ->assertSee('View Technical Quote')
            ->assertSee($link)
            ->assertDontSee('Awaiting Activation')
            ->assertDontSee('Total Invoiced');
        $this->get($link)->assertOk()->assertDownload("Quotation_{$project->quotation->quote_number}_tech.pdf");
        $this->get(route('quotations.document', $project->quotation))->assertOk()->assertViewHas('mode', 'tech');

        // another engineer of the branch sees the project but gets no quotation
        $project->quotation->update(['prepared_by_id' => $engineer->id]);
        $project->quotation->lead->update(['assigned_engineer_id' => $engineer->id]);
        $this->actingAs($otherEngineer);
        $this->get(route('projects.index'))->assertOk()
            ->assertSee($project->project_number)
            ->assertDontSee($link);
        $this->get($link)->assertForbidden();
        $this->get(route('quotations.document', $project->quotation))->assertForbidden();
    }

    public function test_engineer_project_page_has_no_awaiting_project_section(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('All Projects')
            ->assertDontSee('id="activationTable"', false);

        $this->actingAs(User::where('role_name', 'estimation')->firstOrFail())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('id="activationTable"', false);
    }

    public function test_user_can_view_projects_index_and_kpis(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/projects');
        $response->assertStatus(200);
        $response->assertSee('Projects');
        $response->assertSee('Awaiting Project / PO');
        $response->assertSee('Active Projects');
        $response->assertSee('PRJ-2026-0001');
    }

    public function test_po_pending_projects_are_paginated_without_truncating_json_results(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        for ($index = 1; $index <= 16; $index++) {
            Project::create([
                'project_number' => sprintf('PRJ-PENDING-%02d', $index),
                'name' => 'Pending Project '.$index,
                'branch_id' => $branch->id,
                'client_name' => 'Pending Client '.$index,
                'contract_value' => 1000,
                'status' => 'popending',
                'created_at' => now()->subMinutes($index),
                'updated_at' => now()->subMinutes($index),
            ]);
        }

        $this->actingAs($superAdmin);

        $firstPage = $this->get(route('projects.index'));
        $firstPage->assertOk()
            ->assertSee('awaiting_po_page=2', false)
            ->assertSee('PRJ-PENDING-01')
            ->assertDontSee('PRJ-PENDING-16');

        $secondPage = $this->get(route('projects.index', ['awaiting_po_page' => 2]));
        $secondPage->assertOk()
            ->assertSee('PRJ-PENDING-16')
            ->assertDontSee('PRJ-PENDING-01');

        $this->getJson(route('projects.index'))
            ->assertOk()
            ->assertJsonCount(16, 'awaiting_po');
    }

    public function test_awaiting_table_filters_by_search_and_stage_without_changing_the_kpi(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        foreach (['Alpha Towers', 'Beta Villas'] as $index => $clientName) {
            Project::create([
                'project_number' => 'PRJ-AWAIT-'.$index,
                'name' => 'Awaiting '.$clientName,
                'branch_id' => $branch->id,
                'client_name' => $clientName,
                'contract_value' => 1000,
                'status' => 'popending',
            ]);
        }

        $this->actingAs($superAdmin);

        $unfiltered = $this->get(route('projects.index'))->assertOk();
        $awaitingKpi = $unfiltered->viewData('kpis')['awaiting_activation'];

        $this->get(route('projects.index', ['await_search' => 'Alpha']))
            ->assertOk()
            ->assertViewHas('projectsAwaitingPo', fn ($projects) => $projects->pluck('client_name')->all() === ['Alpha Towers'])
            ->assertViewHas('awardedWithoutProject', fn ($quotes) => $quotes->isEmpty())
            ->assertViewHas('kpis', fn ($kpis) => $kpis['awaiting_activation'] === $awaitingKpi);

        $this->get(route('projects.index', ['await_stage' => 'awarded']))
            ->assertOk()
            ->assertViewHas('projectsAwaitingPo', fn ($projects) => $projects->isEmpty());
    }

    public function test_awaiting_table_pages_awarded_quotations_and_po_pending_projects_as_one_list(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        Quotation::where('status', 'awarded')->whereDoesntHave('project')->update(['status' => 'sent']);
        Project::where('status', 'popending')->update(['status' => 'open']);

        $lead = Lead::firstOrFail();
        for ($index = 1; $index <= 10; $index++) {
            Quotation::create([
                'quote_number' => Quotation::nextQuoteNumber(),
                'lead_id' => $lead->id,
                'branch_id' => $branch->id,
                'prepared_by_id' => $superAdmin->id,
                'status' => 'awarded',
                'quote_date' => now()->toDateString(),
                'validity_days' => 30,
                'subtotal' => 1000,
                'vat_amount' => 50,
                'grand_total' => 1050,
            ]);
            Project::create([
                'project_number' => sprintf('PRJ-MIX-%02d', $index),
                'name' => 'Mixed Project '.$index,
                'branch_id' => $branch->id,
                'client_name' => 'Mixed Client '.$index,
                'contract_value' => 1000,
                'status' => 'popending',
            ]);
        }

        $this->actingAs($superAdmin);

        $this->get(route('projects.index'))
            ->assertOk()
            ->assertViewHas('awaitingPager', fn ($pager) => $pager->total() === 20 && $pager->lastPage() === 2)
            ->assertViewHas('awardedWithoutProject', fn ($quotes) => $quotes->count() === 10)
            ->assertViewHas('projectsAwaitingPo', fn ($projects) => $projects->count() === 5);

        $this->get(route('projects.index', ['awaiting_po_page' => 2]))
            ->assertOk()
            ->assertViewHas('awardedWithoutProject', fn ($quotes) => $quotes->isEmpty())
            ->assertViewHas('projectsAwaitingPo', fn ($projects) => $projects->count() === 5);
    }

    public function test_project_detail_transactions_paginate_independently_and_keep_full_totals(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();
        $project = Project::create([
            'project_number' => 'PRJ-DETAIL-PAGES',
            'name' => 'Paginated Detail Project',
            'branch_id' => $branch->id,
            'client_name' => 'Pagination Client',
            'contract_value' => 10000,
            'status' => 'open',
        ]);

        foreach (range(1, 11) as $index) {
            PurchaseOrder::create([
                'po_number' => sprintf('VPO-PAGE-%02d', $index),
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'vendor_name' => 'Pagination Vendor',
                'po_date' => now()->subDays($index),
                'subtotal' => 100,
                'vat_rate' => 0.05,
                'vat_amount' => 5,
                'grand_total' => 105,
                'status' => 'pending',
            ]);

            Expense::create([
                'expense_number' => sprintf('EXP-DETAIL-PAGE-%02d', $index),
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'user_id' => $superAdmin->id,
                'category' => 'purchase',
                'vendor_name' => 'Pagination Vendor',
                'date' => now()->subDays($index),
                'type' => 'cash',
                'subtotal' => 50,
                'vat_rate' => 0.05,
                'vat_amount' => 2.5,
                'grand_total' => 52.5,
                'description' => 'Pagination expense',
                'status' => 'approved',
            ]);

            Invoice::create([
                'invoice_number' => sprintf('INV-DETAIL-PAGE-%02d', $index),
                'project_id' => $project->id,
                'branch_id' => $branch->id,
                'created_by_id' => $superAdmin->id,
                'client_name' => 'Pagination Client',
                'invoice_date' => now()->subDays($index),
                'subtotal' => 100,
                'vat_rate' => 0.05,
                'vat_amount' => 5,
                'grand_total' => 105,
                'balance_due' => 105,
                'status' => 'sent',
            ]);
        }

        $this->actingAs($superAdmin);

        $response = $this->get(route('projects.show', [
            'project' => $project,
            'vendor_pos_page' => 2,
            'project_expenses_page' => 2,
            'project_invoices_page' => 2,
        ]));

        $response->assertOk();
        $response->assertViewHas('projectTotals', fn (array $totals): bool => $totals['total_invoiced'] === 1155.0
            && $totals['total_expenses'] === 577.5
            && $totals['sent_invoice_count'] === 11
        );
        $response->assertViewHas('vendorPurchaseOrders', fn ($rows) => $rows->total() === 11 && $rows->currentPage() === 2 && $rows->count() === 1);
        $response->assertViewHas('projectExpenses', fn ($rows) => $rows->total() === 11 && $rows->currentPage() === 2 && $rows->count() === 1);
        $response->assertViewHas('projectInvoices', fn ($rows) => $rows->total() === 11 && $rows->currentPage() === 2 && $rows->count() === 1);
    }

    public function test_project_expense_receipt_opens_in_its_own_window(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $project = Project::firstOrFail();
        Expense::create([
            'expense_number' => 'EXP-RECEIPT-VIEW',
            'project_id' => $project->id,
            'branch_id' => $project->branch_id,
            'user_id' => $superAdmin->id,
            'category' => 'purchase',
            'vendor_name' => 'Receipt Supplier',
            'date' => now(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'status' => 'approved',
            'receipt_file' => 'receipts/bill.pdf',
        ]);

        $this->actingAs($superAdmin)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('href="'.asset('storage/receipts/bill.pdf').'" target="_blank" rel="noopener" data-attachment-window', false)
            ->assertSee('js/attachment-window.js', false)
            ->assertDontSee('data-preview-title="Receipt', false);
    }

    public function test_accountant_can_click_a_project_expense_to_see_its_details(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $project = Project::firstOrFail();
        $project->update(['assigned_engineer_id' => $engineer->id, 'branch_id' => $engineer->branch_id]);
        Expense::create([
            'expense_number' => 'EXP-CLICK-VIEW',
            'project_id' => $project->id,
            'branch_id' => $project->branch_id,
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'vendor_name' => "O'Brien Supplier",
            'date' => now(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'status' => 'approved',
        ]);

        $this->actingAs(User::where('role_name', 'accountant')->firstOrFail())->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('title="Click to view EXP-CLICK-VIEW"', false)
            ->assertSee('id="expenseViewModal"', false);

        $this->actingAs($engineer)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('EXP-CLICK-VIEW')
            ->assertDontSee('Click to view EXP-CLICK-VIEW');
    }

    public function test_project_expenses_can_be_filtered_by_search_and_status(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $project = Project::firstOrFail();

        Expense::create([
            'expense_number' => 'EXP-FILTER-MATCH',
            'project_id' => $project->id,
            'branch_id' => $project->branch_id,
            'user_id' => $superAdmin->id,
            'category' => 'purchase',
            'vendor_name' => 'Filter Test Supplier',
            'date' => now(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'description' => 'Approved search match',
            'status' => 'approved',
        ]);
        Expense::create([
            'expense_number' => 'EXP-FILTER-OTHER',
            'project_id' => $project->id,
            'branch_id' => $project->branch_id,
            'user_id' => $superAdmin->id,
            'category' => 'purchase',
            'vendor_name' => 'Filter Test Supplier',
            'date' => now(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'description' => 'Rejected search match',
            'status' => 'rejected',
        ]);

        $this->actingAs($superAdmin);

        $response = $this->get(route('projects.show', [
            'project' => $project,
            'expense_search' => 'EXP-FILTER-MATCH',
            'expense_status' => 'approved',
        ]));

        $response->assertOk();
        $response->assertSee('EXP-FILTER-MATCH');
        $response->assertDontSee('EXP-FILTER-OTHER');
        $response->assertViewHas('projectExpenses', fn ($rows) => $rows->total() === 1);
    }

    public function test_fuel_expense_requires_an_active_vehicle(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $project = Project::where('status', 'inprogress')->firstOrFail();
        $inactiveVehicle = Vehicle::create([
            'name' => 'Retired Pickup',
            'registration_number' => 'TEST-RETIRED-01',
            'is_active' => false,
        ]);

        $this->actingAs($superAdmin);
        $payload = [
            'project_id' => $project->id,
            'category' => 'fuel',
            'type' => 'cash',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'subtotal' => 80,
            'date' => now()->toDateString(),
        ];

        $this->from(route('projects.show', $project))
            ->post(route('expenses.store'), $payload)
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHasErrors('vehicle_id');

        $this->from(route('projects.show', $project))
            ->post(route('expenses.store'), $payload + ['vehicle_id' => $inactiveVehicle->id])
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHasErrors('vehicle_id');
    }

    public function test_expense_approver_can_manage_vehicles_and_fuel_expense_saves_vehicle(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::where('status', 'inprogress')->firstOrFail();
        $this->actingAs($accountant);

        $vehicleResponse = $this->post(route('vehicles.store'), [
            'name' => 'Site Pickup 01',
            'registration_number' => 'TEST-DXB-1001',
            'ownership' => 'company',
            'make_model' => 'Toyota Hilux',
        ]);

        $vehicleResponse->assertRedirect(route('vehicles.index'));
        $vehicle = Vehicle::where('registration_number', 'TEST-DXB-1001')->firstOrFail();

        $this->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('TEST-DXB-1001 - Toyota Hilux');

        $this->from(route('projects.show', $project))
            ->post(route('expenses.store'), [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'project_id' => $project->id,
                'vehicle_id' => $vehicle->id,
                'category' => 'fuel',
                'type' => 'cash',
                'subtotal' => 80,
                'date' => now()->toDateString(),
                'description' => 'Fuel for site pickup',
            ])
            ->assertRedirect(route('projects.show', $project));

        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'vehicle_id' => $vehicle->id,
            'category' => 'fuel',
        ]);
    }

    public function test_vehicle_can_be_added_from_fuel_expense_with_registration_number_and_ownership(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant);

        $this->postJson(route('vehicles.store'), [
            'registration_number' => 'DXB AA 87910',
            'make_model' => 'RAV 4',
            'ownership' => 'non_company',
        ])->assertCreated()
            ->assertJsonPath('vehicle.registration_number', 'DXB AA 87910')
            ->assertJsonPath('vehicle.name', 'DXB AA 87910')
            ->assertJsonPath('vehicle.display_label', 'DXB AA 87910 - RAV 4');

        $this->assertDatabaseHas('vehicles', [
            'registration_number' => 'DXB AA 87910',
            'name' => 'DXB AA 87910',
            'ownership' => 'non_company',
            'is_active' => true,
        ]);
    }

    public function test_expense_form_groups_the_listed_vehicles_by_type(): void
    {
        $this->seed(VehicleSeeder::class);
        $this->seed(VehicleSeeder::class);
        $this->assertSame(18, Vehicle::count());

        $this->actingAs(User::where('role_name', 'accountant')->firstOrFail())
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSeeInOrder([
                '<optgroup label="Company Vehicles"',
                'DD 58759 - NISSAN NAVARA',
                '<optgroup label="Non Company Vehicles"',
                'AA 87910 - RAV 4',
                '</optgroup>',
            ], false)
            ->assertDontSee('<option value="">Ownership</option>', false);
    }

    public function test_vehicle_ownership_must_be_chosen_on_the_web(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant);

        $this->postJson(route('vehicles.store'), ['registration_number' => 'DXB Q 11111'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ownership');

        $this->postJson(route('vehicles.store'), ['registration_number' => 'DXB Q 11111', 'ownership' => 'rented'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ownership');

        $this->assertDatabaseMissing('vehicles', ['registration_number' => 'DXB Q 11111']);
    }

    public function test_mobile_api_vehicle_without_ownership_is_saved_as_company_vehicle(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $token = $accountant->createToken('flutter-test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/vehicles', ['registration_number' => 'DXB M 22222'])
            ->assertCreated()
            ->assertJsonPath('vehicle.display_label', 'DXB M 22222');

        $this->assertDatabaseHas('vehicles', ['registration_number' => 'DXB M 22222', 'ownership' => 'company']);

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        Sanctum::actingAs($engineer);
        $this->postJson('/api/v1/vehicles', ['registration_number' => 'DXB M 33333'])
            ->assertForbidden();
    }

    public function test_projects_status_tabs_filtering(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        // Filter by 'inprogress'
        $responseInProgress = $this->get('/projects?tab=inprogress');
        $responseInProgress->assertStatus(200);
        $responseInProgress->assertSee('PRJ-2026-0001'); // Sharjah is inprogress

        // Filter by 'popending'
        $responsePoPending = $this->get('/projects?tab=popending');
        $responsePoPending->assertStatus(200);
        $responsePoPending->assertSee('PRJ-2026-0002'); // Abu Dhabi is popending
    }

    public function test_authorized_user_can_edit_project_details_from_the_projects_list(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $project = Project::create([
            'project_number' => 'PRJ-EDIT-TEST',
            'name' => 'Original Project Name',
            'branch_id' => $branch->id,
            'engineer_id' => $engineer->id,
            'client_name' => 'Original Client',
            'client_po_number' => 'PO-KEEP-001',
            'contract_value' => 1000,
            'status' => 'open',
        ]);

        $this->actingAs($superAdmin);

        $this->get(route('projects.index'))
            ->assertOk()
            ->assertSee('aria-label="Edit project PRJ-EDIT-TEST"', false);

        $this->put(route('projects.update', $project), [
            'name' => 'Updated Project Name',
            'client_name' => 'Updated Client',
            'branch_id' => $branch->id,
            'engineer_id' => $engineer->id,
            'contract_value' => 1250.50,
            'start_date' => '2026-11-02',
            'expected_end_date' => '2026-12-15',
            'description' => 'Updated project scope.',
        ])
            ->assertRedirect(route('projects.index'))
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Updated Project Name',
            'client_name' => 'Updated Client',
            'contract_value' => 1250.50,
            'client_po_number' => 'PO-KEEP-001',
            'status' => 'open',
        ]);
    }

    public function test_can_create_project_manually(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $branch = Branch::first();

        $response = $this->post('/projects', [
            'name' => 'Dubai Marina Tower Terrace Waterproofing',
            'client_name' => 'Select Group Real Estate',
            'branch_id' => $branch->id,
            'contract_value' => 310000.00,
            'start_date' => '2026-11-01',
            'expected_end_date' => '2026-12-30',
            'client_po_number' => 'SG-PO-4091',
            'client_po_date' => '2026-10-25',
            'client_po_amount' => 310000.00,
            'description' => 'Polyurethane deck waterproofing coating system.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('projects', [
            'name' => 'Dubai Marina Tower Terrace Waterproofing',
            'client_name' => 'Select Group Real Estate',
            'client_po_number' => 'SG-PO-4091',
            'status' => 'open', // opened immediately since PO was provided
        ]);

        $created = Project::where('client_name', 'Select Group Real Estate')->first();
        $this->assertStringStartsWith('PRJ-', $created->project_number);
    }

    public function test_can_create_project_from_awarded_quotation(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        // Find awarded quotation without project
        $quote = Quotation::where('status', 'awarded')->first();
        $this->assertNotNull($quote);

        $response = $this->post(route('projects.create-from-quote', $quote));
        $response->assertRedirect();

        $this->assertDatabaseHas('projects', [
            'quotation_id' => $quote->id,
            'client_name' => $quote->lead->company_name,
        ]);
    }

    public function test_awarded_quotation_builder_renders_prefilled_create_project_modal(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'awarded')->firstOrFail();
        $quote->project?->delete();
        $quote->refresh();

        $response = $this->get(route('quotations.builder', ['id' => $quote->id]));

        $response->assertOk();
        $response->assertSee('onclick="openCreateProjectModal()"', false);
        $response->assertSee('id="createProjectModal"', false);
        $response->assertSee(route('projects.store'), false);
        $response->assertSee('name="quotation_id" value="'.$quote->id.'"', false);
        $response->assertSee('name="client_po_number"', false);
        $response->assertSee('name="project_documents[]"', false);
        $response->assertSee('id="projectAuthorizationStatus"', false);
        $response->assertSee('Purchase Order received');
        $response->assertSee('Approved by email — PO to follow');
        $response->assertSee('Not received yet (PO Pending)');
        $response->assertSee('Create Project');
    }

    public function test_project_created_from_awarded_quote_saves_po_and_project_documents(): void
    {
        Storage::fake('public');
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $quote = Quotation::where('status', 'awarded')->firstOrFail();
        $quote->project?->delete();
        $quote->refresh();
        $otherBranchId = Branch::where('id', '!=', $quote->branch_id)->value('id');
        $poFile = UploadedFile::fake()->createWithContent('purchase-order.pdf', '%PDF-1.4 purchase order');
        $projectDocument = UploadedFile::fake()->createWithContent('scope.pdf', '%PDF-1.4 project scope');

        $response = $this->post(route('projects.store'), [
            'name' => $quote->lead->subject,
            'client_name' => 'Untrusted customer name',
            'branch_id' => $otherBranchId,
            'lead_id' => Lead::where('id', '!=', $quote->lead_id)->value('id'),
            'quotation_id' => $quote->id,
            'contract_value' => 1,
            'start_date' => '2026-10-29',
            'client_po_number' => 'PO-TEST-2026',
            'client_po_date' => '2026-10-29',
            'client_po_amount' => $quote->subtotal,
            'po_file' => $poFile,
            'project_documents' => [$projectDocument],
            'description' => 'Project scope from awarded quotation.',
        ]);

        $response->assertRedirect();
        $project = Project::where('quotation_id', $quote->id)->firstOrFail();
        $this->assertSame('open', $project->status);
        $this->assertSame('PO-TEST-2026', $project->client_po_number);
        $this->assertSame($quote->lead->company_name, $project->client_name);
        $this->assertSame($quote->branch_id, $project->branch_id);
        $this->assertSame($quote->lead_id, $project->lead_id);
        $this->assertSame((float) $quote->subtotal, (float) $project->contract_value);
        $this->assertSame(2, $project->documents()->count());
        Storage::disk('public')->assertExists($project->client_po_file);
        Storage::disk('public')->assertExists($project->documents()->where('kind', 'general')->value('file_path'));
    }

    public function test_purchase_order_received_requires_po_number_date_value_and_document(): void
    {
        Storage::fake('public');
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $quote = Quotation::where('status', 'awarded')->firstOrFail();
        $quote->project?->delete();
        $base = ['name' => $quote->lead->subject, 'quotation_id' => $quote->id, 'work_authorization' => 'po_received'];

        $this->actingAs($accountant)
            ->post(route('projects.store'), $base + ['client_po_number' => '', 'client_po_date' => '', 'client_po_amount' => ''])
            ->assertSessionHasErrors(['client_po_number', 'client_po_date', 'client_po_amount', 'po_file']);
        $this->assertFalse(Project::where('quotation_id', $quote->id)->exists());

        // the builder shows the four PO fields as mandatory once "Purchase Order received" is chosen
        $this->get("/quotations/builder?id={$quote->id}")->assertOk()
            ->assertSee('name="work_authorization"', false)
            ->assertSee('data-po-field', false);

        $this->post(route('projects.store'), $base + [
            'client_po_number' => 'PO-2026-4471',
            'client_po_date' => '2026-12-17',
            'client_po_amount' => 1500,
            'po_file' => UploadedFile::fake()->createWithContent('po.pdf', '%PDF-1.4 purchase order'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('open', Project::where('quotation_id', $quote->id)->value('status'));
    }

    public function test_po_details_stay_optional_when_the_po_is_still_pending(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $quote = Quotation::where('status', 'awarded')->firstOrFail();
        $quote->project?->delete();

        $this->actingAs($accountant)->post(route('projects.store'), [
            'name' => $quote->lead->subject,
            'quotation_id' => $quote->id,
            'work_authorization' => 'email_approved',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('popending', Project::where('quotation_id', $quote->id)->value('status'));
    }

    public function test_project_cannot_be_created_from_a_non_awarded_quotation(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $quote = Quotation::where('status', 'pending')->firstOrFail();

        $response = $this->post(route('projects.store'), [
            'name' => 'Project from pending quotation',
            'client_name' => $quote->lead->company_name,
            'branch_id' => $quote->branch_id,
            'lead_id' => $quote->lead_id,
            'quotation_id' => $quote->id,
            'contract_value' => $quote->subtotal,
        ]);

        $response->assertSessionHasErrors('quotation_id');
        $this->assertDatabaseMissing('projects', ['quotation_id' => $quote->id]);
    }

    public function test_project_without_purchase_order_is_created_as_po_pending(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $quote = Quotation::where('status', 'awarded')->firstOrFail();
        $quote->project?->delete();

        $response = $this->post(route('projects.store'), [
            'name' => $quote->lead->subject,
            'client_name' => $quote->lead->company_name,
            'branch_id' => $quote->branch_id,
            'lead_id' => $quote->lead_id,
            'quotation_id' => $quote->id,
            'contract_value' => $quote->subtotal,
            'start_date' => '2026-10-29',
            'client_po_number' => '',
            'client_po_date' => '2026-10-29',
            'client_po_amount' => '',
        ]);

        $response->assertRedirect();
        $project = Project::where('quotation_id', $quote->id)->firstOrFail();
        $this->assertSame('popending', $project->status);
        $this->assertSame('0.00', $project->client_po_amount);
        $this->assertNull($project->client_po_number);
        $this->assertNull($project->client_po_date);
    }

    public function test_record_client_po_transitions_project_to_open(): void
    {
        Storage::fake('public');
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $project = Project::where('status', 'popending')->first();
        $this->assertNotNull($project);

        $response = $this->post("/projects/{$project->id}/po", [
            'client_po_number' => 'PO-ALDAR-9902',
            'client_po_date' => '2026-10-25',
            'client_po_amount' => $project->contract_value,
            'po_file' => UploadedFile::fake()->createWithContent('po-aldar.pdf', '%PDF-1.4 signed po'),
        ]);

        $response->assertRedirect();
        $fresh = $project->fresh();
        $this->assertEquals('open', $fresh->status);
        $this->assertEquals('PO-ALDAR-9902', $fresh->client_po_number);
    }

    public function test_start_work_and_put_on_hold_workflow(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::where('status', 'popending')->first();
        $project->update(['status' => 'open', 'client_po_number' => 'PO-TEST-1']);

        // 1. Start Work
        $startResponse = $this->post("/projects/{$project->id}/start-work");
        $startResponse->assertRedirect();
        $this->assertEquals('inprogress', $project->fresh()->status);

        // 2. Put On Hold
        $holdResponse = $this->post("/projects/{$project->id}/put-on-hold", [
            'reason' => 'Site access delayed by main contractor.',
        ]);
        $holdResponse->assertRedirect();
        $this->assertEquals('onhold', $project->fresh()->status);
        $this->assertEquals('Site access delayed by main contractor.', $project->fresh()->hold_reason);

        // 3. Resume Work
        $resumeResponse = $this->post("/projects/{$project->id}/resume-work");
        $resumeResponse->assertRedirect();
        $this->assertEquals('inprogress', $project->fresh()->status);
    }

    public function test_complete_work_issues_wcc_certificate(): void
    {
        Storage::fake('public');
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::where('status', 'inprogress')->first();
        $handoverDocument = UploadedFile::fake()->createWithContent('handover.pdf', '%PDF-1.4 handover report');

        $response = $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-10-26',
            'work_description' => 'Complete waterproofing works executed according to consultant specifications.',
            'retention_pct' => 10.0,
            'retention_amount' => 19950.00,
            'client_representative_name' => 'Eng. Omar Al Qasimi',
            'client_representative_title' => 'Project Director',
            'project_documents' => [$handoverDocument],
        ]);

        $response->assertRedirect();
        $fresh = $project->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertEquals(100, $fresh->progress_pct);
        $this->assertNotNull($fresh->latestWorkCompletionCertificate);
        $this->assertEquals('Eng. Omar Al Qasimi', $fresh->latestWorkCompletionCertificate->client_representative_name);
        $completionDocument = $project->documents()->where('kind', 'completion')->firstOrFail();
        Storage::disk('public')->assertExists($completionDocument->file_path);
    }

    public function test_vendor_purchase_order_creation_and_pdf_download(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::first();

        // 1. Create vendor purchase order
        $response = $this->post("/projects/{$project->id}/purchase-orders", [
            'create_vendor' => 1,
            'vendor_name' => 'Jotun Paints UAE LLC',
            'vendor_trn' => '100123456789001',
            'po_date' => '2026-10-24',
            'delivery_date' => '2026-10-28',
            'vat_rate' => 0.05,
            'items' => [
                [
                    'description' => 'Jotashield Extreme Exterior Paint (20L Drum)',
                    'quantity' => 40,
                    'unit' => 'drums',
                    'unit_price' => 320.00,
                ],
            ],
        ]);

        $response->assertRedirect();
        $po = PurchaseOrder::where('vendor_name', 'Jotun Paints UAE LLC')->first();
        $this->assertNotNull($po);
        $this->assertEquals(12800.00, (float) $po->subtotal);
        $this->assertEquals(640.00, (float) $po->vat_amount);
        $this->assertEquals(13440.00, (float) $po->grand_total);

        // 2. Download Vendor PO PDF
        $pdfResponse = $this->get("/purchase-orders/{$po->id}/pdf");
        $pdfResponse->assertStatus(200);
        $pdfResponse->assertHeader('content-type', 'application/pdf');
    }

    public function test_work_completion_report_is_one_page_with_a_few_photos(): void
    {
        $wcc = WorkCompletionCertificate::query()->first() ?? new WorkCompletionCertificate(['certificate_number' => 'WCC-ONE-PAGE']);
        $wcc->fill([
            'certificate_date' => '2026-10-26',
            'completion_date' => '2026-10-26',
            'photo_layout' => 'grid',
            'scope_items' => array_fill(0, 6, 'Supply and installation of polycarbonate sheets for balcony grills'),
        ]);
        $wcc->setRelation('project', Project::firstOrFail());
        $wcc->setRelation('engineer', null);
        $photos = fn (int $count) => WorkCompletionPhoto::hydrate(array_fill(0, $count, ['position' => 'photo', 'file_path' => 'missing.jpg']));
        $pages = fn (): int => app(PdfService::class)->workCompletionPdf($wcc)->getDomPDF()->getCanvas()->get_page_count();

        foreach ([0, 4] as $count) {
            $wcc->setRelation('photos', $photos($count));
            $this->assertSame(1, $pages());
        }

        // too many photos for one page: three rows of two on each page after the form
        $wcc->setRelation('photos', $photos(10));
        $this->assertSame(3, $pages());
    }

    public function test_work_completion_certificate_pdf_download(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $wcc = WorkCompletionCertificate::first();
        $this->assertNotNull($wcc);

        $response = $this->get("/work-completion-certificates/{$wcc->id}/pdf");
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_mobile_api_project_endpoints(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $token = $superAdmin->createToken('flutter-test')->plainTextToken;

        // List
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/projects');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => ['id', 'project_number', 'name', 'client_name', 'status'],
                ],
            ],
        ]);

        // Detail
        $project = Project::first();
        $detailResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/projects/{$project->id}");

        $detailResponse->assertStatus(200);
        $detailResponse->assertJson(['success' => true]);
    }

    public function test_superadmin_and_accountant_can_create_project_without_po_and_add_po_later(): void
    {
        Storage::fake('public');
        $branch = Branch::firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        // 1. Accountant creates project without PO
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant);

        $res1 = $this->post(route('projects.store'), [
            'name' => 'Accountant Project Without PO',
            'client_name' => 'Test Client 1',
            'branch_id' => $branch->id,
            'engineer_id' => $engineer->id,
            'contract_value' => 50000,
            'start_date' => now()->toDateString(),
            'description' => 'Created without client PO initially',
        ]);
        $res1->assertRedirect();

        $project1 = Project::where('name', 'Accountant Project Without PO')->firstOrFail();
        $this->assertEquals('popending', $project1->status);
        $this->assertNull($project1->client_po_number);

        // View project as accountant and verify Add PO, Open Project, and Start Work are available
        $viewRes1 = $this->get(route('projects.show', $project1));
        $viewRes1->assertOk();
        $viewRes1->assertSee('Add PO');
        $viewRes1->assertSee('Open Project');
        $viewRes1->assertSee('Start Work');
        $viewRes1->assertSee('PO Pending');

        // Accountant opens project without PO to begin mobilization
        $openRes = $this->post(route('projects.open', $project1));
        $openRes->assertRedirect();
        $project1->refresh();
        $this->assertEquals('open', $project1->status);
        $this->assertNull($project1->client_po_number);

        // Can start work without PO
        $startRes = $this->post(route('projects.start-work', $project1));
        $startRes->assertRedirect();
        $project1->refresh();
        $this->assertEquals('inprogress', $project1->status);
        $this->assertNull($project1->client_po_number);

        // Accountant adds PO later while in progress
        $poRes1 = $this->post(route('projects.record-po', $project1), [
            'client_po_number' => 'PO-ACC-9988',
            'client_po_date' => now()->toDateString(),
            'client_po_amount' => 50000,
            'po_file' => UploadedFile::fake()->createWithContent('po-acc.pdf', '%PDF-1.4 signed po'),
        ]);
        $poRes1->assertRedirect();

        $project1->refresh();
        $this->assertEquals('inprogress', $project1->status);
        $this->assertEquals('PO-ACC-9988', $project1->client_po_number);

        // 2. Super Admin creates project without PO
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin);

        $res2 = $this->post(route('projects.store'), [
            'name' => 'Superadmin Project Without PO',
            'client_name' => 'Test Client 2',
            'branch_id' => $branch->id,
            'contract_value' => 75000,
        ]);
        $res2->assertRedirect();

        $project2 = Project::where('name', 'Superadmin Project Without PO')->firstOrFail();
        $this->assertEquals('popending', $project2->status);

        // Super Admin adds PO later
        $poRes2 = $this->post(route('projects.record-po', $project2), [
            'client_po_number' => 'PO-SA-7766',
            'client_po_date' => now()->toDateString(),
            'client_po_amount' => 75000,
            'po_file' => UploadedFile::fake()->createWithContent('po-sa.pdf', '%PDF-1.4 signed po'),
        ]);
        $poRes2->assertRedirect();

        $project2->refresh();
        $this->assertEquals('open', $project2->status);
        $this->assertEquals('PO-SA-7766', $project2->client_po_number);
    }

    public function test_recording_a_client_po_requires_the_amount_and_the_signed_copy(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::where('status', 'popending')->whereNull('client_po_file')->firstOrFail();

        $this->actingAs($accountant)
            ->post(route('projects.record-po', $project), [
                'client_po_number' => 'PO-NO-COPY',
                'client_po_date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors(['client_po_amount', 'po_file']);

        $this->assertNull($project->fresh()->client_po_number);
    }

    public function test_re_recording_a_client_po_keeps_the_stored_signed_copy(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::where('status', 'popending')->firstOrFail();
        $project->update(['client_po_file' => 'project_po/existing.pdf']);

        $this->actingAs($accountant)
            ->post(route('projects.record-po', $project), [
                'client_po_number' => 'PO-CORRECTED',
                'client_po_date' => now()->toDateString(),
                'client_po_amount' => 1200,
            ])
            ->assertSessionHasNoErrors();

        $project->refresh();
        $this->assertSame('PO-CORRECTED', $project->client_po_number);
        $this->assertSame('project_po/existing.pdf', $project->client_po_file);
    }

    public function test_engineer_cannot_create_project_or_record_client_po(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::firstOrFail();
        $project = Project::where('status', 'popending')->firstOrFail();

        $this->actingAs($engineer);

        // Cannot create project
        $this->post(route('projects.store'), [
            'name' => 'Unauthorized Engineer Project',
            'client_name' => 'Client',
            'branch_id' => $branch->id,
            'contract_value' => 1000,
        ])->assertForbidden();

        // Cannot record PO
        $this->post(route('projects.record-po', $project), [
            'client_po_number' => 'PO-HACK',
            'client_po_date' => now()->toDateString(),
        ])->assertForbidden();
    }

    public function test_only_super_admin_and_accountant_can_add_vehicles_and_company_cards_from_expense_modal(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $project = Project::where('engineer_id', $engineer->id)
            ->whereIn('status', ['open', 'inprogress', 'completed', 'invoicepending'])
            ->firstOrFail();

        // Engineer & Estimation do not see "+ Add New Vehicle..." or "+ Add New Card..." and cannot create them
        foreach ([$engineer, $estimator] as $nonFinanceUser) {
            $this->actingAs($nonFinanceUser)
                ->get(route('expenses.index'))
                ->assertOk()
                ->assertDontSee('<option value="__add_new_vehicle__">', false)
                ->assertDontSee('<option value="__add_new_card__">', false);

            $this->postJson(route('vehicles.store'), [
                'registration_number' => 'DXB X 99881',
                'ownership' => 'non_company',
            ])->assertForbidden();

            $this->postJson(route('company-cards.store'), [
                'card_name' => 'Unauthorized Card',
            ])->assertForbidden();
        }

        // Accountant and Super Admin see both quick-add options and can add vehicles
        $this->actingAs($superAdmin)
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('<option value="__add_new_vehicle__">', false)
            ->assertSee('<option value="__add_new_card__">', false);

        $this->actingAs($accountant);
        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('<option value="__add_new_vehicle__">', false)
            ->assertSee('<option value="__add_new_card__">', false);

        $vehicleResponse = $this->postJson(route('vehicles.store'), [
            'registration_number' => 'DXB E 99881',
            'ownership' => 'non_company',
        ]);

        $vehicleResponse->assertCreated()
            ->assertJsonPath('vehicle.registration_number', 'DXB E 99881');

        $vehicleId = $vehicleResponse->json('vehicle.id');

        $this->from(route('projects.show', $project))
            ->post(route('expenses.store'), [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'project_id' => $project->id,
                'vehicle_id' => $vehicleId,
                'category' => 'fuel',
                'type' => 'cash',
                'subtotal' => 120,
                'date' => now()->toDateString(),
                'description' => 'Petrol fill-up',
            ])
            ->assertRedirect(route('projects.show', $project));

        // fuel is charged to the vehicle only: the project sent with it is dropped
        $this->assertDatabaseHas('expenses', [
            'project_id' => null,
            'vehicle_id' => $vehicleId,
            'category' => 'fuel',
            'description' => 'Petrol fill-up',
        ]);
    }

    public function test_card_expense_requires_a_company_card(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        $this->actingAs($engineer)
            ->post(route('expenses.store'), [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'category' => 'purchase',
                'type' => 'card',
                'subtotal' => 75,
                'date' => now()->toDateString(),
                'description' => 'Card expense without a card',
            ])
            ->assertSessionHasErrors(['company_card_id' => 'Select the company card used for this expense.']);

        $this->assertDatabaseMissing('expenses', ['description' => 'Card expense without a card']);
    }

    public function test_accountant_can_add_company_card_and_submit_card_expense(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::whereIn('status', ['open', 'inprogress', 'completed', 'invoicepending'])->firstOrFail();

        $this->actingAs($accountant);

        $cardResponse = $this->postJson(route('company-cards.store'), [
            'card_name' => 'Emirates NBD Corporate',
            'last_four' => '4821',
        ]);

        $cardResponse->assertCreated()
            ->assertJsonPath('card.card_name', 'Emirates NBD Corporate')
            ->assertJsonPath('card.last_four', '4821')
            ->assertJsonPath('card.label', 'Emirates NBD Corporate (•••• 4821)');

        $cardId = $cardResponse->json('card.id');

        $this->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Emirates NBD Corporate (•••• 4821)')
            ->assertSee('value="__add_new_card__"', false);

        $this->from(route('projects.show', $project))
            ->post(route('expenses.store'), [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'project_id' => $project->id,
                'category' => 'purchase',
                'type' => 'card',
                'company_card_id' => $cardId,
                'subtotal' => 250,
                'date' => now()->toDateString(),
                'description' => 'Materials bought on company card',
            ])
            ->assertRedirect(route('projects.show', $project));

        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'type' => 'card',
            'company_card_id' => $cardId,
        ]);
    }

    public function test_work_completion_report_saves_details_and_common_photos(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();

        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'certificate_date' => '2026-09-08',
            'work_description' => 'Security cabin handed over.',
            'property' => 'Nad Al Sheba Community',
            'location' => 'Nad Al Sheba',
            'work_summary' => 'Construction of security cabin – 95% work completed',
            'job_types' => ['electrical', 'civil'],
            'checklist' => [
                'as_per_quotation' => ['answer' => 'yes'],
                'warranty_cert' => ['answer' => 'na', 'comment' => ''],
                'not_a_check_point' => ['answer' => 'yes'],
            ],
            'scope_items' => ['Construction of security cabin', '', 'Fit-out of guard room'],
            'rm_representative_name' => 'Ashbin Alikutty',
            'rm_manager_name' => 'Alais Muhammed Ali',
            'photo_layout' => 'grid',
            'photos' => [UploadedFile::fake()->image('a.png', 40, 30), UploadedFile::fake()->image('b.png', 30, 40), UploadedFile::fake()->image('c.png')],
        ])->assertRedirect();

        $wcc = $project->fresh()->latestWorkCompletionCertificate;
        $this->assertSame('Nad Al Sheba Community', $wcc->property);
        $this->assertSame(['electrical', 'civil'], $wcc->job_types);
        $this->assertSame(['Construction of security cabin', 'Fit-out of guard room'], $wcc->scope_items);
        $this->assertArrayNotHasKey('not_a_check_point', $wcc->checklist);
        $this->assertSame('na', $wcc->checklistRows()[6]['answer']);
        $this->assertSame('grid', $wcc->photo_layout);
        $this->assertCount(3, $wcc->photos);
        $this->assertSame(['photo'], $wcc->photos->pluck('position')->unique()->values()->all());
        Storage::disk('public')->assertExists($wcc->photos->first()->file_path);

        $pdf = $this->get(route('wcc.pdf', $wcc));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('Work_Completion_Report_', $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('attachment', $pdf->headers->get('content-disposition'));

        // the project page opens the report inline in the preview popup; its download button keeps the attachment route
        $view = $this->get(route('wcc.view', $wcc));
        $view->assertOk();
        $this->assertStringStartsWith('%PDF', $view->getContent());
        $this->assertStringStartsWith('inline', $view->headers->get('content-disposition'));

        $this->get(route('projects.show', $project))
            ->assertSee('href="'.route('wcc.view', $wcc).'"', false)
            ->assertSee('data-preview-download-url="'.route('wcc.pdf', $wcc).'"', false);
    }

    public function test_work_completion_report_saves_before_and_after_photo_pairs(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();

        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'work_description' => 'Before / after handover.',
            'photo_layout' => 'before_after',
            'photo_pairs' => [
                ['before' => UploadedFile::fake()->image('b1.png'), 'after' => UploadedFile::fake()->image('a1.png'), 'caption' => 'Guard room'],
                ['caption' => 'empty row is skipped'],
                ['after' => UploadedFile::fake()->image('a3.png')],
            ],
            // grid photos are ignored in the before / after layout
            'photos' => [UploadedFile::fake()->image('ignored.png')],
        ])->assertRedirect();

        $wcc = $project->fresh()->latestWorkCompletionCertificate;
        $this->assertSame('before_after', $wcc->photo_layout);
        $this->assertCount(3, $wcc->photos);
        $pairs = $wcc->photoPairs();
        $this->assertCount(2, $pairs);
        $this->assertSame('Guard room', $pairs[0]['before']->caption);
        $this->assertNotNull($pairs[0]['after']);
        $this->assertNull($pairs[1]['before']);
        $this->assertNotNull($pairs[1]['after']);

        $this->get(route('wcc.pdf', $wcc))->assertOk();
    }

    public function test_work_completion_report_rejects_non_image_photos(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();

        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'work_description' => 'Notes',
            'photo_layout' => 'grid',
            'photos' => [UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4')],
        ])->assertSessionHasErrors('photos.0');

        $this->assertNotSame('completed', $project->fresh()->status);
    }

    public function test_work_completion_report_can_be_edited_and_keeps_existing_photos(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();

        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'work_description' => 'First notes.',
            'property' => 'Old property',
            'photo_layout' => 'grid',
            'photos' => [UploadedFile::fake()->image('a.png')],
        ])->assertRedirect();
        $wcc = $project->fresh()->latestWorkCompletionCertificate;

        $this->put(route('wcc.update', $wcc), [
            'completion_date' => '2026-09-02',
            'work_description' => 'Corrected notes.',
            'property' => 'New property',
            'scope_items' => ['Revised scope'],
            'photo_layout' => 'grid',
            'photos' => [UploadedFile::fake()->image('b.png')],
        ])->assertRedirect(route('projects.show', $project));

        $wcc->refresh();
        $this->assertSame($wcc->id, $project->fresh()->latestWorkCompletionCertificate->id);
        $this->assertSame('New property', $wcc->property);
        $this->assertSame(['Revised scope'], $wcc->scope_items);
        $this->assertSame('2026-09-02', $wcc->completion_date->format('Y-m-d'));
        $this->assertSame([0, 1], $wcc->photos->pluck('sort_order')->all());
        $this->assertSame('Corrected notes.', $project->fresh()->completion_report);
        $this->assertSame('completed', $project->fresh()->status);
    }

    public function test_work_completion_report_edit_requires_project_edit_permission(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();
        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'work_description' => 'First notes.',
        ])->assertRedirect();
        $wcc = $project->fresh()->latestWorkCompletionCertificate;

        $userWithoutEdit = User::all()->first(fn (User $user) => ! $user->can('projects.edit'));
        $this->assertNotNull($userWithoutEdit);

        $this->actingAs($userWithoutEdit)->put(route('wcc.update', $wcc), [
            'completion_date' => '2026-09-02',
            'work_description' => 'Tampered.',
        ])->assertForbidden();

        $this->assertSame('First notes.', $wcc->fresh()->work_description);
    }

    public function test_work_completion_report_preview_renders_pdf_without_saving(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();

        $response = $this->post(route('wcc.preview', $project), [
            'completion_date' => '2026-08-31',
            'work_description' => 'Draft notes.',
            'photo_layout' => 'before_after',
            'photo_pairs' => [['before' => UploadedFile::fake()->image('b.png'), 'after' => UploadedFile::fake()->image('a.png')]],
        ]);

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(0, $project->workCompletionCertificates()->count());
        $this->assertNotSame('completed', $project->fresh()->status);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_work_completion_report_preview_of_issued_report_leaves_it_unchanged(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $project = Project::where('status', 'inprogress')->first();
        $this->post("/projects/{$project->id}/complete-work", [
            'completion_date' => '2026-08-31',
            'work_description' => 'First notes.',
        ])->assertRedirect();
        $wcc = $project->fresh()->latestWorkCompletionCertificate;

        $this->post(route('wcc.preview', $project), [
            'wcc_id' => $wcc->id,
            'completion_date' => '2026-09-02',
            'work_description' => 'Edited but not saved.',
        ])->assertOk();

        $this->assertSame('First notes.', $wcc->fresh()->work_description);
        $this->assertSame(1, $project->workCompletionCertificates()->count());
    }

    public function test_project_expenses_hide_rejected_and_void_expenses(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $project = Project::where('status', 'inprogress')->firstOrFail();

        foreach ([
            ['num' => 'EXP-PRJ-PEND', 'vendor' => 'Pending Vendor', 'status' => 'pending'],
            ['num' => 'EXP-PRJ-APPR', 'vendor' => 'Approved Vendor', 'status' => 'approved'],
            ['num' => 'EXP-PRJ-REJ', 'vendor' => 'Rejected Vendor', 'status' => 'rejected'],
            ['num' => 'EXP-PRJ-VOID', 'vendor' => 'Void Vendor', 'status' => 'void'],
        ] as $row) {
            Expense::create([
                'expense_number' => $row['num'],
                'project_id' => $project->id,
                'branch_id' => $project->branch_id,
                'user_id' => $engineer->id,
                'category' => 'purchase',
                'vendor_name' => $row['vendor'],
                'date' => now()->toDateString(),
                'type' => 'cash',
                'subtotal' => 100,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'grand_total' => 100,
                'status' => $row['status'],
            ]);
        }

        $this->actingAs($accountant)
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('EXP-PRJ-PEND')
            ->assertSee('EXP-PRJ-APPR')
            ->assertDontSee('EXP-PRJ-REJ')
            ->assertDontSee('EXP-PRJ-VOID')
            ->assertDontSee('<option value="rejected"', false)
            ->assertDontSee('<option value="void"', false);

        Sanctum::actingAs($accountant);
        $apiNumbers = collect($this->getJson("/api/v1/projects/{$project->id}")
            ->assertOk()
            ->json('project.expenses'))
            ->pluck('expense_number')
            ->all();

        $this->assertContains('EXP-PRJ-PEND', $apiNumbers);
        $this->assertContains('EXP-PRJ-APPR', $apiNumbers);
        $this->assertNotContains('EXP-PRJ-REJ', $apiNumbers);
        $this->assertNotContains('EXP-PRJ-VOID', $apiNumbers);
    }
}
