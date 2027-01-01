<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Models\QuotationLineItem;
use App\Models\User;
use App\Notifications\QuotationRejectedNotification;
use App\Services\DashboardService;
use App\Services\PdfService;
use App\Services\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_can_view_quotations_index_and_filter_tabs(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        // View index
        $response = $this->get('/quotations');
        $response->assertStatus(200);
        $response->assertSee('Quotations');
        $response->assertSee('QT-DXB-2026-001');

        // View pending tab
        $responsePending = $this->get('/quotations?tab=pending');
        $responsePending->assertStatus(200);
        $responsePending->assertSee('QT-DXB-2026-002');
    }

    public function test_can_open_quotation_builder(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        $quote = Quotation::first();

        $response = $this->get('/quotations/builder?id='.$quote->id);
        $response->assertStatus(200);
        $response->assertSee('Builder');
        $response->assertSee($quote->quote_number);
    }

    public function test_creating_quotation_from_lead_renders_builder(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $lead = Lead::where('assigned_engineer_id', $engineer->id)
            ->whereDoesntHave('quotations')
            ->first()
            ?? Lead::create([
                'lead_number' => 'LD-2026-9802',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Builder Fresh Client LLC',
                'subject' => 'Interior Scope',
                'branch_id' => $engineer->branch_id,
                'assigned_engineer_id' => $engineer->id,
                'created_by_id' => $engineer->id,
                'stage' => 'new',
                'status' => 'New',
            ]);
        $this->assertNotNull($lead);

        $response = $this->get('/quotations/builder?lead='.$lead->id);
        $response->assertStatus(200);
        $response->assertSee($lead->lead_number);
        $response->assertSee($lead->company_name);
        $response->assertDontSee('Lead Status');
    }

    public function test_builder_with_lead_redirects_to_existing_draft_quotation(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer);

        $lead = Lead::where('assigned_engineer_id', $engineer->id)
            ->whereHas('quotations', fn ($q) => $q->where('status', 'draft'))
            ->firstOrFail();
        $draft = $lead->quotations()->where('status', 'draft')->latest('id')->firstOrFail();

        $this->get('/quotations/builder?lead='.$lead->id)
            ->assertRedirect(route('quotations.builder', ['id' => $draft->id]));
    }

    public function test_pending_quotation_builder_renders_request_revision_modal(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'pending')->firstOrFail();

        $response = $this->get('/quotations/builder?id='.$quote->id);

        $response->assertOk();
        $response->assertSee('onclick="openRejectModal()"', false);
        $response->assertSee('Return '.$quote->quote_number.' for revision?');
        $response->assertSee('Reason');
        $response->assertSee('Request Revision');
        $response->assertSee('onclick="openApproveModal()"', false);
        $response->assertSee('Approve '.$quote->quote_number.'?');
        $response->assertSee('Grand total <b>AED '.number_format($quote->grand_total, 2).'</b>', false);
        $response->assertSee('Once approved the quotation can be sent to the customer.');
    }

    public function test_sent_quotation_builder_renders_award_confirmation_modal(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'sent')->firstOrFail();

        $response = $this->get('/quotations/builder?id='.$quote->id);

        $response->assertOk();
        $response->assertSee('onclick="openAwardModal()"', false);
        $response->assertSee('Mark quotation as awarded?');
        $response->assertSee('Quote <b>#'.$quote->quote_number.'</b>', false);
        $response->assertSee('AED '.number_format($quote->grand_total, 2));
        $response->assertSee('Project creation becomes available.');
        $response->assertSee('Mark as Awarded');
        $response->assertSee(route('quotations.award', $quote), false);
    }

    public function test_builder_redirects_to_lead_creation_when_no_leads_exist(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        // Clear leads and quotations in test DB
        Quotation::query()->delete();
        Lead::query()->delete();

        $response = $this->get('/quotations/builder');
        $response->assertRedirect(route('leads.index', ['new' => 1]));
        $response->assertSessionHas('toast_info');
    }

    public function test_create_draft_quotation_and_autosave(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        $lead = Lead::where('stage', 'new')->first();

        // 1. Create quotation via store
        $response = $this->post('/quotations', [
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'discount_type' => 'amt',
            'discount_value' => 1000.00,
            'technical_description' => 'Acoustic wall panelling specification test',
            'items' => [
                [
                    'description' => 'Fabric wrapped acoustic panel 1200x600mm',
                    'quantity' => 100,
                    'unit' => 'm²',
                    'unit_price' => 250.00,
                ],
                [
                    'description' => 'Anodized aluminium edge trims',
                    'quantity' => 50,
                    'unit' => 'm',
                    'unit_price' => 40.00,
                ],
            ],
        ]);

        $response->assertRedirect();

        $createdQuote = Quotation::where('lead_id', $lead->id)->latest('id')->first();
        $this->assertNotNull($createdQuote);
        $this->assertEquals(2, $createdQuote->lineItems()->count());

        // Subtotal = (100 * 250) + (50 * 40) = 25000 + 2000 = 27000
        // Discount = 1000 => Taxable = 26000
        // VAT 5% = 1300 => Grand total = 27300
        $this->assertEquals(27000.00, (float) $createdQuote->subtotal);
        $this->assertEquals(1000.00, (float) $createdQuote->discount_amount);
        $this->assertEquals(26000.00, (float) $createdQuote->taxable_amount);
        $this->assertEquals(1300.00, (float) $createdQuote->vat_amount);
        $this->assertEquals(27300.00, (float) $createdQuote->grand_total);

        // 2. Test autosave endpoint
        $autosaveResponse = $this->postJson("/quotations/{$createdQuote->id}/autosave", [
            'discount_type' => 'amt',
            'discount_value' => 2000.00,
            'output_type' => 'tax',
            'items' => [
                [
                    'description' => 'Fabric wrapped acoustic panel 1200x600mm',
                    'quantity' => 100,
                    'unit' => 'm²',
                    'unit_price' => 250.00,
                ],
            ],
        ]);

        $autosaveResponse->assertStatus(200);
        $autosaveResponse->assertJson(['success' => true]);

        $freshQuote = $createdQuote->fresh();
        // Subtotal = 25000, Discount = 2000 => Taxable = 23000 => VAT = 1150 => Grand Total = 24150
        $this->assertEquals(25000.00, (float) $freshQuote->subtotal);
        $this->assertEquals(2000.00, (float) $freshQuote->discount_amount);
        $this->assertEquals(23000.00, (float) $freshQuote->taxable_amount);
        $this->assertEquals(1150.00, (float) $freshQuote->vat_amount);
        $this->assertEquals(24150.00, (float) $freshQuote->grand_total);
    }

    public function test_creating_quotation_auto_saves_via_json_store_and_returns_linkable_endpoints(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $lead = Lead::where('assigned_engineer_id', $engineer->id)
            ->whereDoesntHave('quotations')
            ->first()
            ?? Lead::create([
                'lead_number' => 'LD-2026-9803',
                'lead_date' => now()->toDateString(),
                'company_name' => 'JSON Store Fresh Client LLC',
                'subject' => 'Partition Scope',
                'branch_id' => $engineer->branch_id,
                'assigned_engineer_id' => $engineer->id,
                'created_by_id' => $engineer->id,
                'stage' => 'new',
                'status' => 'New',
            ]);
        $this->assertNotNull($lead);

        $storeResponse = $this->postJson(route('quotations.store'), [
            'lead_id' => $lead->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                [
                    'description' => 'Gypsum partition wall',
                    'quantity' => 10,
                    'unit' => 'm²',
                    'unit_price' => 120,
                ],
            ],
        ]);

        $storeResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'quote_id',
                'quote_number',
                'autosave_url',
                'update_url',
                'saved_at',
            ]);

        $quoteId = $storeResponse->json('quote_id');
        $this->assertDatabaseHas('quotations', [
            'id' => $quoteId,
            'lead_id' => $lead->id,
            'status' => 'draft',
        ]);
    }

    public function test_grouped_descriptions_keep_one_shared_amount_when_saved_edited_and_printed(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);
        $lead = Lead::where('stage', 'new')->first();

        $this->post('/quotations', [
            'lead_id' => $lead->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Mobilization and demobilization', 'quantity' => 1, 'unit' => 'LSM', 'unit_price' => 3000],
                ['type' => 'subdesc', 'description' => 'TARKHEES approval for slab cutting'],
                ['type' => 'subdesc', 'description' => 'Additional description 3'],
                ['type' => 'subdesc', 'description' => 'Additional description 4'],
                ['description' => 'Independent item', 'quantity' => 2, 'unit' => 'EA', 'unit_price' => 250],
            ],
        ])->assertRedirect();

        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();
        $this->assertSame(3, $quote->lineItems->where('type', 'subdesc')->count());
        $this->assertSame(['item', 'subdesc', 'subdesc', 'subdesc', 'item'], $quote->lineItems->pluck('type')->all());
        $this->assertEquals(3500.00, (float) $quote->subtotal);
        $this->assertEquals(3675.00, (float) $quote->grand_total);

        $this->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->assertSee('rowspan="4"', false);

        $this->get(route('quotations.document', $quote))
            ->assertOk()
            ->assertSee('rowspan="4"', false)
            ->assertSee('Additional description 4')
            ->assertSee('3,000.00')
            ->assertSee('500.00');

        $branch = $quote->branch;
        foreach (['format_1' => 'tax', 'format_2' => 'notax', 'format_3' => 'tech'] as $format => $mode) {
            $branch->forceFill(['quote_format' => $format])->save();
            $pdf = $this->get(route('quotations.pdf', ['quotation' => $quote, 'output' => $mode]));
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }

        $this->postJson(route('quotations.autosave', $quote), [
            'items' => [
                ['description' => 'Updated mobilization scope', 'quantity' => 1, 'unit' => 'LSM', 'unit_price' => 3000],
                ['type' => 'subdesc', 'description' => 'Retained additional description'],
                ['description' => 'Independent item', 'quantity' => 2, 'unit' => 'EA', 'unit_price' => 250],
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $quote->refresh();
        $this->assertSame(1, $quote->lineItems->where('type', 'subdesc')->count());
        $this->assertEquals(3500.00, (float) $quote->subtotal);
        $this->assertEquals(3675.00, (float) $quote->grand_total);

        $this->get(route('quotations.document', $quote))
            ->assertOk()
            ->assertSee('rowspan="2"', false)
            ->assertSee('Updated mobilization scope')
            ->assertDontSee('Additional description 4');

        $this->postJson(route('quotations.autosave', $quote), [
            'items' => [
                ['description' => 'Single-description group', 'quantity' => 1, 'unit' => 'LSM', 'unit_price' => 3000],
            ],
        ])->assertOk();

        $quote->refresh();
        $this->assertSame(0, $quote->lineItems->where('type', 'subdesc')->count());
        $this->assertEquals(3000.00, (float) $quote->subtotal);
        $this->get(route('quotations.document', $quote))
            ->assertOk()
            ->assertSee('rowspan="1"', false)
            ->assertSee('Single-description group');
    }

    public function test_clone_quotation_duplicates_line_items_with_new_number(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        $original = Quotation::where('status', 'draft')->with('lineItems')->first();
        $originalLineCount = $original->lineItems->count();

        $response = $this->post("/quotations/{$original->id}/clone");
        $response->assertRedirect();

        $clone = Quotation::latest('id')->first();
        $this->assertNull($clone->quote_number);
        $this->assertNotEquals($original->quote_number, $clone->quote_number);
        $this->assertEquals('draft', $clone->status);
        $this->assertEquals($originalLineCount, $clone->lineItems()->count());
    }

    public function test_clone_quotation_for_different_target_lead(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        $original = Quotation::where('status', 'draft')->with('lineItems')->first();
        $targetLead = Lead::where('id', '!=', $original->lead_id)->first();

        $response = $this->post("/quotations/{$original->id}/clone", [
            'lead_id' => $targetLead->id,
        ]);
        $response->assertRedirect();

        $clone = Quotation::latest('id')->first();
        $this->assertEquals($targetLead->id, $clone->lead_id);
        $this->assertEquals($targetLead->branch_id, $clone->branch_id);
        $this->assertNull($clone->quote_number);
        $this->assertNotEquals($original->quote_number, $clone->quote_number);
        $this->assertEquals('draft', $clone->status);
        $this->assertEquals($original->lineItems->count(), $clone->lineItems()->count());
    }

    public function test_send_quotation_offers_the_share_modes_and_the_email_is_optional(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $quote = Quotation::where('status', 'draft')->firstOrFail();
        $quote->update(['status' => 'approved']);

        $this->actingAs($superAdmin)->get("/quotations/builder?id={$quote->id}")
            ->assertOk()
            ->assertSeeInOrder(['>Gmail</option>', '>Domain Email (Info)</option>', '>Client Portal</option>', '>Tender Submission (Physical)</option>', '>WhatsApp</option>'], false)
            ->assertDontSee('>Direct Download</option>', false);

        // a mode outside the list or a malformed email is refused
        $this->post(route('quotations.send', $quote), ['share_mode' => 'Fax'])->assertSessionHasErrors('share_mode');
        $this->post(route('quotations.send', $quote), ['share_mode' => 'Gmail', 'recipient' => 'not-an-email'])->assertSessionHasErrors('recipient');
        $this->assertSame('approved', $quote->fresh()->status);

        // sent through the client portal with no email
        $this->post(route('quotations.send', $quote), ['share_mode' => 'Client Portal', 'recipient' => ''])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('sent', $quote->fresh()->status);
        $this->assertDatabaseHas('quotation_histories', [
            'quotation_id' => $quote->id,
            'action' => 'sent',
            'text' => "Quotation {$quote->quote_number} sent via Client Portal",
        ]);
    }

    public function test_full_quotation_approval_workflow(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $estimator = User::where('role_name', 'estimation')->first();

        $quote = Quotation::where('status', 'draft')->first();
        $lead = $quote->lead;

        // 1. Submit for approval
        $this->actingAs($estimator);
        $submitResponse = $this->post("/quotations/{$quote->id}/submit");
        $submitResponse->assertRedirect();
        $this->assertEquals('pending', $quote->fresh()->status);
        $this->assertEquals('Pending Approval', $lead->fresh()->status);

        // 2. Approve quotation
        $this->actingAs($superAdmin);
        $approveResponse = $this->post("/quotations/{$quote->id}/approve");
        $approveResponse->assertRedirect();
        $this->assertEquals('approved', $quote->fresh()->status);
        $this->assertEquals('Approved', $lead->fresh()->status);
        $this->assertEquals($superAdmin->id, $quote->fresh()->approved_by_id);

        // 3. Send quotation to customer
        $sendResponse = $this->post("/quotations/{$quote->id}/send");
        $sendResponse->assertRedirect();
        $this->assertEquals('sent', $quote->fresh()->status);

        // Verify Lead status transitioned to Closed (engineer cannot see anymore)
        $this->assertEquals('sent', $lead->fresh()->stage);
        $this->assertEquals('Closed', $lead->fresh()->status);

        // 4. Customer awards quotation
        $awardResponse = $this->post("/quotations/{$quote->id}/award");
        $awardResponse->assertRedirect();
        $this->assertEquals('awarded', $quote->fresh()->status);
        $this->assertNotNull($quote->fresh()->award_date);

        // Verify Lead status transitioned to Won
        $this->assertEquals('awarded', $lead->fresh()->stage);
        $this->assertEquals('Won', $lead->fresh()->status);
    }

    public function test_reject_quotation_requires_reason(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'pending')->first();

        // Without reason -> validation error
        $responseFail = $this->post("/quotations/{$quote->id}/reject", []);
        $responseFail->assertSessionHasErrors('reason');

        // With reason -> rejected
        $responseOk = $this->post("/quotations/{$quote->id}/reject", [
            'reason' => 'Gross margin is below 18%. Please revise material costs with supplier.',
        ]);
        $responseOk->assertRedirect();
        $this->assertEquals('rejected', $quote->fresh()->status);
        $this->assertEquals('Gross margin is below 18%. Please revise material costs with supplier.', $quote->fresh()->rejection_reason);
        $this->assertEquals('Revision Req.', $quote->fresh()->lead?->statusLabel());
        $this->assertEquals('red', $quote->fresh()->lead?->statusTone());
    }

    public function test_pdf_export_for_all_three_branch_formats(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator);

        // Format 1 (Dubai Branch)
        $quoteDxb = Quotation::where('branch_id', 1)->first();
        if ($quoteDxb) {
            $response = $this->get("/quotations/{$quoteDxb->id}/pdf");
            $response->assertStatus(200);
            $response->assertHeader('content-type', 'application/pdf');
        }

        // Format 2 (Abu Dhabi Branch)
        $quoteAuh = Quotation::where('branch_id', 2)->first();
        if ($quoteAuh) {
            $response = $this->get("/quotations/{$quoteAuh->id}/pdf");
            $response->assertStatus(200);
            $response->assertHeader('content-type', 'application/pdf');
        }

        // Format 3 (Sharjah Branch)
        $quoteShj = Quotation::where('branch_id', 3)->first();
        if ($quoteShj) {
            $response = $this->get("/quotations/{$quoteShj->id}/pdf");
            $response->assertStatus(200);
            $response->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_mobile_api_quotation_endpoints(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $token = $estimator->createToken('flutter-test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/quotations');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => ['id', 'quote_number', 'status', 'grand_total', 'lead'],
                ],
            ],
        ]);
    }

    public function test_reopen_approved_quotation_moves_to_draft(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'draft')->first();
        $quote->update([
            'status' => 'approved',
            'approved_by_id' => $superAdmin->id,
        ]);

        $response = $this->post("/quotations/{$quote->id}/reopen", [
            'reason' => 'Client requested adjustment to line item 1 quantities',
        ]);
        $response->assertRedirect("/quotations/builder?id={$quote->id}");

        $quote->refresh();
        $this->assertEquals('draft', $quote->status);
        $this->assertNull($quote->approved_by_id);

        $history = $quote->histories()->where('action', 'reopened')->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('Client requested adjustment', $history->text);
    }

    public function test_reopening_quotation_accepts_and_shares_revised_scope_documents(): void
    {
        Storage::fake('public');
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'draft')->first();
        $quote->update([
            'status' => 'approved',
            'approved_by_id' => $superAdmin->id,
        ]);

        $this->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->assertSee('Revised scope documents')
            ->assertSeeInOrder(['Reason for edit', 'Revised scope documents', 'Assign to'])
            ->assertSee('name="revised_scope_documents[]"', false)
            ->assertSee('id="revisedScopeDocuments" name="revised_scope_documents[]" type="file" multiple data-plain', false);

        $response = $this->post(route('quotations.reopen', $quote), [
            'reason' => 'Updated drawings and scope',
            'revised_scope_documents' => [
                UploadedFile::fake()->create('revised-scope.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('revised-drawing.dwg', 100, 'application/acad'),
            ],
        ]);

        $response->assertRedirect(route('quotations.builder', ['id' => $quote->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame('draft', $quote->fresh()->status);
        $this->assertDatabaseCount('quotation_attachments', 2);

        foreach (['revised-scope.pdf', 'revised-drawing.dwg'] as $fileName) {
            $attachment = QuotationAttachment::where('quotation_id', $quote->id)
                ->where('file_name', $fileName)
                ->firstOrFail();
            Storage::disk('public')->assertExists($attachment->file_path);
        }

        $this->get(route('quotations.builder', ['id' => $quote->id]))
            ->assertOk()
            ->assertSee('revised-scope.pdf')
            ->assertSee('revised-drawing.dwg');
    }

    public function test_reopening_quotation_rejects_unsupported_scope_documents(): void
    {
        Storage::fake('public');
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'draft')->first();
        $quote->update([
            'status' => 'approved',
            'approved_by_id' => $superAdmin->id,
        ]);

        $this->post(route('quotations.reopen', $quote), [
            'reason' => 'Updated drawings and scope',
            'revised_scope_documents' => [
                UploadedFile::fake()->create('script.exe', 100, 'application/x-msdownload'),
            ],
        ])->assertSessionHasErrors(['revised_scope_documents.0']);

        $this->assertSame('approved', $quote->fresh()->status);
        $this->assertDatabaseCount('quotation_attachments', 0);
    }

    public function test_reopen_sent_quotation_increments_revision_number(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $quote = Quotation::where('status', 'draft')->first();
        $originalNumber = $quote->quote_number;
        $quote->update([
            'status' => 'sent',
        ]);

        // First edit after sending -> keeps original as 'sent' and creates _R1 as 'draft'
        $response = $this->post("/quotations/{$quote->id}/reopen", [
            'reason' => 'Revised pricing agreed after client meeting',
        ]);

        $rev1 = Quotation::where('quote_number', "{$originalNumber}_R1")->firstOrFail();
        $response->assertRedirect("/quotations/builder?id={$rev1->id}");
        $this->assertEquals('draft', $rev1->status);
        $this->assertEquals('sent', $quote->fresh()->status);
        $this->assertEquals($originalNumber, $quote->fresh()->quote_number);

        // Submit, approve, send R1
        $rev1->update(['status' => 'sent']);

        // Second edit after sending -> keeps _R1 as 'sent' and creates _R2 as 'draft'
        $response2 = $this->post("/quotations/{$rev1->id}/reopen", [
            'reason' => 'Second revision requested by client',
        ]);

        $rev2 = Quotation::where('quote_number', "{$originalNumber}_R2")->firstOrFail();
        $response2->assertRedirect("/quotations/builder?id={$rev2->id}");
        $this->assertEquals('draft', $rev2->status);
        $this->assertEquals('sent', $rev1->fresh()->status);

        // All versions appear in the quotations list
        $indexRes = $this->get(route('quotations.index'));
        $indexRes->assertOk();
        $indexRes->assertSee($originalNumber);
        $indexRes->assertSee("{$originalNumber}_R1");
        $indexRes->assertSee("{$originalNumber}_R2");
    }

    public function test_estimation_user_can_view_approve_button_and_approve_pending_quotation(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $branch = Branch::first();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $lead = Lead::where('branch_id', $branch->id)->first();
        $quote = Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber(),
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'pending',
            'subtotal' => 1000,
            'vat_amount' => 50,
            'grand_total' => 1050,
        ]);

        $this->actingAs($estimator);

        $viewResponse = $this->get("/quotations/builder?id={$quote->id}");
        $viewResponse->assertOk();
        $viewResponse->assertSee('openApproveModal()', false);
        $viewResponse->assertSee('openRejectModal()', false);
        $viewResponse->assertSee('Approve');
        $viewResponse->assertSee('Reject');

        $approveResponse = $this->post("/quotations/{$quote->id}/approve");
        $approveResponse->assertRedirect();

        $quote->refresh();
        $this->assertEquals('approved', $quote->status);
        $this->assertEquals($estimator->id, $quote->approved_by_id);
    }

    public function test_quotation_document_and_builder_preview_render_quotation_and_lead_details(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $branch = Branch::first();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $engineer = User::where('role_name', 'engineer')->first();

        $lead = Lead::create([
            'lead_number' => Lead::nextLeadNumber(),
            'branch_id' => $branch->id,
            'company_name' => 'Manohar',
            'customer_name' => 'Manohar',
            'contact_person' => 'Manohar',
            'phone' => '9645143506',
            'email' => 'manoharan@gmail.com',
            'rfq_number' => '27/96',
            'subject' => 'Renovation Project',
            'assigned_engineer_id' => $engineer->id,
            'status' => 'new',
            'created_by_id' => $estimator->id,
        ]);

        $quote = Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber(),
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $engineer->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'technical_description' => 'aishhhh',
            'terms_conditions' => "1. 50% Advance payment with confirmed Purchase Order.\n2. 40% Progressive payment against delivery and installation.",
            'status' => 'sent',
            'subtotal' => 1000,
            'vat_amount' => 50,
            'grand_total' => 1050,
        ]);

        $this->actingAs($estimator);

        // Verify document route renders technical description & lead contact info even in default 'tax' mode
        $docResponse = $this->get(route('quotations.document', ['quotation' => $quote->id, 'mode' => 'tax']));
        $docResponse->assertOk();
        $docResponse->assertSee('Manohar');
        $docResponse->assertSee('27/96');
        $docResponse->assertSee('9645143506');
        $docResponse->assertSee('manoharan@gmail.com');
        $docResponse->assertSee('TECHNICAL DESCRIPTION &amp; SCOPE OF WORK:', false);
        $docResponse->assertSee('aishhhh');
        $docResponse->assertSee('1. 50% Advance payment with confirmed Purchase Order.');

        // Verify builder view contains the quote data and preview template hooks
        $builderResponse = $this->get("/quotations/builder?id={$quote->id}");
        $builderResponse->assertOk();
        $builderResponse->assertSee('aishhhh');
        $builderResponse->assertSee('1. 50% Advance payment with confirmed Purchase Order.');
        $builderResponse->assertSee('id="pdfPreviewFrame"', false);
        $builderResponse->assertSee(route('quotations.preview-pdf'), false);
    }

    public function test_pdf_rows_without_figures_merge_into_the_item_above_column_by_column(): void
    {
        $quote = Quotation::firstOrFail();
        $quote->update(['quote_type' => 'section', 'technical_description' => "Remove old tiles.\nLay new <porcelain> tiles."]);
        $quote->lineItems()->delete();
        $quote->lineItems()->create(['sort_order' => 1, 'type' => 'item', 'description' => 'Supply works', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 100, 'total_amount' => 100]);
        $quote->lineItems()->create(['sort_order' => 2, 'type' => 'note', 'description' => 'Site access by client', 'quantity' => 0, 'unit' => '', 'unit_price' => 0, 'total_amount' => 0]);
        $quote->lineItems()->create(['sort_order' => 4, 'type' => 'item', 'pricing' => 'priced', 'description' => 'Left blank', 'quantity' => 0, 'unit' => '', 'unit_price' => 0, 'total_amount' => 0]);
        // formatted text from the old editor, with a code escaped twice inside it
        $old = $quote->lineItems()->create(['sort_order' => 3, 'type' => 'item', 'description' => 'placeholder', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 5, 'total_amount' => 5]);
        $old->newQuery()->whereKey($old->id)->update(['description' => '<b>Paint &amp;amp; primer</b>']);
        $quote = $quote->fresh(['lead', 'branch', 'lineItems']);

        $html = view('quotations.pdf.standard', [
            'quote' => $quote, 'lead' => $quote->lead, 'branch' => $quote->branch, 'items' => $quote->lineItems,
            'outputMode' => 'tax', 'quoteType' => 'section',
        ])->render();

        $noteRow = preg_match('#Site access by client\s*</td>(.*?)</tr>#s', $html, $match) ? $match[1] : '';
        // the item's Qty, Unit, Rate and Price cells span down over the empty row, which prints none of its own
        $this->assertMatchesRegularExpression('#Supply works\s*</td>\s*<td class="c" rowspan=2>1</td>\s*<td class="c" rowspan=2>Nos</td>#', $html);
        $this->assertStringNotContainsString('<td', $noteRow);
        $this->assertMatchesRegularExpression('#Left blank\s*</td>\s*</tr>#', $html);
        $this->assertStringContainsString('<b>Paint &amp; primer</b>', $html);
        // the technical description prints in its own box, line by line and escaped
        $this->assertStringContainsString('TECHNICAL DESCRIPTION &amp; SCOPE OF WORK:', $html);
        $this->assertStringContainsString('Remove old tiles.<br />', $html);
        $this->assertStringContainsString('Lay new &lt;porcelain&gt; tiles.', $html);
    }

    public function test_empty_qty_and_price_boxes_save_as_zero_and_unit_none_saves_no_unit(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $lead = Lead::where('stage', 'new')->firstOrFail();

        $this->actingAs($estimator)->post('/quotations', [
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Priced later', 'quantity' => '', 'unit' => '', 'unit_price' => '150'],
                ['description' => 'Wall tiling', 'quantity' => '4', 'unit' => 'Sqm', 'unit_price' => '10'],
            ],
        ])->assertRedirect();

        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();
        $lines = $quote->lineItems()->orderBy('sort_order')->get();
        $this->assertEquals(0, (float) $lines[0]->quantity);
        $this->assertSame('', $lines[0]->unit);
        $this->assertEquals(0, (float) $lines[0]->total_amount);
        $this->assertSame('Sqm', $lines[1]->unit);
        $this->assertEquals(40.00, (float) $quote->subtotal);

        // the builder shows the zero quantity as an empty box and the unit as "None"
        $this->get("/quotations/builder?id={$quote->id}")
            ->assertOk()
            ->assertSee('placeholder="0"', false)
            ->assertDontSee('value="0" placeholder="0"', false);

        // the printed quotation leaves Qty and Unit blank for that row
        $quote->update(['quote_type' => 'section']);
        $quote = $quote->fresh(['lead', 'branch', 'lineItems']);
        $html = view('quotations.pdf.standard', [
            'quote' => $quote, 'lead' => $quote->lead, 'branch' => $quote->branch, 'items' => $quote->lineItems,
            'outputMode' => 'tax', 'quoteType' => 'section',
        ])->render();
        $this->assertMatchesRegularExpression('#Priced later\s*</td>\s*<td class="c"></td>\s*<td class="c"></td>#', $html);
        $this->assertMatchesRegularExpression('#Wall tiling\s*</td>\s*<td class="c">4</td>\s*<td class="c">Sqm</td>#', $html);
    }

    public function test_pdf_address_band_is_drawn_on_the_last_page_instead_of_adding_a_page(): void
    {
        $quote = Quotation::with(['lead', 'branch'])->firstOrFail();
        $quote->quote_type = 'multiple';
        $quote->poc_name = 'Ali Khan';
        $quote->poc_position = 'Project Engineer';
        $quote->poc_phone = '+971 50 333 4455';
        $quote->setRelation('lineItems', collect([
            new QuotationLineItem(['type' => 'item', 'pricing' => 'priced', 'description' => 'Wall tiling', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 100, 'total_amount' => 100]),
        ]));

        $pdf = app(PdfService::class)->quotationPdf($quote, 'tax')->output();

        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $pdf, $streams);
        $pages = collect($streams[1])->map(fn (string $stream) => @gzuncompress($stream))->filter();
        $this->assertTrue($pages->contains(fn (string $page) => str_contains($page, 'POINT OF CONTACT') && str_contains($page, 'Office No. 05')));
        $this->assertFalse($pages->contains(fn (string $page) => str_contains($page, 'Page Continues')));
        // the band sits at the bottom of the page (PDF y runs up from the bottom edge), not right under the content
        $this->assertSame(1, preg_match('#BT [\d.]+ ([\d.]+) Td[^\n]*Office No\. 05#', $pages->implode("\n"), $band));
        $this->assertLessThan(30, (float) $band[1]);
    }

    public function test_pdf_long_item_description_starts_under_the_header_and_continues_on_the_next_pages(): void
    {
        $quote = Quotation::with(['lead', 'branch'])->firstOrFail();
        $quote->quote_type = 'multiple';
        $description = "FirstLine\n".str_repeat("Supply and installation of polycarbonate sheets\n", 120).'LastLine';
        $quote->setRelation('lineItems', collect([
            new QuotationLineItem(['type' => 'item', 'pricing' => 'priced', 'description' => $description, 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 100, 'total_amount' => 100]),
            new QuotationLineItem(['type' => 'item', 'pricing' => 'priced', 'description' => 'ShortItem', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 100, 'total_amount' => 100]),
        ]));

        $pdf = app(PdfService::class)->quotationPdf($quote, 'tax')->output();

        preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $pdf, $streams);
        $pages = collect($streams[1])->map(fn (string $stream) => @gzuncompress($stream))->filter();
        $this->assertTrue($pages->contains(fn (string $page) => str_contains($page, 'CLIENT DETAILS') && str_contains($page, 'FirstLine')));
        // the end of the description is printed too, followed by the next item
        $this->assertTrue($pages->contains(fn (string $page) => str_contains($page, 'LastLine') && str_contains($page, 'ShortItem')));
        // one footer for the whole quotation
        $this->assertSame(1, substr_count($pages->implode(''), 'Office No. 05'));
    }

    public function test_pdf_pulls_a_small_spill_over_back_instead_of_printing_a_nearly_empty_page(): void
    {
        $service = app(PdfService::class);
        $normalLayout = new \ReflectionMethod($service, 'renderStandardQuotation');
        $quote = Quotation::with(['lead', 'branch'])->firstOrFail();
        $quote->quote_type = 'multiple';
        $quote->poc_name = 'Ali Khan';
        $quote->poc_position = 'Project Engineer';
        $quote->poc_phone = '+971 50 333 4455';
        $quote->setRelation('lineItems', collect(range(1, 8))->map(fn (int $i) => new QuotationLineItem(['type' => 'item', 'pricing' => 'priced', 'description' => "Item {$i}", 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 100, 'total_amount' => 100])));

        // add scope lines until the normal layout just spills onto a second page
        for ($lines = 1; $lines <= 60; $lines++) {
            $quote->technical_description = implode("\n", array_map(fn (int $i) => "Scope line {$i}", range(1, $lines)));
            $data = ['quote' => $quote, 'lead' => $quote->lead, 'branch' => $quote->branch, 'items' => $quote->lineItems, 'outputMode' => 'tax', 'quoteType' => 'multiple'];
            [, $pages] = $normalLayout->invoke($service, $data, false);
            if ($pages === 2) {
                break;
            }
        }
        $this->assertSame(2, $pages);

        $this->assertSame(1, $service->quotationPdf($quote, 'tax')->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_line_item_unit_is_a_dropdown_and_keeps_an_older_unit(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $quote = Quotation::where('status', 'draft')->firstOrFail();
        $quote->lineItems()->delete();
        $quote->lineItems()->create(['sort_order' => 1, 'type' => 'item', 'description' => 'Floor tiling', 'quantity' => 2, 'unit' => 'M²', 'unit_price' => 10, 'total_amount' => 20]);
        $quote->lineItems()->create(['sort_order' => 2, 'type' => 'item', 'description' => 'Skirting', 'quantity' => 1, 'unit' => 'Mtr', 'unit_price' => 5, 'total_amount' => 5]);

        $builder = $this->actingAs($estimator)->get("/quotations/builder?id={$quote->id}");
        $builder->assertOk()
            ->assertSee('<select class="li-in li-unit"', false)
            ->assertSeeInOrder(['<option value="" >None</option>', '>Nos</option>', '>Sqm</option>', '>M²</option>', '>Lsm</option>', '>M³</option>'], false)
            ->assertSee('<option value="M²" selected>', false)
            ->assertSee('<option value="Mtr" selected>', false);

        $this->get(route('quotations.document', ['quotation' => $quote->id, 'mode' => 'tax']))
            ->assertOk()
            ->assertSee('M²');
    }

    public function test_item_description_prints_real_characters_instead_of_html_codes(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $quote = Quotation::firstOrFail();
        $quote->lineItems()->delete();

        // saved through the model: the codes become the characters they stand for
        $saved = $quote->lineItems()->create(['sort_order' => 1, 'type' => 'item', 'description' => 'Tiles &amp; grout&nbsp;supply', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 0, 'total_amount' => 0]);
        $this->assertSame('Tiles & grout supply', $saved->fresh()->getRawOriginal('description'));

        // an older save still holding the codes (even escaped twice) prints cleanly too
        $old = $quote->lineItems()->create(['sort_order' => 2, 'type' => 'item', 'description' => 'placeholder', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 0, 'total_amount' => 0]);
        $old->newQuery()->whereKey($old->id)->update(['description' => 'Paint ;&nbsp; &amp;amp;nbsp;primer &lt;b&gt;']);

        $this->actingAs($estimator)
            ->get(route('quotations.document', ['quotation' => $quote->id, 'mode' => 'tax']))
            ->assertOk()
            ->assertSee('Tiles &amp; grout supply', false)
            ->assertSee('Paint ;   primer &lt;b&gt;', false)
            ->assertDontSee('&amp;nbsp;', false);
    }

    public function test_terms_and_payment_clauses_are_renumbered_when_one_is_removed(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $lead = Lead::where('stage', 'new')->firstOrFail();

        $this->actingAs($estimator)->post('/quotations', [
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'terms_conditions' => "1. Permits by client.\n3. Water by client.\n4) Valid for 30 days.\nNote: prices in AED.",
            'payment_terms' => "2. 50% advance.\n5. Balance on handover.",
            'items' => [['description' => 'Wall tiling', 'quantity' => '4', 'unit' => 'Sqm', 'unit_price' => '10']],
        ])->assertRedirect();

        $quote = Quotation::where('lead_id', $lead->id)->latest('id')->firstOrFail();
        $this->assertSame("1. Permits by client.\n2. Water by client.\n3) Valid for 30 days.\nNote: prices in AED.", $quote->terms_conditions);
        $this->assertSame("1. 50% advance.\n2. Balance on handover.", $quote->payment_terms);
    }

    public function test_quotation_terms_and_conditions_can_be_removed_and_does_not_revert_to_default(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();
        $branch = Branch::first();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $engineer = User::where('role_name', 'engineer')->first();

        $lead = Lead::create([
            'lead_number' => Lead::nextLeadNumber(),
            'branch_id' => $branch->id,
            'company_name' => 'Manohar',
            'customer_name' => 'Manohar',
            'contact_person' => 'Manohar',
            'phone' => '9645143506',
            'email' => 'manoharan@gmail.com',
            'rfq_number' => '27/96',
            'subject' => 'Renovation Project',
            'assigned_engineer_id' => $engineer->id,
            'status' => 'new',
            'created_by_id' => $estimator->id,
        ]);

        $quote = Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber(),
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'terms_conditions' => '1. Old terms',
            'status' => 'draft',
            'subtotal' => 1000,
            'vat_amount' => 50,
            'grand_total' => 1050,
        ]);

        $this->actingAs($estimator);

        // Update/autosave with empty terms_conditions
        $response = $this->put(route('quotations.update', $quote), [
            'validity_days' => 30,
            'output_type' => 'tax',
            'terms_conditions' => '',
        ]);
        $response->assertRedirect();

        $quote->refresh();
        $this->assertNull($quote->terms_conditions);

        // Builder page should not populate textarea with default terms
        $builderResponse = $this->get("/quotations/builder?id={$quote->id}");
        $builderResponse->assertOk();
        // (the default clauses still appear in the "Add from catalog" menu, so check the textarea itself)
        $this->assertMatchesRegularExpression('/<textarea id="termsClauseInput"[^>]*><\/textarea>/', $builderResponse->getContent());

        // Document view should not render terms table
        $docResponse = $this->get(route('quotations.document', ['quotation' => $quote->id, 'mode' => 'tax']));
        $docResponse->assertOk();
        $docResponse->assertDontSee('TERMS AND CONDITIONS:');
        $docResponse->assertDontSee('Standard commercial terms apply.');
    }

    public function test_quotations_index_shows_all_quotations_for_a_lead_matching_kpi_count(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $lead = Lead::where('branch_id', $branch->id)->firstOrFail();

        $q1 = Quotation::create([
            'quote_number' => 'RM-QT-TEST-001',
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'sent',
            'subtotal' => 100,
            'vat_amount' => 5,
            'grand_total' => 105,
        ]);

        $q2 = Quotation::create([
            'quote_number' => 'RM-QT-TEST-002',
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'draft',
            'subtotal' => 200,
            'vat_amount' => 10,
            'grand_total' => 210,
        ]);

        $this->actingAs($estimator);

        $response = $this->get(route('quotations.index'));
        $response->assertOk();
        $response->assertSee('RM-QT-TEST-001');
        $response->assertSee('RM-QT-TEST-002');
    }

    public function test_project_engineer_is_not_notified_on_approval_but_is_notified_on_reopen_or_rejection(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::firstOrFail();

        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);
        $engineer->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $lead = Lead::create([
            'lead_number' => Lead::nextLeadNumber($branch->id),
            'branch_id' => $branch->id,
            'company_name' => 'Assetbuilders',
            'customer_name' => 'Assetbuilders',
            'contact_person' => 'Muhsin',
            'phone' => '8089359459',
            'subject' => 'Interior',
            'assigned_engineer_id' => $engineer->id,
            'status' => 'new',
            'created_by_id' => $estimator->id,
        ]);

        $quote = Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber($branch->id),
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $engineer->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'pending',
            'subtotal' => 129,
            'vat_amount' => 6.45,
            'grand_total' => 135.45,
        ]);

        $engineer->notifications()->delete();
        $this->actingAs($estimator);

        // Approval should NOT notify the engineer
        $this->post(route('quotations.approve', $quote))->assertRedirect();
        $this->assertEquals('approved', $quote->fresh()->status);
        $this->assertSame(0, $engineer->fresh()->notifications()->count());

        // Reopening / sending back for revision SHOULD notify the engineer
        $this->post(route('quotations.reopen', $quote), ['reason' => 'Client requested revised scope'])
            ->assertRedirect();
        $this->assertSame(1, $engineer->fresh()->notifications()->count());

        // Rejection SHOULD notify the engineer
        $engineer->notifications()->delete();
        $quote->fresh()->update(['status' => 'pending']);
        $this->post(route('quotations.reject', $quote), ['reason' => 'Update unit rates'])
            ->assertRedirect();
        $this->assertSame(1, $engineer->fresh()->notifications()->count());
        $rejectNotif = $engineer->fresh()->notifications()->latest()->first();
        $this->assertEquals(QuotationRejectedNotification::class, $rejectNotif->type);
    }

    public function test_project_engineers_get_every_output_mode_only_on_the_quotation_page(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $quote = Quotation::firstOrFail();
        $quote->update(['prepared_by_id' => $engineer->id, 'output_type' => 'tax', 'status' => 'awarded']);
        $quote->lead->update(['assigned_engineer_id' => $engineer->id]);
        $asksForPrices = ['quotation' => $quote, 'output' => 'tax'];

        $this->actingAs($engineer);
        $this->get(route('quotations.index'))->assertOk()
            ->assertSee('class="act download"', false)
            ->assertDontSee('class="act more"', false)
            ->assertDontSee('name="qpOutput" value="tax"', false);
        $this->get(route('quotations.pdf', $asksForPrices))->assertOk()->assertDownload("Quotation_{$quote->quote_number}_tech.pdf");
        $this->get(route('quotations.document', $asksForPrices))->assertOk()->assertViewHas('mode', 'tech');

        $page = $this->get(route('quotations.builder', ['id' => $quote->id]))->assertOk();
        foreach (['tax', 'notax', 'tech'] as $mode) {
            $page->assertSee('name="previewMode" value="'.$mode.'"', false);
            $this->post(route('quotations.preview-pdf'), ['quotation_id' => $quote->id, 'preview_output' => $mode, 'download' => 1])
                ->assertOk()->assertDownload("Quotation_{$quote->quote_number}_{$mode}.pdf");
        }

        $this->actingAs(User::where('role_name', 'estimation')->firstOrFail());
        $this->get(route('quotations.index'))->assertOk()->assertSee('class="act more"', false);
        $this->get(route('quotations.pdf', $asksForPrices))->assertOk()->assertDownload("Quotation_{$quote->quote_number}_tax.pdf");
    }

    public function test_project_engineers_list_only_draft_and_awarded_quotations(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $lead = Lead::firstOrFail();
        $lead->update(['assigned_engineer_id' => $engineer->id]);
        foreach (['draft', 'pending', 'approved', 'rejected', 'sent', 'awarded'] as $status) {
            Quotation::create([
                'quote_number' => "RM-QT-LIST-{$status}",
                'lead_id' => $lead->id,
                'branch_id' => $lead->branch_id,
                'prepared_by_id' => $engineer->id,
                'status' => $status,
                'quote_date' => now()->toDateString(),
                'validity_days' => 30,
                'subtotal' => 1000,
                'vat_amount' => 50,
                'grand_total' => 1050,
            ]);
        }

        $this->actingAs($engineer);
        $list = $this->get(route('quotations.index'))->assertOk()
            ->assertSee(['RM-QT-LIST-draft', 'RM-QT-LIST-awarded'])
            ->assertDontSee(['RM-QT-LIST-pending', 'RM-QT-LIST-approved', 'RM-QT-LIST-rejected', 'RM-QT-LIST-sent'])
            ->assertSee(['<option value="draft"', '<option value="awarded"'], false);
        foreach (['pending', 'approved', 'rejected', 'sent', 'awaiting_project'] as $hidden) {
            $list->assertDontSee('<option value="'.$hidden.'"', false);
        }
        $this->assertSame($list->viewData('quotations')->total(), $list->viewData('tabCounts')['all']);
    }

    public function test_project_engineer_deletes_their_draft_with_a_reason(): void
    {
        [$engineer, $quote] = $this->engineerDraft();
        $lead = $quote->lead;
        $this->assertSame('draft', $lead->fresh()->stage);

        $this->actingAs($engineer)->get(route('quotations.index'))->assertOk()
            ->assertDontSee('title="Edit Quotation"', false)
            ->assertSee('data-delete-quote', false)
            ->assertSee('id="deleteQuoteModal"', false);

        $this->from(route('quotations.index'))
            ->delete(route('quotations.destroy', $quote), ['delete_reason' => ''])
            ->assertSessionHasErrors('delete_reason');
        $this->assertNotSoftDeleted($quote);

        $this->from(route('quotations.index'))
            ->delete(route('quotations.destroy', $quote), ['delete_reason' => 'Created by mistake'])
            ->assertRedirect(route('quotations.index'))
            ->assertSessionHas('toast_success');

        $this->assertSoftDeleted($quote);
        $this->assertDatabaseHas('lead_activities', [
            'lead_id' => $lead->id,
            'text' => "Draft quotation deleted by {$engineer->name}. Reason: Created by mistake",
        ]);

        $lead->refresh();
        $this->assertSame('new', $lead->stage);
        $this->assertSame('Opened', $lead->status);
        $this->assertTrue($lead->canCreateQuotation());
        $this->get(route('leads.show', $lead))->assertOk()
            ->assertSee('Reason: Created by mistake')
            ->assertDontSee('id='.$quote->id.'"', false);
    }

    public function test_quotations_list_hides_the_total_column_from_project_engineers_only(): void
    {
        [$engineer] = $this->engineerDraft();

        $this->actingAs($engineer)->get(route('quotations.index'))->assertOk()
            ->assertSee('Delete Draft Client LLC')
            ->assertDontSee('Total (AED)');

        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail())
            ->get(route('quotations.index'))->assertOk()
            ->assertSee('<th class="num">Total (AED)</th>', false)
            ->assertSee('data-label="Total (AED)"', false);
    }

    public function test_awarded_quotation_row_does_not_open_the_edit_popup_for_project_engineers(): void
    {
        [$engineer, $quote] = $this->engineerDraft();
        $rowLink = 'data-edit-quote="'.e(route('quotations.builder', ['id' => $quote->id, 'embed' => 1])).'"';

        $this->actingAs($engineer)->get(route('quotations.index', ['tab' => 'draft']))->assertOk()
            ->assertSee($rowLink, false);

        $quote->update(['status' => 'awarded', 'quote_number' => 'RM-QT-ROW-0001']);
        $this->get(route('quotations.index', ['tab' => 'awarded']))->assertOk()
            ->assertSee('RM-QT-ROW-0001')
            ->assertDontSee($rowLink, false);
    }

    public function test_only_the_engineers_own_unsent_drafts_can_be_deleted(): void
    {
        [$engineer, $quote] = $this->engineerDraft();
        $url = route('quotations.destroy', $quote);
        $reason = ['delete_reason' => 'Not needed'];

        $otherEngineer = User::factory()->create(['role_name' => 'engineer', 'branch_id' => $engineer->branch_id]);
        $otherEngineer->assignRole('engineer');
        $this->actingAs($otherEngineer)->delete($url, $reason)->assertForbidden();
        $this->actingAs(User::where('role_name', 'estimation')->firstOrFail())->delete($url, $reason)->assertForbidden();

        $this->actingAs($engineer);
        foreach (['pending', 'approved', 'rejected', 'sent', 'awarded'] as $status) {
            $quote->update(['status' => $status]);
            $this->delete($url, $reason)->assertForbidden();
        }

        // a revision of a sent quotation keeps its number while it is a draft
        $quote->update(['status' => 'draft', 'quote_number' => 'RM-QT-DEL-0001_R1']);
        $this->delete($url, $reason)->assertForbidden();
        $this->assertNotSoftDeleted($quote);
    }

    /**
     * @return array{0: User, 1: Quotation}
     */
    private function engineerDraft(): array
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $lead = Lead::create([
            'lead_number' => 'LD-DELETE-DRAFT',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Delete Draft Client LLC',
            'subject' => 'Interior Scope',
            'branch_id' => $engineer->branch_id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $engineer->id,
            'status' => 'New',
            'stage' => 'new',
        ]);

        return [$engineer, app(QuotationService::class)->createDraft($lead, [], $engineer)];
    }

    public function test_project_engineers_do_not_get_the_quotations_and_sent_quotations_cards(): void
    {
        $cardKeys = fn (string $role, string $route): array => array_column(
            $this->actingAs(User::where('role_name', $role)->firstOrFail())->get(route($route))->assertOk()->viewData('kpiCards'),
            'key'
        );

        $this->assertSame(['draft_quotes', 'awarded'], $cardKeys('engineer', 'quotations.index'));
        $this->assertSame(['leads', 'draft_quotes', 'awarded'], $cardKeys('engineer', 'leads.index'));
        $this->assertSame(['quotes', 'draft_quotes', 'sent_quotes', 'awarded'], $cardKeys('estimation', 'quotations.index'));
        $this->assertSame(['leads', 'draft_quotes', 'sent_quotes', 'awarded'], $cardKeys('estimation', 'leads.index'));
    }

    public function test_submitted_quotation_leaves_the_engineers_draft_card(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $quote = Quotation::firstOrFail();
        $quote->lead->update(['assigned_engineer_id' => $engineer->id]);
        $quote->update(['prepared_by_id' => $engineer->id, 'status' => 'draft', 'quote_date' => now()]);
        $draftCard = fn (string $route): int => (int) collect(
            $this->actingAs($engineer)->get(route($route, ['period' => 'all']))->assertOk()->viewData('kpiCards')
        )->firstWhere('key', 'draft_quotes')['value'];
        $drafts = $draftCard('quotations.index');

        $quote->update(['status' => 'pending']);

        $this->assertSame($drafts - 1, $draftCard('quotations.index'));
        $this->assertSame($drafts - 1, $draftCard('leads.index'));
    }

    public function test_sent_quotation_dated_today_is_counted_in_kpi_cards(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $branch = Branch::firstOrFail();
        $estimator->update(['branch_id' => $branch->id, 'all_branches' => false]);

        $lead = Lead::where('branch_id', $branch->id)->firstOrFail();

        Quotation::create([
            'quote_number' => Quotation::nextQuoteNumber(),
            'lead_id' => $lead->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'sent',
            'subtotal' => 500,
            'vat_amount' => 25,
            'grand_total' => 525,
        ]);

        $kpis = collect(app(DashboardService::class)->getQuotationKpis($estimator, 'all'))
            ->keyBy('key');

        $expectedSent = Quotation::accessibleBy($estimator)->where('status', 'sent')->count();
        $expectedTotal = Quotation::accessibleBy($estimator)->count();

        $this->assertEquals((string) $expectedSent, (string) $kpis['sent_quotes']['value']);
        $this->assertEquals((string) $expectedTotal, (string) $kpis['quotes']['value']);
        $this->assertGreaterThanOrEqual(1, (int) $kpis['sent_quotes']['value']);
    }

    public function test_accountant_can_view_approved_and_awarded_quotations_in_builder_preview(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        // Awarded quote should be viewable in builder preview
        $awardedQuote = Quotation::where('status', 'awarded')->first();
        if ($awardedQuote) {
            $response = $this->get("/quotations/builder?id={$awardedQuote->id}&preview=1");
            $response->assertOk();
            $response->assertSee($awardedQuote->quote_number);
        }

        // Approved quote should be viewable in builder preview
        $approvedQuote = Quotation::where('status', 'approved')->first();
        if ($approvedQuote) {
            $response = $this->get("/quotations/builder?id={$approvedQuote->id}&preview=1");
            $response->assertOk();
            $response->assertSee($approvedQuote->quote_number);
        }

        // Draft or rejected quote must be forbidden (403) for accountant
        $draftOrRejectedQuote = Quotation::whereIn('status', ['draft', 'pending', 'rejected'])->first();
        if ($draftOrRejectedQuote) {
            $this->get("/quotations/builder?id={$draftOrRejectedQuote->id}&preview=1")->assertForbidden();
        }

        // Creating a new quote must be forbidden (403) for accountant
        $this->get('/quotations/builder')->assertForbidden();
    }

    public function test_estimation_can_view_and_edit_engineer_drafts_in_quotes_list_and_lead_timeline(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')
            ->where('branch_id', $engineer->branch_id)
            ->first() ?? User::where('role_name', 'estimation')->firstOrFail();
        $estimator->update(['branch_id' => $engineer->branch_id, 'all_branches' => false]);

        $lead = Lead::where('branch_id', $engineer->branch_id)
            ->whereDoesntHave('quotations', fn ($q) => $q->where('status', 'draft'))
            ->firstOrFail();

        $engineerDraft = app(QuotationService::class)->createDraft($lead, [
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Initial engineer line', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 500],
            ],
        ], $engineer);

        $estimationDraft = Quotation::create([
            'quote_number' => 'QT-EST-DRAFT-001',
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'draft',
            'subtotal' => 800,
            'vat_amount' => 40,
            'grand_total' => 840,
        ]);

        $this->assertNull($engineerDraft->quote_number);

        $this->actingAs($estimator);

        // /quotations index shows both Estimation's own drafts and engineer-drafted quotations with Edit action
        $this->get('/quotations')
            ->assertOk()
            ->assertSee('Generated on send')
            ->assertSee('aria-label="Edit Draft"', false)
            ->assertSee('QT-EST-DRAFT-001');

        // Mobile API also includes engineer drafts for Estimation User
        $this->actingAs($estimator, 'sanctum')
            ->getJson('/api/v1/quotations')
            ->assertOk()
            ->assertJsonFragment(['id' => $engineerDraft->id, 'quote_number' => null]);

        // Lead detail Activity Timeline + Linked Quotations show the engineer's draft with Edit links
        $this->actingAs($estimator)->get("/leads/{$lead->id}")
            ->assertOk()
            ->assertSee("Draft quotation created by {$engineer->name}")
            ->assertSee('Edit Draft');

        // Estimation can open and edit that draft quotation directly
        $this->get("/quotations/builder?id={$engineerDraft->id}")->assertOk();
        $this->put(route('quotations.update', $engineerDraft), [
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Updated by estimation', 'quantity' => 2, 'unit' => 'Nos', 'unit_price' => 600],
            ],
        ])->assertRedirect();

        $this->assertSame(1200.0, (float) $engineerDraft->fresh()->subtotal);

        // Editing history shows Estimation User's edit on both Quotation History and Lead Activity Timeline
        $expectedHistoryText = "Quotation edited by {$estimator->name} (Estimation User)";
        $this->get("/quotations/builder?id={$engineerDraft->id}")
            ->assertOk()
            ->assertSee($expectedHistoryText)
            ->assertSee('AED 525.00')
            ->assertSee('AED 1,260.00');

        $this->get("/leads/{$lead->id}")
            ->assertOk()
            ->assertSee("Draft quotation edited by {$estimator->name} (Estimation User)");

        // No-op autosave does not add duplicate history rows; a second changed autosave updates cleanly and returns histories
        $historyCountBeforeNoop = $engineerDraft->histories()->count();
        $this->postJson(route('quotations.autosave', $engineerDraft), [
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Updated by estimation', 'quantity' => 2, 'unit' => 'Nos', 'unit_price' => 600],
            ],
        ])->assertOk();
        $this->assertSame($historyCountBeforeNoop, $engineerDraft->histories()->count());

        $this->postJson(route('quotations.autosave', $engineerDraft), [
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['description' => 'Updated by estimation again', 'quantity' => 3, 'unit' => 'Nos', 'unit_price' => 600],
            ],
        ])->assertOk()
            ->assertJsonPath('histories.0.user', $estimator->name);
    }

    public function test_project_engineer_cannot_edit_or_reopen_sent_or_approved_quotations(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $estimator->update(['branch_id' => $engineer->branch_id, 'all_branches' => false]);

        $lead = Lead::where('branch_id', $engineer->branch_id)->firstOrFail();
        $lead->update(['assigned_engineer_id' => $engineer->id]);

        $draftQuote = Quotation::create([
            'quote_number' => 'QT-ENG-DRAFT-901',
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'prepared_by_id' => $engineer->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'draft',
            'subtotal' => 500,
            'vat_amount' => 25,
            'grand_total' => 525,
        ]);

        $sentQuote = Quotation::create([
            'quote_number' => 'QT-ENG-SENT-902',
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'prepared_by_id' => $engineer->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'sent',
            'subtotal' => 1000,
            'vat_amount' => 50,
            'grand_total' => 1050,
        ]);

        $approvedQuote = Quotation::create([
            'quote_number' => 'QT-ENG-APPR-903',
            'lead_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'prepared_by_id' => $engineer->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'approved',
            'subtotal' => 1500,
            'vat_amount' => 75,
            'grand_total' => 1575,
        ]);

        $this->actingAs($engineer);

        // engineers get no Edit icon in the list; their own draft is edited from "Open in builder"
        $this->get('/quotations?tab=draft')
            ->assertOk()
            ->assertDontSee("aria-label=\"Edit {$draftQuote->quote_number}\"", false)
            ->assertSee("aria-label=\"Open {$draftQuote->quote_number} in builder\"", false);
        $this->get('/quotations?tab=sent')
            ->assertOk()
            ->assertSee($sentQuote->quote_number)
            ->assertDontSee("aria-label=\"Open {$sentQuote->quote_number} in builder\"", false)
            ->assertDontSee("aria-label=\"Edit {$sentQuote->quote_number}\"", false);
        $this->get('/quotations?tab=approved')
            ->assertOk()
            ->assertSee($approvedQuote->quote_number)
            ->assertDontSee("aria-label=\"Edit {$approvedQuote->quote_number}\"", false);

        // Builder hides Edit/reopen controls & modal on sent and approved quotes for engineer
        $this->get("/quotations/builder?id={$sentQuote->id}")
            ->assertOk()
            ->assertDontSee('onclick="openReopenModal()"', false)
            ->assertDontSee('id="reopenModal"', false);

        $this->get("/quotations/builder?id={$approvedQuote->id}")
            ->assertOk()
            ->assertDontSee('onclick="openReopenModal()"', false)
            ->assertDontSee('id="reopenModal"', false);

        // Engineer receives 403 when attempting to reopen or update sent/approved quotes
        $this->post("/quotations/{$sentQuote->id}/reopen", ['reason' => 'Should fail'])
            ->assertForbidden();
        $this->post("/quotations/{$approvedQuote->id}/reopen", ['reason' => 'Should fail'])
            ->assertForbidden();
        $this->put(route('quotations.update', $sentQuote), [
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [['description' => 'Tamper', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 1]],
        ])->assertForbidden();

        // Estimation user in branch can still see Edit/reopen button and reopen sent quote
        $this->actingAs($estimator);
        $this->get("/quotations/builder?id={$sentQuote->id}")
            ->assertOk()
            ->assertSee('onclick="openReopenModal()"', false)
            ->assertSee('id="reopenModal"', false);
        $this->post("/quotations/{$sentQuote->id}/reopen", ['reason' => 'Revision requested by client'])
            ->assertRedirect();
        $revised = Quotation::where('quote_number', 'like', "{$sentQuote->quote_number}_R%")->firstOrFail();
        $this->assertSame('draft', $revised->status);

        $this->post("/quotations/{$approvedQuote->id}/reopen", ['reason' => 'Adjust approved totals'])
            ->assertRedirect("/quotations/builder?id={$approvedQuote->id}");
        $this->assertSame('draft', $approvedQuote->fresh()->status);
    }

    public function test_quotation_number_is_only_generated_when_sent_to_client(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $estimator->update(['branch_id' => $engineer->branch_id, 'all_branches' => false]);

        $leadA = Lead::create([
            'lead_number' => 'LD-2026-9801',
            'lead_date' => now()->toDateString(),
            'company_name' => 'No Number Draft A',
            'subject' => 'Epoxy Coating',
            'contact_person' => 'Sam',
            'phone' => '0501112233',
            'branch_id' => $engineer->branch_id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $estimator->id,
            'status' => 'opened',
        ]);

        $leadB = Lead::create([
            'lead_number' => 'LD-2026-9802',
            'lead_date' => now()->toDateString(),
            'company_name' => 'No Number Draft B',
            'subject' => 'Waterproofing',
            'contact_person' => 'Tariq',
            'phone' => '0504445566',
            'branch_id' => $engineer->branch_id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $estimator->id,
            'status' => 'opened',
        ]);

        // Multiple drafts can coexist with null quote_number
        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $leadA->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [['description' => 'Work A', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 500]],
        ])->assertRedirect();

        $this->actingAs($engineer)->post('/quotations', [
            'lead_id' => $leadB->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [['description' => 'Work B', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 750]],
        ])->assertRedirect();

        $quoteA = Quotation::where('lead_id', $leadA->id)->firstOrFail();
        $quoteB = Quotation::where('lead_id', $leadB->id)->firstOrFail();
        $this->assertNull($quoteA->quote_number);
        $this->assertNull($quoteB->quote_number);

        $this->actingAs($engineer)->get("/quotations/builder?id={$quoteA->id}")
            ->assertOk()
            ->assertSee('Generated when sent');

        // Submitting, rejecting, re-submitting, approving, and reopening unsent quotes still keep quote_number null
        $this->actingAs($engineer)->post(route('quotations.submit', $quoteA))->assertRedirect();
        $this->assertNull($quoteA->fresh()->quote_number);

        $this->actingAs($estimator)->post(route('quotations.reject', $quoteA), ['reason' => 'Adjust rate'])->assertRedirect();
        $this->assertNull($quoteA->fresh()->quote_number);

        $this->actingAs($engineer)->post(route('quotations.submit', $quoteA))->assertRedirect();
        $this->actingAs($estimator)->post(route('quotations.approve', $quoteA))->assertRedirect();
        $this->assertNull($quoteA->fresh()->quote_number);

        $this->actingAs($estimator)->post(route('quotations.reopen', $quoteA), ['reason' => 'Pre-send edit'])->assertRedirect();
        $this->assertNull($quoteA->fresh()->quote_number);

        $this->actingAs($estimator)->post(route('quotations.submit', $quoteA))->assertRedirect();
        $this->actingAs($estimator)->post(route('quotations.approve', $quoteA))->assertRedirect();
        $this->assertNull($quoteA->fresh()->quote_number);

        // Only when sent to client is {PREFIX}-QTN-NNNN-YY generated
        $this->actingAs($estimator)->post(route('quotations.send', $quoteA), [
            'share_mode' => 'WhatsApp',
        ])->assertRedirect();

        $quoteA->refresh();
        $this->assertSame('sent', $quoteA->status);
        $this->assertMatchesRegularExpression('/^(RMC|RMW|RMA)-QTN-\d{4,}-\d{2}$/', $quoteA->quote_number);

        // Cloning a sent quote creates a fresh draft with quote_number = null again
        $this->actingAs($estimator)->post(route('quotations.clone', $quoteA))->assertRedirect();
        $cloned = Quotation::latest('id')->firstOrFail();
        $this->assertSame('draft', $cloned->status);
        $this->assertNull($cloned->quote_number);
    }

    public function test_estimation_user_and_super_admin_approve_and_send_directly_without_submitting_for_approval(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $branch = Branch::findOrFail($estimator->branch_id);
        $estimator->update(['all_branches' => false]);

        $leadNew = Lead::create([
            'lead_number' => 'LD-2027-9901',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Estimator Direct Client LLC',
            'subject' => 'Interior Works',
            'branch_id' => $branch->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'New',
        ]);

        // Estimator sees Approve & Send instead of Approve Quotation / Submit for Approval on new builder
        $estimatorNewHtml = $this->actingAs($estimator)->get(route('quotations.builder', ['lead' => $leadNew->id]))
            ->assertOk()
            ->getContent();
        $estimatorNewVisible = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $estimatorNewHtml);
        $this->assertStringContainsString('Approve &amp; Send', $estimatorNewVisible);
        $this->assertStringNotContainsString('Approve Quotation', $estimatorNewVisible);
        $this->assertStringNotContainsString('Submit for Approval', $estimatorNewVisible);

        // Super Admin also sees Approve & Send on new builder
        $adminNewHtml = $this->actingAs($superAdmin)->get(route('quotations.builder', ['lead' => $leadNew->id]))
            ->assertOk()
            ->getContent();
        $adminNewVisible = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $adminNewHtml);
        $this->assertStringContainsString('Approve &amp; Send', $adminNewVisible);
        $this->assertStringNotContainsString('Approve Quotation', $adminNewVisible);
        $this->assertStringNotContainsString('Submit for Approval', $adminNewVisible);

        // Engineer still sees Submit for Approval on new builder in their branch
        $leadEng = Lead::create([
            'lead_number' => 'LD-2027-9902',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Engineer Quote Client LLC',
            'subject' => 'MEP Works',
            'branch_id' => $branch->id,
            'assigned_engineer_id' => $engineer->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'Opened',
        ]);

        $engineerHtml = $this->actingAs($engineer)->get(route('quotations.builder', ['lead' => $leadEng->id]))
            ->assertOk()
            ->getContent();
        $engineerVisible = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $engineerHtml);
        $this->assertStringContainsString('Submit for Approval', $engineerVisible);
        $this->assertStringNotContainsString('Approve &amp; Send', $engineerVisible);
        $this->assertStringNotContainsString('Approve Quotation', $engineerVisible);

        // Estimator creates & saves a draft, still sees Approve & Send (not Approve Quotation or Submit for Approval)
        $this->actingAs($estimator)->post('/quotations', [
            'lead_id' => $leadNew->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'items' => [
                ['type' => 'item', 'description' => 'Gypsum ceiling', 'quantity' => 10, 'unit' => 'Sqm', 'unit_price' => 100],
            ],
        ])->assertRedirect();

        $draft = Quotation::where('lead_id', $leadNew->id)->firstOrFail();
        $this->assertSame('draft', $draft->status);

        $estimatorDraftHtml = $this->actingAs($estimator)->get(route('quotations.builder', ['id' => $draft->id]))
            ->assertOk()
            ->getContent();
        $estimatorDraftVisible = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $estimatorDraftHtml);
        $this->assertStringContainsString('Approve &amp; Send', $estimatorDraftVisible);
        $this->assertStringNotContainsString('Approve Quotation', $estimatorDraftVisible);
        $this->assertStringNotContainsString('Submit for Approval', $estimatorDraftVisible);

        // Saving with submit_for_approval=1 as Estimation User approves AND sends directly (generates quote_number, closes lead)
        $this->actingAs($estimator)->put(route('quotations.update', $draft), [
            'lead_id' => $leadNew->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'submit_for_approval' => 1,
            'share_mode' => 'Gmail',
            'recipient' => 'client@example.com',
            'items' => [
                ['type' => 'item', 'description' => 'Gypsum ceiling', 'quantity' => 10, 'unit' => 'Sqm', 'unit_price' => 120],
            ],
        ])->assertRedirect();

        $draft->refresh();
        $this->assertSame('sent', $draft->status);
        $this->assertSame($estimator->id, $draft->approved_by_id);
        $this->assertNotNull($draft->quote_number);
        $this->assertSame('sent', $leadNew->fresh()->stage);
        $this->assertSame('Closed', $leadNew->fresh()->status);

        // Mobile API store with submit_for_approval=1 as Super Admin also approves and sends immediately
        $leadApi = Lead::create([
            'lead_number' => 'LD-2027-9903',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Admin Mobile Client LLC',
            'subject' => 'Fitout Works',
            'branch_id' => $branch->id,
            'created_by_id' => $superAdmin->id,
            'stage' => 'new',
            'status' => 'New',
        ]);

        $res = $this->actingAs($superAdmin, 'sanctum')->postJson('/api/v1/quotations', [
            'lead_id' => $leadApi->id,
            'validity_days' => 30,
            'output_type' => 'tax',
            'submit_for_approval' => 1,
            'share_mode' => 'WhatsApp',
            'items' => [
                ['type' => 'item', 'description' => 'Paint', 'quantity' => 1, 'unit' => 'Nos', 'unit_price' => 500],
            ],
        ])->assertCreated()
            ->assertJsonPath('quotation.status', 'sent');
        $this->assertNotEmpty($res->json('quotation.quote_number'));

        // Mobile API approve-and-send endpoint on an existing draft works for Estimation User
        $leadDetailApi = Lead::create([
            'lead_number' => 'LD-2027-9904',
            'lead_date' => now()->toDateString(),
            'company_name' => 'Estimator Detail API LLC',
            'subject' => 'Civil Works',
            'branch_id' => $branch->id,
            'created_by_id' => $estimator->id,
            'stage' => 'new',
            'status' => 'New',
        ]);
        $detailDraft = Quotation::create([
            'lead_id' => $leadDetailApi->id,
            'branch_id' => $branch->id,
            'prepared_by_id' => $estimator->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 30,
            'output_type' => 'tax',
            'status' => 'draft',
            'grand_total' => 1000,
        ]);

        $detailRes = $this->actingAs($estimator, 'sanctum')
            ->postJson("/api/v1/quotations/{$detailDraft->id}/approve-and-send", [
                'share_mode' => 'Client Portal',
            ])
            ->assertOk()
            ->assertJsonPath('quotation.status', 'sent');
        $this->assertNotEmpty($detailRes->json('quotation.quote_number'));
    }
}
