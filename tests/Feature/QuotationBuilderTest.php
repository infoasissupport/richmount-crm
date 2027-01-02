<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationContact;
use App\Models\QuotationTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dynamic quotation builder: quotation type and header fields, row kinds, approver amount overrides,
 * saved Terms / Payment templates, saved contacts and the live PDF preview.
 */
class QuotationBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $role): User
    {
        return User::where('role_name', $role)->firstOrFail();
    }

    private function engineerLead(User $engineer): Lead
    {
        return Lead::where('assigned_engineer_id', $engineer->id)
            ->whereDoesntHave('quotations')
            ->first()
            ?? Lead::create([
                'lead_number' => 'LD-2026-9804',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Builder Unit Test Client LLC',
                'subject' => 'Fit-Out Scope',
                'branch_id' => $engineer->branch_id,
                'assigned_engineer_id' => $engineer->id,
                'created_by_id' => $engineer->id,
                'stage' => 'new',
                'status' => 'New',
            ]);
    }

    public function test_new_quotation_builder_prefills_client_and_contact_details_from_the_lead(): void
    {
        $engineer = $this->user('engineer');
        $lead = $this->engineerLead($engineer);

        $response = $this->actingAs($engineer)->get('/quotations/builder?lead='.$lead->id);

        $response->assertOk();
        $response->assertSee('name="client_company" maxlength="150" value="'.e($lead->company_name).'"', false);
        $response->assertSee('name="client_address" id="clientAddress"', false);
        $response->assertSeeInOrder([
            'Dubai, UAE',
            'Abu Dhabi, UAE',
            'Sharjah, UAE',
            'Ajman, UAE',
            'Ras Al Khaimah, UAE',
            'Fujairah, UAE',
            'Umm Al Quwain, UAE',
        ]);
        $response->assertDontSee('HEAD OFFICE');
        $response->assertSee('name="poc_name" id="pocName" maxlength="120" value="'.e($engineer->name).'"', false);
        $response->assertSee('name="poc_position" id="pocPosition" maxlength="120" value="Project Engineer"', false);

        // Mobile API builder-meta includes the same UAE Emirate address list
        $this->actingAs($engineer, 'sanctum')
            ->getJson('/api/v1/quotations/builder-meta?lead_id='.$lead->id)
            ->assertOk()
            ->assertJsonPath('defaults.client_address', 'Dubai, UAE')
            ->assertJsonPath('client_addresses', Quotation::CLIENT_ADDRESSES);
    }

    public function test_saving_stores_header_fields_and_totals_only_priced_rows(): void
    {
        $estimator = $this->user('estimation');
        $lead = Lead::where('stage', 'new')->firstOrFail();

        $response = $this->actingAs($estimator)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'quote_type' => 'section',
            'client_company' => 'ACME TRADING LLC',
            'client_address' => 'DUBAI',
            'pr_number' => 'PR-77',
            'site_visited_by' => 'Rahul',
            'project_title' => 'Office fit-out',
            'payment_terms' => '1. 100% Advance before starting the work.',
            'poc_name' => 'Rahul',
            'poc_position' => 'Site Engineer',
            'poc_phone' => '+971 50 000 0000',
            'vat_rate' => 0.05,
            'items' => [
                ['type' => 'section', 'description' => 'SCOPE OF WORK'],
                ['type' => 'item', 'pricing' => 'priced', 'description' => 'Gypsum partition', 'quantity' => 10, 'unit' => 'Sqm', 'unit_price' => 100],
                ['type' => 'item', 'pricing' => 'included', 'hide_pricing' => 1, 'description' => 'Site cleaning', 'quantity' => 1, 'unit' => 'Lsm', 'unit_price' => 500],
                ['type' => 'item', 'pricing' => 'excluded', 'description' => 'Authority fees', 'quantity' => 1, 'unit' => 'Lsm'],
                ['type' => 'note', 'description' => 'All works as per approved drawings.'],
            ],
        ]);

        $response->assertRedirect();
        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();
        $this->assertSame('section', $quote->quote_type);
        $this->assertSame('ACME TRADING LLC', $quote->client_company);
        $this->assertSame('PR-77', $quote->pr_number);
        $this->assertSame('Office fit-out', $quote->project_title);
        $this->assertSame('1. 100% Advance before starting the work.', $quote->payment_terms);
        $this->assertSame('Site Engineer', $quote->poc_position);
        $this->assertSame('+971 50 000 0000', $quote->poc_phone);

        $this->assertSame(1000.0, (float) $quote->subtotal);
        $this->assertSame(1050.0, (float) $quote->grand_total);

        $lines = $quote->lineItems()->orderBy('sort_order')->get();
        $this->assertSame(['section', 'item', 'item', 'item', 'note'], $lines->pluck('type')->all());
        $this->assertSame(['priced', 'priced', 'included', 'excluded', 'priced'], $lines->pluck('pricing')->all());
        $this->assertTrue($lines[2]->hide_pricing);
        $this->assertSame(0.0, (float) $lines[2]->total_amount);
        $this->assertSame(0.0, (float) $lines[2]->unit_price);
    }

    public function test_approver_can_override_a_line_amount(): void
    {
        $estimator = $this->user('estimation');
        $lead = Lead::where('stage', 'new')->firstOrFail();

        $this->actingAs($estimator)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Joinery package', 'quantity' => 3, 'unit' => 'Set', 'unit_price' => 1000, 'manual_amount' => 1, 'amount' => 2500],
            ],
        ])->assertRedirect();

        $line = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail()->lineItems()->firstOrFail();
        $this->assertTrue($line->manual_amount);
        $this->assertSame(2500.0, (float) $line->total_amount);
    }

    public function test_engineer_amount_override_is_ignored(): void
    {
        $engineer = $this->user('engineer');
        $lead = $this->engineerLead($engineer);

        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Joinery package', 'quantity' => 3, 'unit' => 'Set', 'unit_price' => 1000, 'manual_amount' => 1, 'amount' => 2500],
            ],
        ])->assertRedirect();

        $line = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail()->lineItems()->firstOrFail();
        $this->assertFalse($line->manual_amount);
        $this->assertSame(3000.0, (float) $line->total_amount);
    }

    public function test_engineer_autosave_keeps_an_approver_amount_while_qty_and_rate_are_unchanged(): void
    {
        $engineer = $this->user('engineer');
        $lead = $this->engineerLead($engineer);
        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Joinery package', 'quantity' => 3, 'unit' => 'Set', 'unit_price' => 1000],
            ],
        ]);
        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();
        $quote->lineItems()->update(['manual_amount' => true, 'total_amount' => 2500]); // an approver's earlier override

        $this->actingAs($engineer)->postJson("/quotations/{$quote->id}/autosave", [
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Joinery package (revised text)', 'quantity' => 3, 'unit' => 'Set', 'unit_price' => 1000, 'manual_amount' => 1, 'amount' => 2500],
            ],
        ])->assertOk();

        $this->assertSame(2500.0, (float) $quote->lineItems()->firstOrFail()->total_amount);
    }

    public function test_saving_a_template_under_an_existing_name_replaces_its_text(): void
    {
        $engineer = $this->user('engineer');
        QuotationTemplate::factory()->create(['kind' => 'terms', 'name' => 'Fit-out', 'body' => '1. Old']);

        $response = $this->actingAs($engineer)->postJson(route('quotation-templates.store'), [
            'kind' => 'terms', 'name' => 'Fit-out', 'body' => '1. New',
        ]);

        $response->assertOk();
        $response->assertJsonPath('template.body', '1. New');
        $this->assertSame(1, QuotationTemplate::where('kind', 'terms')->where('name', 'Fit-out')->count());
        $this->assertDatabaseHas('quotation_templates', ['kind' => 'terms', 'name' => 'Fit-out', 'body' => '1. New']);
    }

    public function test_template_kind_must_be_terms_or_payment(): void
    {
        $engineer = $this->user('engineer');

        $response = $this->actingAs($engineer)->postJson(route('quotation-templates.store'), [
            'kind' => 'other', 'name' => 'X', 'body' => '1. Text',
        ]);

        $response->assertJsonValidationErrors('kind');
        $this->assertDatabaseCount('quotation_templates', 0);
    }

    public function test_view_only_users_cannot_save_templates(): void
    {
        $accountant = $this->user('accountant');

        $response = $this->actingAs($accountant)->postJson(route('quotation-templates.store'), [
            'kind' => 'payment', 'name' => 'Advance', 'body' => '1. 100% Advance.',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('quotation_templates', 0);
    }

    public function test_only_the_author_or_an_approver_can_delete_a_template(): void
    {
        $engineer = $this->user('engineer');
        $estimator = $this->user('estimation');
        $template = QuotationTemplate::factory()->payment()->create(['created_by_id' => $estimator->id]);

        $this->actingAs($engineer)->deleteJson(route('quotation-templates.destroy', $template))->assertForbidden();
        $this->assertModelExists($template);

        $this->actingAs($estimator)->deleteJson(route('quotation-templates.destroy', $template))->assertOk();
        $this->assertModelMissing($template);
    }

    public function test_saved_contact_is_updated_by_name_and_deleted_by_its_author(): void
    {
        $engineer = $this->user('engineer');

        $this->actingAs($engineer)->postJson(route('quotation-contacts.store'), [
            'name' => 'Rahul', 'position' => 'Project Engineer', 'phone' => '050 111',
        ])->assertCreated();
        $response = $this->actingAs($engineer)->postJson(route('quotation-contacts.store'), [
            'name' => 'Rahul', 'position' => 'Site Engineer', 'phone' => '050 222',
        ]);

        $response->assertOk();
        $contact = QuotationContact::where('name', 'Rahul')->sole();
        $this->assertSame('Site Engineer', $contact->position);
        $this->assertSame('050 222', $contact->phone);

        $this->actingAs($engineer)->deleteJson(route('quotation-contacts.destroy', $contact))->assertOk();
        $this->assertModelMissing($contact);
    }

    public function test_preview_renders_an_unsaved_quotation_as_pdf_in_each_layout(): void
    {
        $engineer = $this->user('engineer');
        $lead = $this->engineerLead($engineer);

        foreach (array_keys(Quotation::TYPES) as $type) {
            $response = $this->actingAs($engineer)->post(route('quotations.preview-pdf'), [
                'lead_id' => $lead->id,
                'quote_type' => $type,
                'preview_output' => 'tax',
                'items' => [
                    ['type' => 'section', 'description' => 'PRELIMINARIES'],
                    ['description' => '<b>Mobilization</b><ul><li>Site setup</li></ul>', 'quantity' => 1, 'unit' => 'Lsm', 'unit_price' => 750],
                    ['pricing' => 'included', 'hide_pricing' => 1, 'description' => 'Cleaning', 'quantity' => 1, 'unit' => 'Lsm'],
                    ['type' => 'note', 'description' => 'Note line'],
                ],
            ]);

            $response->assertOk();
            $response->assertHeader('content-type', 'application/pdf');
        }

        $this->assertSame(0, Quotation::where('lead_id', $lead->id)->where('quote_number', 'DRAFT')->count());
    }

    public function test_phone_preview_shows_the_same_quotation_as_a_web_page(): void
    {
        $engineer = $this->user('engineer');
        $lead = $this->engineerLead($engineer);

        foreach (array_keys(Quotation::TYPES) as $type) {
            $payload = [
                'lead_id' => $lead->id,
                'quote_type' => $type,
                'on_screen' => 1,
                'terms_conditions' => 'Warranty: one year',
                'items' => [['description' => 'Mobilization', 'quantity' => 2, 'unit' => 'Lsm', 'unit_price' => 750]],
            ];

            $this->actingAs($engineer)->post(route('quotations.preview-pdf'), $payload + ['preview_output' => 'tax'])
                ->assertOk()
                ->assertHeader('content-type', 'text/html; charset=utf-8')
                ->assertSee('Mobilization')
                ->assertSee('1,575.00')
                ->assertSee('one year')
                ->assertDontSee(public_path(), false);

            $this->post(route('quotations.preview-pdf'), $payload + ['preview_output' => 'tech'])
                ->assertOk()
                ->assertSee('Mobilization')
                ->assertDontSee('1,575.00');
        }
    }

    public function test_preview_download_is_sent_as_an_attachment(): void
    {
        $estimator = $this->user('estimation');
        $quote = Quotation::firstOrFail();

        $response = $this->actingAs($estimator)->post(route('quotations.preview-pdf'), [
            'quotation_id' => $quote->id,
            'quote_type' => 'simple',
            'download' => 1,
        ]);

        $response->assertOk();
        $response->assertDownload("Quotation_{$quote->quote_number}_{$quote->output_type}.pdf");
    }

    public function test_preview_refuses_a_lead_outside_the_users_branch(): void
    {
        $engineer = $this->user('engineer');
        $otherLead = Lead::where('branch_id', '!=', $engineer->branch_id)->firstOrFail();

        $response = $this->actingAs($engineer)->post(route('quotations.preview-pdf'), ['lead_id' => $otherLead->id]);

        $response->assertNotFound();
    }

    public function test_pending_banner_only_asks_approvers_for_approval(): void
    {
        $engineer = $this->user('engineer');
        $estimator = $this->user('estimation');
        $quote = Quotation::where('prepared_by_id', $engineer->id)->first()
            ?? Quotation::where('branch_id', $engineer->branch_id)->firstOrFail();

        $quote->update(['status' => 'pending', 'prepared_by_id' => $engineer->id]);

        $this->actingAs($engineer)
            ->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->assertDontSee('This quotation is waiting for your approval.')
            ->assertSee('waiting for approval from Estimation');

        $this->actingAs($estimator)
            ->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->assertSee('This quotation is waiting for your approval.');
    }

    public function test_pending_quotation_is_read_only_for_engineer_and_editable_for_estimation_user(): void
    {
        $engineer = $this->user('engineer');
        $estimator = $this->user('estimation');
        $quote = Quotation::where('branch_id', $engineer->branch_id)->firstOrFail();
        $quote->update(['status' => 'pending', 'prepared_by_id' => $engineer->id]);

        // Submitting Engineer sees a locked read-only form
        $engineerHtml = $this->actingAs($engineer)
            ->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-readonly="1"', $engineerHtml);
        $this->assertStringContainsString('Read-only &mdash; Pending Approval', $engineerHtml);
        $this->assertStringContainsString('contenteditable="false"', $engineerHtml);
        $this->assertStringNotContainsString('contenteditable="true"', $engineerHtml);
        $this->assertStringNotContainsString('class="rte-bar"', $engineerHtml);
        $this->assertStringNotContainsString('onclick="addLineItemRow()"', $engineerHtml);
        $this->assertStringNotContainsString('onclick="addSubDescRow(this)"', $engineerHtml);
        $this->assertStringNotContainsString('id="attachmentInput"', $engineerHtml);
        $this->assertMatchesRegularExpression('/<input[^>]*name="client_company"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<textarea[^>]*id="technicalDescriptionInput"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<textarea[^>]*id="termsClauseInput"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<textarea[^>]*id="paymentClauseInput"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<input[^>]*name="poc_name"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<input[^>]*id="discountValue"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<input[^>]*id="vatPercent"[^>]*readonly/i', $engineerHtml);
        $this->assertMatchesRegularExpression('/<select[^>]*id="outputType"[^>]*aria-disabled="true"/i', $engineerHtml);

        // Estimation User can edit and save the engineer-submitted pending quotation before approving
        $estimatorHtml = $this->actingAs($estimator)
            ->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-readonly="0"', $estimatorHtml);
        $this->assertStringNotContainsString('Read-only &mdash; Pending Approval', $estimatorHtml);
        $this->assertStringContainsString('contenteditable="true"', $estimatorHtml);
        $this->assertStringContainsString('class="rte-bar"', $estimatorHtml);
        $this->assertStringContainsString('onclick="addLineItemRow()"', $estimatorHtml);
        $this->assertStringContainsString('Save Changes', $estimatorHtml);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="client_company"[^>]*readonly/i', $estimatorHtml);

        // Estimation User saves updated line items and price on the pending quotation
        $this->actingAs($estimator)
            ->put(route('quotations.update', $quote), [
                'validity_days' => 45,
                'output_type' => 'tax',
                'client_company' => 'Updated By Estimation',
                'items' => [
                    ['type' => 'item', 'description' => 'Revised Epoxy Scope', 'quantity' => 2, 'unit' => 'Sqm', 'unit_price' => 250],
                ],
            ])
            ->assertRedirect();

        $quote->refresh();
        $this->assertSame('pending', $quote->status);
        $this->assertSame('Updated By Estimation', $quote->client_company);
        $this->assertSame(500.0, (float) $quote->subtotal);

        // Draft quotations remain editable for the preparing engineer too
        $quote->update(['status' => 'draft']);
        $draftHtml = $this->actingAs($engineer)
            ->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-readonly="0"', $draftHtml);
        $this->assertStringContainsString('contenteditable="true"', $draftHtml);
        $this->assertStringContainsString('class="rte-bar"', $draftHtml);
        $this->assertStringContainsString('onclick="addLineItemRow()"', $draftHtml);
    }

    public function test_opened_quotations_stay_as_tabs_until_closed(): void
    {
        $estimator = $this->user('estimation');
        [$first, $second, $third] = Quotation::accessibleBy($estimator)->take(3)->get()->all();
        $this->actingAs($estimator);

        $this->get(route('quotations.builder', ['id' => $first->id]));
        $this->get(route('quotations.builder', ['id' => $second->id]));
        $this->get(route('quotations.builder', ['id' => $third->id]))
            ->assertOk()
            ->assertSeeInOrder([
                'href="'.route('quotations.builder', ['id' => $first->id]).'" role="tab"',
                'href="'.route('quotations.builder', ['id' => $second->id]).'" role="tab"',
                'href="'.route('quotations.builder', ['id' => $third->id]).'" role="tab"',
            ], false)
            ->assertSee(route('quotations.close-tab', $third))
            ->assertDontSee(route('quotations.close-tab', $first));

        // closing a background tab keeps the current quotation open
        $this->from(route('quotations.builder', ['id' => $third->id]))
            ->post(route('quotations.close-tab', $first), ['current' => $third->id])
            ->assertRedirect(route('quotations.builder', ['id' => $third->id]));

        $this->get(route('quotations.builder', ['id' => $third->id]))
            ->assertDontSee('href="'.route('quotations.builder', ['id' => $first->id]).'" role="tab"', false)
            ->assertSee('href="'.route('quotations.builder', ['id' => $second->id]).'" role="tab"', false);
    }

    public function test_closing_the_current_tab_opens_its_neighbour_and_the_last_one_returns_to_the_list(): void
    {
        $estimator = $this->user('estimation');
        [$first, $second] = Quotation::accessibleBy($estimator)->take(2)->get()->all();
        $this->actingAs($estimator);

        $this->get(route('quotations.builder', ['id' => $first->id]));
        $this->get(route('quotations.builder', ['id' => $second->id]));

        $this->post(route('quotations.close-tab', $second), ['current' => $second->id])
            ->assertRedirect(route('quotations.builder', ['id' => $first->id]));

        $this->post(route('quotations.close-tab', $first), ['current' => $first->id])
            ->assertRedirect(route('quotations.index'));
    }
}
