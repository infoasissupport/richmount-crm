<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_can_create_progress_tax_invoice(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::where('status', 'inprogress')->first();

        $response = $this->post("/projects/{$project->id}/invoices", [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'is_final' => false,
            'client_trn' => '100987654300003',
            'amount' => 50000.00,
            'items' => [
                [
                    'description' => 'Milestone 2: 50% completion of structural waterproofing',
                    'quantity' => 1,
                    'unit' => 'lump sum',
                    'unit_price' => 50000.00,
                ],
            ],
        ]);

        $response->assertRedirect();

        $invoice = Invoice::where('project_id', $project->id)->latest('id')->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(50000.00, (float) $invoice->subtotal);
        $this->assertEquals(2500.00, (float) $invoice->vat_amount);
        $this->assertEquals(52500.00, (float) $invoice->grand_total);
        $this->assertEquals(52500.00, (float) $invoice->balance_due);
        $this->assertEquals('sent', $invoice->status);
    }

    public function test_create_final_invoice_transitions_project_to_invoicepending(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::where('status', 'completed')->first();
        $this->assertNotNull($project);

        $response = $this->post("/projects/{$project->id}/invoices", [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'is_final' => true,
            'amount' => 100000.00,
        ]);

        $response->assertRedirect();
        $this->assertEquals('invoicepending', $project->fresh()->status);
    }

    public function test_recording_payment_updates_balance_and_closes_project_on_final_settlement(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $project = Project::where('status', 'completed')->first();

        // 1. Raise final invoice
        $this->post("/projects/{$project->id}/invoices", [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'is_final' => true,
            'amount' => 100000.00, // Grand total = 105,000 AED
        ]);

        $finalInvoice = Invoice::where('project_id', $project->id)->where('is_final', true)->latest('id')->first();
        $this->assertEquals(105000.00, (float) $finalInvoice->grand_total);

        // 2. Partial Payment (50,000 AED)
        $partialPayResponse = $this->post("/invoices/{$finalInvoice->id}/payment", [
            'amount' => 50000.00,
            'payment_date' => '2026-10-26',
            'payment_method' => 'bank_transfer',
            'payment_reference' => 'WIRE-PARTIAL-1',
        ]);
        $partialPayResponse->assertRedirect();

        $freshInv = $finalInvoice->fresh();
        $this->assertEquals(50000.00, (float) $freshInv->paid_amount);
        $this->assertEquals(55000.00, (float) $freshInv->balance_due);
        $this->assertEquals('partially_paid', $freshInv->status);
        $this->assertNotEquals('closed', $project->fresh()->status);

        // 3. Final Settlement Payment (remaining 55,000 AED)
        $finalPayResponse = $this->post("/invoices/{$finalInvoice->id}/payment", [
            'amount' => 55000.00,
            'payment_date' => '2026-10-27',
            'payment_method' => 'bank_transfer',
            'payment_reference' => 'WIRE-FINAL-SETTLEMENT',
        ]);
        $finalPayResponse->assertRedirect();

        $fullyPaidInv = $finalInvoice->fresh();
        $this->assertEquals(105000.00, (float) $fullyPaidInv->paid_amount);
        $this->assertEquals(0.00, (float) $fullyPaidInv->balance_due);
        $this->assertEquals('paid', $fullyPaidInv->status);

        // Project must now be officially closed!
        $this->assertEquals('closed', $project->fresh()->status);
        $this->assertNotNull($project->fresh()->closed_at);
    }

    public function test_tax_invoice_pdf_download(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $invoice = Invoice::first();
        $this->assertNotNull($invoice);

        $response = $this->get("/invoices/{$invoice->id}/pdf");
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_pending_invoice_is_payable_by_accountant_and_super_admin_only(): void
    {
        $invoice = Invoice::where('balance_due', '>', 0)->first();
        $this->assertNotNull($invoice);

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer)
            ->post("/invoices/{$invoice->id}/payment", [
                'amount' => 100.00,
                'payment_method' => 'bank_transfer',
            ])
            ->assertForbidden();

        // Engineer project page must not show Pay or Customer Payment buttons
        $this->actingAs($engineer)
            ->get("/projects/{$invoice->project_id}")
            ->assertOk()
            ->assertDontSee('title="Record Payment"', false)
            ->assertDontSee('openCustomerPaymentModal()', false);

        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant)
            ->get("/projects/{$invoice->project_id}")
            ->assertOk()
            ->assertSee('title="Record Payment"', false);
        $this->actingAs($accountant)
            ->post("/invoices/{$invoice->id}/payment", [
                'amount' => 100.00,
                'payment_method' => 'bank_transfer',
                'payment_reference' => 'ACC-PAY-01',
            ])
            ->assertRedirect();

        $this->assertGreaterThanOrEqual(100.00, (float) $invoice->fresh()->paid_amount);

        // Super Admin can also view and pay pending invoices
        if ((float) $invoice->fresh()->balance_due > 0) {
            $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
            $this->actingAs($superAdmin)
                ->get("/projects/{$invoice->project_id}")
                ->assertOk()
                ->assertSee('title="Record Payment"', false);
            $this->actingAs($superAdmin)
                ->post("/invoices/{$invoice->id}/payment", [
                    'amount' => 50.00,
                    'payment_method' => 'bank_transfer',
                    'payment_reference' => 'SA-PAY-01',
                ])
                ->assertRedirect();

            $this->assertGreaterThanOrEqual(150.00, (float) $invoice->fresh()->paid_amount);
        }
    }

    public function test_mobile_api_invoice_endpoints(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $token = $superAdmin->createToken('flutter-test')->plainTextToken;

        // List
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/invoices');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => ['id', 'invoice_number', 'grand_total', 'balance_due', 'status'],
                ],
            ],
        ]);

        // Payment via API
        $invoice = Invoice::where('balance_due', '>', 0)->first();
        if ($invoice) {
            $payResponse = $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson("/api/v1/invoices/{$invoice->id}/payment", [
                    'amount' => 5000.00,
                    'payment_date' => '2026-10-27',
                    'payment_method' => 'bank_transfer',
                ]);

            $payResponse->assertStatus(200);
            $payResponse->assertJson(['success' => true]);
        }
    }

    public function test_tax_invoice_view_opens_the_pdf_in_the_browser(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $invoice = Invoice::firstOrFail();

        $response = $this->actingAs($accountant)->get(route('invoices.view', $invoice));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $response->headers->get('content-disposition'));
    }

    public function test_accountant_sees_view_and_edit_on_project_invoices(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $invoice = Invoice::firstOrFail();

        $response = $this->actingAs($accountant)->get(route('projects.show', $invoice->project_id));

        $response->assertOk();
        $response->assertSee(route('invoices.view', $invoice), false);
        $response->assertSee('aria-label="Edit '.$invoice->invoice_number.'"', false);
    }

    public function test_accountant_can_edit_invoice_and_totals_follow_payments(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::where('status', 'inprogress')->firstOrFail();
        $this->actingAs($superAdmin)->post("/projects/{$project->id}/invoices", [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'amount' => 10000.00,
        ]);
        $invoice = Invoice::where('project_id', $project->id)->latest('id')->firstOrFail();
        $this->actingAs($superAdmin)->post("/invoices/{$invoice->id}/payment", [
            'amount' => 3000.00,
            'payment_method' => 'bank_transfer',
        ]);

        $response = $this->actingAs($accountant)->put(route('invoices.update', $invoice), [
            'invoice_date' => '2026-10-26',
            'due_date' => '2026-11-30',
            'client_trn' => '100111222300003',
            'client_address' => 'Dubai, UAE',
            'discount_amount' => 500,
            'vat_rate' => 0.05,
            'payment_terms' => '30 days',
            'items' => [
                ['description' => 'Milestone 1', 'quantity' => 1, 'unit' => 'lump sum', 'unit_price' => 6000],
                ['description' => 'Variation 1', 'quantity' => 2, 'unit' => 'nos', 'unit_price' => 750],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('toast_success');
        $invoice->refresh();
        $this->assertSame('2026-11-30', $invoice->due_date->toDateString());
        $this->assertSame('100111222300003', $invoice->client_trn);
        $this->assertSame(['Milestone 1', 'Variation 1'], $invoice->lineItems()->pluck('description')->all());
        $this->assertSame(7500.0, (float) $invoice->subtotal);
        $this->assertSame(7350.0, (float) $invoice->grand_total);
        $this->assertSame(4350.0, (float) $invoice->balance_due);
        $this->assertSame('partially_paid', $invoice->status);
    }

    public function test_invoice_total_cannot_be_edited_below_the_amount_paid(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::where('status', 'inprogress')->firstOrFail();
        $this->actingAs($superAdmin)->post("/projects/{$project->id}/invoices", ['amount' => 10000.00]);
        $invoice = Invoice::where('project_id', $project->id)->latest('id')->firstOrFail();
        $this->actingAs($superAdmin)->post("/invoices/{$invoice->id}/payment", ['amount' => 8000.00, 'payment_method' => 'cash']);

        $response = $this->actingAs($accountant)->put(route('invoices.update', $invoice), [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'vat_rate' => 0.05,
            'items' => [['description' => 'Reduced claim', 'quantity' => 1, 'unit_price' => 5000]],
        ]);

        $response->assertSessionHasErrors(['items' => 'The new total (AED 5,250.00) is less than the AED 8,000.00 already paid.']);
        $this->assertSame(10500.0, (float) $invoice->fresh()->grand_total);
        $this->assertNotSame('Reduced claim', $invoice->lineItems()->value('description'));
    }

    public function test_user_without_invoice_rights_cannot_edit_invoice(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $invoice = Invoice::firstOrFail();
        $before = (float) $invoice->grand_total;

        $response = $this->actingAs($engineer)->put(route('invoices.update', $invoice), [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'vat_rate' => 0,
            'items' => [['description' => 'X', 'quantity' => 1, 'unit_price' => 1]],
        ]);

        $response->assertForbidden();
        $this->assertSame($before, (float) $invoice->fresh()->grand_total);
    }

    public function test_edit_preview_renders_the_pdf_without_saving_the_changes(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $invoice = Invoice::with('lineItems')->firstOrFail();
        $totalBefore = (float) $invoice->grand_total;
        $itemsBefore = $invoice->lineItems->pluck('description')->all();

        $response = $this->actingAs($accountant)->post(route('invoices.preview', $invoice), [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'client_trn' => '100999888700003',
            'vat_rate' => 0.05,
            'items' => [['description' => 'Previewed line', 'quantity' => 3, 'unit' => 'nos', 'unit_price' => 30000]],
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $response->headers->get('content-disposition'));
        $invoice->refresh();
        $this->assertSame($totalBefore, (float) $invoice->grand_total);
        $this->assertNotSame('100999888700003', $invoice->client_trn);
        $this->assertSame($itemsBefore, $invoice->lineItems()->pluck('description')->all());
    }

    public function test_user_without_invoice_rights_cannot_preview_invoice_edits(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $invoice = Invoice::firstOrFail();

        $this->actingAs($engineer)->post(route('invoices.preview', $invoice), [
            'invoice_date' => '2026-10-25',
            'due_date' => '2026-11-24',
            'vat_rate' => 0,
            'items' => [['description' => 'X', 'quantity' => 1, 'unit_price' => 1]],
        ])->assertForbidden();
    }
}
