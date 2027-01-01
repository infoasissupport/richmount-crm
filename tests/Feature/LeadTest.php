<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_estimator_and_admin_can_view_leads_index(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        $response = $this->get('/leads');
        $response->assertStatus(200);
        $response->assertSee('Leads');
        $response->assertSee('Al Futtaim Group');
    }

    public function test_leads_index_renders_action_buttons_and_modals(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/leads');
        $response->assertStatus(200);
        $response->assertSee('openNewLeadModal()', false);
        $response->assertSee('id="leadModal"', false);
    }

    public function test_lead_form_shows_who_recorded_the_lead(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $estimator = User::where('role_name', 'estimation')->first();
        $lead = Lead::first();
        $lead->update(['created_by_id' => $estimator->id]);

        $this->actingAs($superAdmin)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('Recorded By')
            ->assertSee('"recorded_by":'.json_encode($estimator->name), false);
    }

    public function test_estimation_user_closes_an_open_lead_with_a_reason(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $lead = Lead::firstOrFail();
        $lead->update(['branch_id' => $estimator->branch_id, 'status' => 'Open', 'stage' => 'new']);

        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('id="closeLeadBtn"', false)
            ->assertSee(route('leads.close', $lead), false);

        $this->actingAs($estimator)
            ->post(route('leads.close', $lead), ['close_reason' => 'Outside our scope of work'])
            ->assertRedirect(route('leads.show', $lead));

        $lead->refresh();
        $this->assertSame('Closed', $lead->status);
        $this->assertSame('Outside our scope of work', $lead->close_reason);
        $this->assertSame($estimator->id, $lead->closed_by_id);
        $this->assertNotNull($lead->closed_at);
        $this->assertDatabaseHas('lead_activities', [
            'lead_id' => $lead->id,
            'text' => "Lead closed by {$estimator->name}. Reason: Outside our scope of work",
        ]);

        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('Reason: Outside our scope of work')
            ->assertDontSee('id="closeLeadBtn"', false);

        $this->actingAs($estimator)
            ->post(route('leads.close', $lead), ['close_reason' => 'Closing it twice'])
            ->assertForbidden();
    }

    public function test_estimation_user_closes_a_lead_from_the_leads_list(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $lead = Lead::firstOrFail();
        $lead->update(['branch_id' => $estimator->branch_id, 'status' => 'Open', 'stage' => 'new']);

        $this->actingAs($estimator)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('id="rowCloseLeadModal"', false)
            ->assertSee('data-close-lead', false);

        $this->actingAs($estimator)
            ->from(route('leads.index'))
            ->post(route('leads.close', $lead), [
                'close_reason' => 'Client cancelled the enquiry',
                'close_lead_url' => route('leads.close', $lead),
            ])
            ->assertRedirect(route('leads.index'));

        $this->assertSame('Closed', $lead->fresh()->status);
        $this->assertSame('Client cancelled the enquiry', $lead->fresh()->close_reason);
    }

    public function test_closing_a_lead_requires_a_reason_and_an_estimation_user(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $lead = Lead::firstOrFail();
        $lead->update(['branch_id' => $estimator->branch_id, 'status' => 'Open', 'stage' => 'new']);

        $this->actingAs($estimator)
            ->from(route('leads.show', $lead))
            ->post(route('leads.close', $lead), ['close_reason' => ''])
            ->assertRedirect(route('leads.show', $lead))
            ->assertSessionHasErrors(['close_reason' => 'Please enter the reason for closing this lead.']);

        $this->actingAs($engineer)
            ->post(route('leads.close', $lead), ['close_reason' => 'Not my job'])
            ->assertForbidden();

        $this->assertSame('Open', $lead->fresh()->status);
    }

    public function test_lead_module_first_card_reads_active_leads_for_project_engineers(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();

        $this->actingAs($engineer)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Active Leads')
            ->assertDontSee('Total Leads');

        $this->actingAs($estimator)->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Total Leads')
            ->assertDontSee('Active Leads');
    }

    public function test_leads_filter_by_estimation_user(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $otherEstimator = User::factory()->create(['role_name' => 'estimation', 'branch_id' => $estimator->branch_id, 'name' => 'Second Estimator']);
        $lead = Lead::firstOrFail();
        $lead->update(['created_by_id' => $otherEstimator->id]);

        $leads = $this->actingAs($superAdmin)->get(route('leads.index', ['estimator_id' => $otherEstimator->id]));
        $leads->assertOk()->assertSee('All Estimation Users')->assertSee('Second Estimator');
        $this->assertSame([$lead->id], $leads->viewData('leads')->pluck('id')->all());

        $this->actingAs($superAdmin)->get(route('quotations.index'))->assertOk()->assertDontSee('All Estimation Users');

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer)->get(route('leads.index'))->assertOk()->assertDontSee('All Estimation Users');
    }

    public function test_engineer_only_sees_assigned_active_leads(): void
    {
        $aliKhan = User::where('email', 'ali.khan@richmount.ae')->first();
        $this->actingAs($aliKhan);

        $response = $this->get('/leads');
        $response->assertStatus(200);

        // Ali Khan is assigned to Lead 1, 2, and 5 in the seeder
        $response->assertSee('Al Futtaim Group');

        // Lead 3 is assigned to Ramesh Nair in Abu Dhabi, Ali Khan must NOT see it
        $response->assertDontSee('Aldar Properties PJSC');

        // Lead 4 is in Sharjah assigned to Tariq, Ali Khan must NOT see it
        $response->assertDontSee('Arada Developments');
    }

    public function test_lead_disappears_from_engineer_view_when_quote_sent_or_closed(): void
    {
        $aliKhan = User::where('email', 'ali.khan@richmount.ae')->first();

        // Find a lead assigned to Ali Khan
        $lead = Lead::where('assigned_engineer_id', $aliKhan->id)->where('stage', 'draft')->first();
        $this->assertNotNull($lead);

        // Verify Ali can see it initially
        $this->actingAs($aliKhan);
        $response = $this->get('/leads/'.$lead->id);
        $response->assertStatus(200);

        // Mark lead stage as 'sent' and status as 'Closed'
        $lead->update([
            'stage' => 'sent',
            'status' => 'Closed',
        ]);

        // Engineer should now get 403 Forbidden or not find it in scope
        $response2 = $this->get('/leads/'.$lead->id);
        $response2->assertStatus(403);

        // Should not be in the leads list
        $response3 = $this->get('/leads');
        $response3->assertDontSee($lead->lead_number);
    }

    public function test_engineer_can_view_but_not_edit_leads(): void
    {
        $aliKhan = User::where('email', 'ali.khan@richmount.ae')->first();
        $lead = Lead::where('assigned_engineer_id', $aliKhan->id)->where('stage', 'draft')->first();
        $this->assertNotNull($lead);

        $this->actingAs($aliKhan)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertDontSee('onclick="openEditLeadModal(editLeadData)"', false);

        $this->actingAs($aliKhan)->get(route('leads.index'))
            ->assertOk()
            ->assertDontSee('data-edit-lead=', false);

        $this->actingAs($aliKhan)->put(route('leads.update', $lead), ['subject' => 'Changed by engineer'])
            ->assertForbidden();

        $this->assertNotSame('Changed by engineer', $lead->fresh()->subject);
    }

    public function test_lead_detail_shows_the_timeline_without_a_linked_quotations_card(): void
    {
        $aliKhan = User::where('email', 'ali.khan@richmount.ae')->first();
        $lead = Lead::where('assigned_engineer_id', $aliKhan->id)->where('stage', 'draft')->first();
        $this->assertNotNull($lead);

        $this->actingAs($aliKhan)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('Activity Timeline')
            ->assertDontSee('id="linkedQuotes"', false);

        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('Activity Timeline')
            ->assertDontSee('id="linkedQuotes"', false);

        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('Activity Timeline')
            ->assertDontSee('id="linkedQuotes"', false);
    }

    public function test_can_create_new_lead_with_auto_generated_number(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $branch = Branch::first();

        $response = $this->post('/leads', [
            'company_name' => 'Nakheel PJSC',
            'customer_name' => 'Fahad Al Qubaisi',
            'rfq_number' => 'RFQ-NKH-2026',
            'subject' => 'Palm Jumeirah Boardwalk Structural Maintenance',
            'department' => 'construction',
            'branch_id' => $branch->id,
            'source' => 'Website',
            'estimated_value' => 350000.00,
            'contact_person' => 'Fahad Al Qubaisi',
            'phone' => '+971 50 777 8899',
            'email' => 'fahad.q@nakheel.ae',
            'notes' => 'Urgent marine grade coating required.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leads', [
            'company_name' => 'Nakheel PJSC',
            'subject' => 'Palm Jumeirah Boardwalk Structural Maintenance',
            'department' => 'construction',
        ]);

        $newLead = Lead::where('company_name', 'Nakheel PJSC')->first();
        $this->assertMatchesRegularExpression('/^(RMC|RMW|RMA)-LD-\d{4,}-\d{2}$/', $newLead->lead_number);
        $this->assertCount(1, $newLead->activities);
    }

    public function test_new_lead_modal_defaults_branch_and_number_preview_to_selected_branch(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch1 = Branch::where('code', 'RMW')->firstOrFail();
        $estimator->update(['branch_id' => $branch1->id, 'all_branches' => true]);

        $expectedNumber = Lead::nextLeadNumber($branch1->id);
        $this->assertStringStartsWith('RMW-LD-', $expectedNumber);

        $this->actingAs($estimator)
            ->withSession(['active_branch_id' => $branch1->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('value="'.$branch1->id.'" selected', false)
            ->assertSee('id="leadNumberInput" value="'.$expectedNumber.'"', false);
    }

    public function test_rfq_duplicate_check_warns_for_same_client_or_different_client_and_excludes_self(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();
        $lead = Lead::create([
            'lead_number' => Lead::nextLeadNumber($branch->id),
            'lead_date' => now()->toDateString(),
            'company_name' => 'Alpha Contracting LLC',
            'customer_name' => 'Alpha Contracting LLC',
            'subject' => 'HVAC Package',
            'rfq_number' => 'RFQ-770',
            'branch_id' => $branch->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'New',
        ]);

        $this->actingAs($estimator);

        // Same client duplicate
        $this->getJson(route('leads.check-rfq', [
            'rfq_number' => 'rfq-770',
            'company_name' => 'Alpha Contracting LLC',
        ]))
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'same_client' => true,
                'different_client' => false,
            ])
            ->assertJsonPath('matches.0.lead_number', $lead->lead_number);

        // Different client duplicate
        $this->getJson(route('leads.check-rfq', [
            'rfq_number' => 'RFQ-770',
            'company_name' => 'Beta Developers',
        ]))
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'same_client' => false,
                'different_client' => true,
            ])
            ->assertJsonPath('matches.0.company_name', 'Alpha Contracting LLC');

        // Unique RFQ number returns no warning
        $this->getJson(route('leads.check-rfq', [
            'rfq_number' => 'RFQ-999999',
            'company_name' => 'Beta Developers',
        ]))
            ->assertOk()
            ->assertJson([
                'exists' => false,
                'matches' => [],
            ]);

        // Editing the existing lead excludes itself
        $this->getJson(route('leads.check-rfq', [
            'rfq_number' => 'RFQ-770',
            'company_name' => 'Alpha Contracting LLC',
            'exclude_id' => $lead->id,
        ]))
            ->assertOk()
            ->assertJson([
                'exists' => false,
                'matches' => [],
            ]);
    }

    public function test_search_matches_customer_name_source_and_engineer_on_leads_and_dashboard(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $engineer = User::where('role_name', 'engineer')->first();
        $engineer->update(['name' => 'Zebulon Quarry']);

        [$target, $other] = Lead::take(2)->get();
        $target->update([
            'customer_name' => 'Xylophone Holdings',
            'source' => 'Trade Show Booth',
            'assigned_engineer_id' => $engineer->id,
            'created_at' => now(),
        ]);
        Lead::whereKeyNot($target->id)->where('assigned_engineer_id', $engineer->id)->update(['assigned_engineer_id' => null]);

        foreach (['xylophone', 'Trade Show', 'Zebulon'] as $term) {
            $this->assertSame([$target->id], Lead::search($term)->pluck('id')->all(), "search: {$term}");

            $this->get('/leads?search='.urlencode($term))
                ->assertOk()
                ->assertSee($target->lead_number)
                ->assertDontSee($other->lead_number);

            $this->get(route('dashboard', ['period' => 'all', 'search' => $term]))
                ->assertOk()
                ->assertViewHas('recentLeads', fn ($leads) => $leads->pluck('id')->all() === [$target->id]);
        }
    }

    public function test_view_button_is_shown_on_dashboard_and_lead_management(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());

        $this->get(route('dashboard', ['period' => 'all']))->assertOk()->assertSee('View Lead Details');
        $this->get('/leads')->assertOk()->assertSee('View Lead Details');
    }

    public function test_search_treats_wildcards_literally_and_ignores_blank_terms(): void
    {
        $this->assertSame(0, Lead::search('%')->count());
        $this->assertSame(Lead::count(), Lead::search('   ')->count());
    }

    public function test_can_update_lead(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $lead = Lead::first();

        $response = $this->put('/leads/'.$lead->id, [
            'company_name' => $lead->company_name,
            'customer_name' => $lead->customer_name,
            'contact_person' => $lead->contact_person,
            'phone' => $lead->phone,
            'subject' => 'Updated Project Subject Line',
            'department' => 'interior',
            'branch_id' => $lead->branch_id,
            'source' => $lead->source,
            'estimated_value' => 400000.00,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'subject' => 'Updated Project Subject Line',
            'estimated_value' => 400000.00,
        ]);
    }

    public function test_branch_restricted_estimator_can_update_lead_in_own_branch_only(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $estimator->update(['all_branches' => false]);
        $this->actingAs($estimator);

        $ownBranchLead = Lead::where('branch_id', $estimator->branch_id)->first();
        $otherBranchLead = Lead::where('branch_id', '!=', $estimator->branch_id)->first();
        $this->assertNotNull($ownBranchLead);
        $this->assertNotNull($otherBranchLead);
        $ownBranchLead->update(['status' => 'New']);
        $otherBranchLead->update(['status' => 'New']);

        $payload = fn (Lead $lead) => [
            'company_name' => $lead->company_name,
            'subject' => 'Estimator Updated Subject',
            'branch_id' => $lead->branch_id,
        ];

        // By default, estimator has no leads.edit access even in their own branch
        $this->assertFalse($estimator->can('leads.edit'));
        $this->put('/leads/'.$ownBranchLead->id, $payload($ownBranchLead))->assertForbidden();

        // Once Super Admin grants leads.edit, estimator can edit in their own branch only
        Role::findByName('estimation', 'web')->givePermissionTo('leads.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->put('/leads/'.$ownBranchLead->id, $payload($ownBranchLead))->assertRedirect();
        $this->assertDatabaseHas('leads', ['id' => $ownBranchLead->id, 'subject' => 'Estimator Updated Subject']);

        $this->put('/leads/'.$otherBranchLead->id, $payload($otherBranchLead))->assertForbidden();
        $this->assertDatabaseMissing('leads', ['id' => $otherBranchLead->id, 'subject' => 'Estimator Updated Subject']);
    }

    public function test_lead_branch_can_be_changed_only_to_a_branch_the_editor_works_in(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $estimator->update(['all_branches' => false]);
        Role::findByName('estimation', 'web')->givePermissionTo('leads.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $lead = Lead::where('branch_id', $estimator->branch_id)->firstOrFail();
        $lead->update(['status' => 'New']);
        $otherBranch = Branch::where('id', '!=', $estimator->branch_id)->firstOrFail();
        $payload = ['company_name' => $lead->company_name, 'subject' => $lead->subject ?: 'Subject', 'branch_id' => $otherBranch->id];

        $this->actingAs($estimator)->put(route('leads.update', $lead), $payload)
            ->assertSessionHasErrors(['branch_id' => 'You can only move a lead to a branch you work in.']);
        $this->assertSame($estimator->branch_id, $lead->fresh()->branch_id);

        $this->actingAs($superAdmin)->put(route('leads.update', $lead), $payload)->assertSessionHasNoErrors();
        $this->assertSame($otherBranch->id, $lead->fresh()->branch_id);
    }

    public function test_engineer_can_update_lead_in_own_branch_only(): void
    {
        $aliKhan = User::where('email', 'ali.khan@richmount.ae')->firstOrFail();
        $this->actingAs($aliKhan);

        $this->assertFalse($aliKhan->can('leads.edit'));

        Role::findByName('engineer', 'web')->givePermissionTo('leads.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $ownBranchLead = Lead::where('branch_id', $aliKhan->branch_id)->first();
        $otherBranchLead = Lead::where('branch_id', '!=', $aliKhan->branch_id)->first();
        $this->assertNotNull($ownBranchLead);
        $this->assertNotNull($otherBranchLead);

        $payload = fn (Lead $lead) => [
            'company_name' => $lead->company_name,
            'subject' => 'Engineer Updated Subject',
            'branch_id' => $lead->branch_id,
        ];

        $this->put('/leads/'.$ownBranchLead->id, $payload($ownBranchLead))->assertRedirect();
        $this->assertDatabaseHas('leads', ['id' => $ownBranchLead->id, 'subject' => 'Engineer Updated Subject']);

        $this->put('/leads/'.$otherBranchLead->id, $payload($otherBranchLead))->assertForbidden();
        $this->assertDatabaseMissing('leads', ['id' => $otherBranchLead->id, 'subject' => 'Engineer Updated Subject']);
    }

    public function test_can_assign_engineer_to_lead(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $lead = Lead::whereNull('assigned_engineer_id')->first() ?? Lead::first();
        $engineer = User::where('role_name', 'engineer')->first();

        $response = $this->post("/leads/{$lead->id}/assign", [
            'engineer_id' => $engineer->id,
        ]);

        $response->assertRedirect();
        $this->assertEquals($engineer->id, $lead->fresh()->assigned_engineer_id);
    }

    public function test_bulk_assign_engineers(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $leads = Lead::take(2)->get();
        $engineer = User::where('role_name', 'engineer')->first();

        $response = $this->post('/leads/bulk-assign', [
            'assignments' => [
                ['lead_id' => $leads[0]->id, 'engineer_id' => $engineer->id],
                ['lead_id' => $leads[1]->id, 'engineer_id' => $engineer->id],
            ],
        ]);

        $response->assertRedirect();
        $this->assertEquals($engineer->id, $leads[0]->fresh()->assigned_engineer_id);
        $this->assertEquals($engineer->id, $leads[1]->fresh()->assigned_engineer_id);
    }

    public function test_mobile_api_leads_list_and_detail(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $token = $estimator->createToken('flutter-test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/leads');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => ['id', 'lead_number', 'company_name', 'subject', 'status', 'stage'],
                ],
            ],
        ]);
    }

    public function test_engineer_sees_create_quotation_action_on_lead_detail(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')
            ->where('branch_id', $engineer->branch_id)
            ->first() ?? User::where('role_name', 'estimation')->firstOrFail();

        $newLead = Lead::where('assigned_engineer_id', $engineer->id)
            ->whereDoesntHave('quotations')
            ->first()
            ?? Lead::create([
                'lead_number' => 'LD-2026-9801',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Fresh Engineer Lead LLC',
                'subject' => 'Fresh Scope',
                'branch_id' => $engineer->branch_id,
                'assigned_engineer_id' => $engineer->id,
                'created_by_id' => $estimator->id,
                'stage' => 'new',
                'status' => 'New',
            ]);

        $this->actingAs($engineer)
            ->get(route('leads.show', $newLead))
            ->assertOk()
            ->assertSee('Create Quotation')
            ->assertSee(route('quotations.builder', ['lead' => $newLead->id]), false);

        $draftLead = Lead::where('assigned_engineer_id', $engineer->id)
            ->whereHas('quotations', fn ($q) => $q->where('status', 'draft'))
            ->firstOrFail();
        $draftQuote = $draftLead->quotations()->where('status', 'draft')->latest('id')->firstOrFail();

        $this->actingAs($engineer)
            ->get(route('leads.show', $draftLead))
            ->assertOk()
            ->assertSee('Open Draft Quotation')
            ->assertSee(route('quotations.builder', ['id' => $draftQuote->id]), false);

        $estimator->update(['branch_id' => $newLead->branch_id, 'all_branches' => false]);
        $this->actingAs($estimator)
            ->get(route('leads.show', $newLead))
            ->assertOk()
            ->assertSee('Create Quotation')
            ->assertSee(route('quotations.builder', ['lead' => $newLead->id]), false);
    }

    public function test_creating_and_updating_lead_with_blank_email_and_budget_defaults_budget_to_zero(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $this->actingAs($estimator);

        $this->post('/leads', [
            'company_name' => 'Malik Builders',
            'rfq_number' => '27/900',
            'subject' => 'Home Extension',
            'contact_person' => 'Malik',
            'phone' => '8086984607',
            'email' => '',
            'estimated_value' => '',
            'source' => 'Website',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $lead = Lead::where('company_name', 'Malik Builders')->latest('id')->firstOrFail();
        $this->assertNull($lead->email);
        $this->assertSame('0.00', number_format((float) $lead->estimated_value, 2, '.', ''));

        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)->put('/leads/'.$lead->id, [
            'company_name' => 'Malik Builders',
            'subject' => 'Home Extension Updated',
            'email' => '',
            'estimated_value' => '',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $this->assertSame('0.00', number_format((float) $lead->fresh()->estimated_value, 2, '.', ''));
    }

    public function test_estimation_user_can_only_edit_new_status_leads(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);
        Role::findByName('estimation', 'web')->givePermissionTo('leads.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newLead = Lead::create([
            'lead_number' => 'LD-2026-9901',
            'lead_date' => now()->toDateString(),
            'company_name' => 'New Prospect LLC',
            'subject' => 'New Project',
            'branch_id' => $branch->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'New',
            'estimated_value' => 1000,
        ]);

        $nonNewLeads = [
            Lead::create([
                'lead_number' => 'LD-2026-9902',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Revision Prospect LLC',
                'subject' => 'Revision Project',
                'branch_id' => $branch->id,
                'created_by_id' => $estimator->id,
                'stage' => 'draft',
                'status' => 'Revision Req.',
                'estimated_value' => 1500,
            ]),
            Lead::create([
                'lead_number' => 'LD-2026-9903',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Proposal Prospect LLC',
                'subject' => 'Proposal Project',
                'branch_id' => $branch->id,
                'created_by_id' => $estimator->id,
                'stage' => 'sent',
                'status' => 'Proposal',
                'estimated_value' => 2000,
            ]),
            Lead::create([
                'lead_number' => 'LD-2026-9904',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Won Prospect LLC',
                'subject' => 'Won Project',
                'branch_id' => $branch->id,
                'created_by_id' => $estimator->id,
                'stage' => 'awarded',
                'status' => 'Won',
                'estimated_value' => 2500,
            ]),
            Lead::create([
                'lead_number' => 'LD-2026-9905',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Closed Prospect LLC',
                'subject' => 'Closed Project',
                'branch_id' => $branch->id,
                'created_by_id' => $estimator->id,
                'stage' => 'closed',
                'status' => 'Closed',
                'estimated_value' => 3000,
            ]),
        ];

        $this->actingAs($estimator);

        // Dashboard & Leads index show Edit Lead button ONLY on New status lead
        foreach (['/', '/leads'] as $url) {
            $resp = $this->get($url)->assertOk();
            $resp->assertSee($newLead->lead_number)
                ->assertSee("aria-label=\"Edit {$newLead->company_name}\"", false);

            foreach ($nonNewLeads as $blocked) {
                $resp->assertDontSee("aria-label=\"Edit {$blocked->company_name}\"", false);
            }
        }

        // Lead detail page shows Edit Lead button on New lead, hides it on non-New leads
        $this->get(route('leads.show', $newLead))
            ->assertOk()
            ->assertSee('onclick="openEditLeadModal(editLeadData)"', false);

        foreach ($nonNewLeads as $blocked) {
            $this->get(route('leads.show', $blocked))
                ->assertOk()
                ->assertDontSee('onclick="openEditLeadModal(editLeadData)"', false)
                ->assertDontSee('id="leadForm"', false);

            $this->put(route('leads.update', $blocked), [
                'company_name' => $blocked->company_name,
                'subject' => 'Tampered Subject',
                'branch_id' => $branch->id,
            ])->assertForbidden();

            $this->actingAs($estimator, 'sanctum')
                ->putJson("/api/v1/leads/{$blocked->id}", [
                    'company_name' => $blocked->company_name,
                    'subject' => 'Tampered Subject',
                    'branch_id' => $branch->id,
                ])->assertForbidden();
        }

        $this->actingAs($estimator)->put(route('leads.update', $newLead), [
            'company_name' => 'New Prospect LLC',
            'subject' => 'Updated New Project',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $this->assertSame('Updated New Project', $newLead->fresh()->subject);
    }

    public function test_estimation_user_cannot_edit_generated_lead_unless_super_admin_grants_access(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::findOrFail($estimator->branch_id);

        // Estimator can still generate a new lead
        $this->actingAs($estimator)->post('/leads', [
            'company_name' => 'Locked Prospect Co',
            'subject' => 'Epoxy Coating',
            'contact_person' => 'Omar',
            'phone' => '0501112233',
            'source' => 'Website',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $lead = Lead::where('company_name', 'Locked Prospect Co')->latest('id')->firstOrFail();

        // Once generated, estimator has no edit access in UI, web, or API
        foreach (['/', '/leads', route('leads.show', $lead)] as $url) {
            $this->actingAs($estimator)->get($url)
                ->assertOk()
                ->assertDontSee("aria-label=\"Edit {$lead->company_name}\"", false)
                ->assertDontSee('onclick="openEditLeadModal(editLeadData)"', false);
        }

        $this->actingAs($estimator)->put(route('leads.update', $lead), [
            'company_name' => 'Locked Prospect Co',
            'subject' => 'Changed Without Permission',
            'branch_id' => $branch->id,
        ])->assertForbidden();

        $this->actingAs($estimator, 'sanctum')->putJson("/api/v1/leads/{$lead->id}", [
            'company_name' => 'Locked Prospect Co',
            'subject' => 'Changed Without Permission',
            'branch_id' => $branch->id,
        ])->assertForbidden();

        $this->assertSame('Epoxy Coating', $lead->fresh()->subject);

        // Super Admin grants leads.edit permission to Estimation User via Role Permissions matrix
        $this->actingAs($superAdmin)
            ->patchJson(route('roles.permissions.update'), [
                'role' => 'estimation',
                'permission' => 'leads.edit',
                'granted' => true,
            ])
            ->assertOk()
            ->assertJson(['granted' => true]);

        // Estimator can now edit the lead
        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('onclick="openEditLeadModal(editLeadData)"', false);

        $this->actingAs($estimator)->put(route('leads.update', $lead), [
            'company_name' => 'Locked Prospect Co',
            'subject' => 'Updated After Super Admin Grant',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $this->assertSame('Updated After Super Admin Grant', $lead->fresh()->subject);
    }

    public function test_lead_activity_timeline_records_and_displays_full_quotation_and_project_lifecycle(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::findOrFail($estimator->branch_id);

        $this->actingAs($estimator)->post('/leads', [
            'company_name' => 'Full Timeline Client',
            'subject' => 'Turnkey Warehouse Fitout',
            'contact_person' => 'Rami',
            'phone' => '0509988776',
            'source' => 'Website',
            'branch_id' => $branch->id,
        ])->assertRedirect();

        $lead = Lead::where('company_name', 'Full Timeline Client')->latest('id')->firstOrFail();

        $this->actingAs($superAdmin)->post("/leads/{$lead->id}/assign", [
            'engineer_id' => $engineer->id,
        ])->assertRedirect();

        // Draft -> Submit -> Approve -> Send -> Award -> Project
        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'submit_for_approval' => 1,
            'items' => [
                ['type' => 'item', 'description' => 'Warehouse Flooring', 'quantity' => 1, 'unit' => 'Lump Sum', 'unit_price' => 1000],
            ],
        ])->assertRedirect();

        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();

        $this->actingAs($estimator)->post(route('quotations.approve', $quote))->assertRedirect();
        $this->actingAs($estimator)->post(route('quotations.send', $quote), [
            'share_mode' => 'Gmail',
            'recipient' => 'rami@example.com',
        ])->assertRedirect();
        $quote->refresh();
        $this->assertNotNull($quote->quote_number);
        $this->actingAs($estimator)->post(route('quotations.award', $quote))->assertRedirect();

        $this->actingAs($superAdmin)->post(route('projects.store'), [
            'name' => 'Turnkey Warehouse Fitout',
            'branch_id' => $branch->id,
            'lead_id' => $lead->id,
            'quotation_id' => $quote->id,
            'engineer_id' => $engineer->id,
            'contract_value' => $quote->grand_total,
        ])->assertRedirect();

        $html = $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("Lead {$lead->lead_number} created by {$estimator->name}", $html);
        $this->assertStringContainsString("Lead assigned to {$engineer->name}", $html);
        $this->assertStringContainsString("Draft quotation created by {$engineer->name}", $html);
        $this->assertStringContainsString("Draft quotation submitted for approval by {$engineer->name}", $html);
        $this->assertStringContainsString("Draft quotation approved by {$estimator->name}", $html);
        $this->assertStringContainsString("Quotation {$quote->quote_number} sent to rami@example.com via Gmail", $html);
        $this->assertStringContainsString("Quotation {$quote->quote_number} marked as Awarded", $html);
        $this->assertStringContainsString('created by', $html);
        $this->assertStringContainsString('Open Project', $html);
    }

    public function test_create_quotation_button_is_hidden_once_a_quote_is_sent_or_awarded_from_lead(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::findOrFail($estimator->branch_id);

        $lead = Lead::create([
            'lead_number' => 'LD-2026-9955',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Sent Quote Hide LLC',
            'subject' => 'Warehouse Painting',
            'branch_id' => $branch->id,
            'created_by_id' => $estimator->id,
            'stage' => 'sent',
            'status' => 'Closed',
            'estimated_value' => 5000,
        ]);

        Quotation::create([
            'quote_number' => 'RM-QT-2026-9955',
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'status' => 'sent',
            'grand_total' => 5000,
        ]);

        // Lead detail page hides Create Quotation button
        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertDontSee('Create Quotation')
            ->assertDontSee('Open Draft Quotation')
            ->assertDontSee(route('quotations.builder', ['lead' => $lead->id]), false);

        // Quick view on Leads index and quotable scope also omit Create Quotation
        $leadsIndexHtml = $this->actingAs($estimator)->get(route('leads.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString(route('quotations.builder', ['lead' => $lead->id]), $leadsIndexHtml);
        $this->assertFalse(Lead::quotable()->where('id', $lead->id)->exists());

        // Awarded leads also hide Create Quotation
        $lead->update(['stage' => 'awarded', 'status' => 'Won']);
        $lead->quotations()->update(['status' => 'awarded']);

        $this->actingAs($estimator)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertDontSee('Create Quotation')
            ->assertDontSee(route('quotations.builder', ['lead' => $lead->id]), false);
    }

    public function test_once_quote_is_submitted_for_approval_lead_cannot_create_another_and_rejected_routes_to_existing_quote(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::findOrFail($engineer->branch_id);
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $lead = Lead::create([
            'lead_number' => 'LD-2026-9966',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Single Quote Flow LLC',
            'subject' => 'Epoxy Paint',
            'branch_id' => $branch->id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'Opened',
        ]);

        // Engineer creates & submits quotation for approval
        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'submit_for_approval' => 1,
            'items' => [
                ['type' => 'item', 'description' => 'Floor coating', 'quantity' => 5, 'unit' => 'Sqm', 'unit_price' => 100],
            ],
        ])->assertRedirect();

        $quote = \App\Models\Quotation::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('pending', $quote->status);

        // Once sent for approval: Create Quotation button is hidden for both engineer and estimator
        foreach ([$engineer, $estimator] as $viewer) {
            $this->actingAs($viewer)->get(route('leads.show', $lead->fresh()))
                ->assertOk()
                ->assertDontSee('Create Quotation')
                ->assertDontSee('Open Draft Quotation')
                ->assertDontSee('Edit Rejected Quotation')
                ->assertDontSee(route('quotations.builder', ['lead' => $lead->id]), false);
        }
        $this->assertFalse(Lead::quotable()->where('id', $lead->id)->exists());

        // Direct /quotations/builder?lead=... redirects to the existing pending quote; POST /quotations blocks duplicate
        $this->actingAs($engineer)->get(route('quotations.builder', ['lead' => $lead->id]))
            ->assertRedirect(route('quotations.builder', ['id' => $quote->id]));
        $this->actingAs($engineer)->postJson('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [['description' => 'Duplicate', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 10]],
        ])->assertUnprocessable();
        $this->assertSame(1, $lead->quotations()->count());

        // Estimation User rejects -> lead routes ONLY to editing the existing rejected quote
        $this->actingAs($estimator)->post(route('quotations.reject', $quote), ['reason' => 'Adjust rate'])
            ->assertRedirect();
        $this->assertSame('rejected', $quote->fresh()->status);

        $this->actingAs($engineer)->get(route('leads.show', $lead->fresh()))
            ->assertOk()
            ->assertSee('Edit Rejected Quotation')
            ->assertSee(route('quotations.builder', ['id' => $quote->id]), false)
            ->assertDontSee(route('quotations.builder', ['lead' => $lead->id]), false);

        $this->actingAs($engineer)->get(route('quotations.builder', ['lead' => $lead->id]))
            ->assertRedirect(route('quotations.builder', ['id' => $quote->id]));
        $this->actingAs($engineer)->postJson('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [['description' => 'Duplicate after reject', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 10]],
        ])->assertUnprocessable();

        $this->assertSame(1, $lead->quotations()->count());
    }

    public function test_mobile_api_lead_detail_returns_metadata_and_accepts_comments(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $lead = Lead::create([
            'lead_number' => 'LD-2026-9970',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Sky Line API LLC',
            'subject' => 'Tile Restoration',
            'department' => 'construction',
            'source' => 'Phone Call',
            'branch_id' => $engineer->branch_id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $engineer->id,
            'status' => 'pending',
            'stage' => 'draft',
        ]);

        $this->actingAs($engineer, 'sanctum')
            ->postJson("/api/v1/leads/{$lead->id}/comments", [
                'body' => 'Site measurements verified with client.',
            ])
            ->assertCreated()
            ->assertJsonPath('comment.body', 'Site measurements verified with client.');

        $this->actingAs($engineer, 'sanctum')
            ->getJson("/api/v1/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('lead.status_label', 'Pending Approval')
            ->assertJsonPath('lead.department_label', 'Construction')
            ->assertJsonPath('lead.can_comment', true)
            ->assertJsonPath('lead.comments.0.body', 'Site measurements verified with client.');
    }
}
