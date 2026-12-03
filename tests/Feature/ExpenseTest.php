<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_user_can_view_expenses_index_page(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/expenses');
        $response->assertOk();
        $response->assertViewHas(['expenses', 'engineers', 'transfers', 'payments', 'kpis']);
    }

    public function test_engineer_can_submit_petty_cash_expense(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $project = Project::first();
        $initialBalance = (float) $engineer->cash_balance;

        $response = $this->post('/expenses', [
            'project_id' => $project->id,
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'Speedy Hardware Deira',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'tools',
            'subtotal' => 200.00,
            'description' => 'Masonry bits and cutting discs',
        ]);

        $response->assertRedirect();

        $expense = Expense::where('vendor_name', 'Speedy Hardware Deira')->first();
        $this->assertNotNull($expense);
        $this->assertEquals(200.00, (float) $expense->subtotal);
        $this->assertEquals(10.00, (float) $expense->vat_amount);
        $this->assertEquals(210.00, (float) $expense->grand_total);
        $this->assertEquals('pending', $expense->status);

        // Engineer cash balance must NOT be debited while status is pending
        $engineer->refresh();
        $this->assertEquals($initialBalance, (float) $engineer->cash_balance);
    }

    public function test_engineer_can_submit_card_expense(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $response = $this->post('/expenses', [
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'ENOC Fuel Station',
            'date' => now()->toDateString(),
            'type' => 'card',
            'category' => 'fuel',
            'subtotal' => 150.00,
            'description' => 'Company car fuel',
        ]);

        $response->assertRedirect();

        $expense = Expense::where('vendor_name', 'ENOC Fuel Station')->first();
        $this->assertNotNull($expense);
        $this->assertEquals('card', $expense->type);
        $this->assertEquals('pending', $expense->status);
    }

    public function test_engineer_can_create_transfer_request(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $response = $this->post('/transfers', [
            'to_user_id' => $engineer->id,
            'amount' => 1200.00,
            'payment_method' => 'cash',
            'notes' => 'Site petty cash replenishment request',
        ]);

        $response->assertRedirect();

        $transfer = Transfer::where('notes', 'Site petty cash replenishment request')->first();
        $this->assertNotNull($transfer);
        $this->assertEquals(1200.00, (float) $transfer->amount);
        $this->assertEquals('pending', $transfer->status);
    }

    public function test_reports_index_returns_all_tabs_correctly(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        // Profitability Report
        $res1 = $this->get('/reports?type=profitability');
        $res1->assertOk();
        $res1->assertViewHas('reportType', 'profitability');

        // UAE VAT Summary Report
        $res2 = $this->get('/reports?type=vat');
        $res2->assertOk();
        $res2->assertViewHas('reportType', 'vat');

        // Cash in Hand Ledgers Report
        $res3 = $this->get('/reports?type=cash');
        $res3->assertOk();
        $res3->assertViewHas('reportType', 'cash');
    }

    public function test_reports_export_generates_csv(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->first();
        $this->actingAs($superAdmin);

        $response = $this->get('/reports/export?type=profitability');
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Project Number,Project Name,Client', $response->getContent());
    }

    private function makePendingExpense(User $owner): Expense
    {
        return app(\App\Services\ExpenseService::class)->createExpense([
            'category' => 'materials',
            'type' => 'card',
            'vendor_name' => 'Original Vendor',
            'subtotal' => 100.00,
            'date' => now()->toDateString(),
        ], $owner);
    }

    public function test_accountant_can_edit_pending_expense_and_totals_recalculate(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = $this->makePendingExpense($engineer);

        $this->actingAs($accountant)
            ->from('/finance')
            ->put("/expenses/{$expense->id}", [
                'category' => 'tools',
                'type' => 'cash',
                'vendor_name' => 'Corrected Vendor',
                'subtotal' => 200.00,
                'date' => now()->toDateString(),
            ])
            ->assertRedirect('/finance')
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('Corrected Vendor', $expense->vendor_name);
        $this->assertSame('tools', $expense->category);
        $this->assertSame('cash', $expense->type);
        $this->assertEquals(10.00, (float) $expense->vat_amount);
        $this->assertEquals(210.00, (float) $expense->grand_total);
        $this->assertSame('pending', $expense->status);
    }

    public function test_engineer_cannot_edit_someone_elses_expense(): void
    {
        $engineers = User::where('role_name', 'engineer')->take(2)->get();
        $expense = $this->makePendingExpense($engineers[0]);

        $this->actingAs($engineers[1])
            ->put("/expenses/{$expense->id}", [
                'category' => 'tools', 'type' => 'cash', 'subtotal' => 1, 'date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_approved_expense_cannot_be_edited(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = $this->makePendingExpense($engineer);
        $expense->update(['status' => 'approved']);

        $this->actingAs($accountant)
            ->put("/expenses/{$expense->id}", [
                'category' => 'tools', 'type' => 'cash', 'subtotal' => 1, 'date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_finance_page_renders_pending_rows_as_editable(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = $this->makePendingExpense($engineer);

        $this->actingAs($accountant)
            ->get('/finance')
            ->assertOk()
            ->assertSee('onPendingExpenseRowClick', false)
            ->assertSee('Click to edit ' . $expense->expense_number, false)
            ->assertSee('id="expenseForm"', false);
    }

    public function test_api_v1_expenses_mobile_endpoint(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $token = $engineer->createToken('test-mobile-token')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/expenses');

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => ['id', 'expense_number', 'vendor_name', 'grand_total', 'status']
                ]
            ]
        ]);
    }

    public function test_receipt_scanner_extracts_emarat_and_enoc_receipt_fields_and_matches_records(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $vehicle = \App\Models\Vehicle::create([
            'name' => 'Site Pickup',
            'registration_number' => 'DXB A 87910',
            'is_active' => true,
        ]);

        $card = \App\Models\CompanyCard::create([
            'card_name' => 'ENBD Fleet Card',
            'last_four' => '7965',
            'is_active' => true,
        ]);

        // 1. Emarat Fuel Receipt
        $emaratText = <<<TXT
Emarat
Dana
04-2613658
TRN:100293326300003
Tax Invoice
Date 06-11-2026 18:19:57
Receipt No: 788328
Payment Method: Bank
Token No: 518055******7965
Product: Special
Vehicle No: 87910
Item Special (C)
53.22 4.04 215.01
Total Amount D 215.01
VAT SUMMARY
CODE PERCENT VAT Amt
C 5% 10.24
Invoice No:
202611061275041788328
TXT;

        $emaratRes = $this->postJson(route('expenses.scan'), [
            'ocr_text' => $emaratText,
        ]);

        $emaratRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.vendor_name', 'Emarat - Dana')
            ->assertJsonPath('data.vendor_trn', '100293326300003')
            ->assertJsonPath('data.category', 'fuel')
            ->assertJsonPath('data.date', '2026-11-06')
            ->assertJsonPath('data.bill_number', '788328')
            ->assertJsonPath('data.type', 'card')
            ->assertJsonPath('data.card_last_four', '7965')
            ->assertJsonPath('data.company_card_id', $card->id)
            ->assertJsonPath('data.vehicle_number', '87910')
            ->assertJsonPath('data.vehicle_id', $vehicle->id)
            ->assertJsonPath('data.subtotal', 204.77)
            ->assertJsonPath('data.vat_amount', 10.24)
            ->assertJsonPath('data.vat_rate', 0.05)
            ->assertJsonPath('data.grand_total', 215.01);

        // 2. ENOC Fuel Receipt
        $enocText = <<<TXT
Tax Invoice
ENOC RETAIL LLC
P.O.BOX:5589,DUBAI,UAE
VAT REGISTRATION: 100221692500003
PAYMENT METHOD: BANK CARD
DATE: 21/10/2026 TIME: 8:07 PM
TOTAL: AED 180
CARD NUMBER: 534993******1648
RECEIPT NO: 593450
PAYMENT TRANSACTION NO:
0010492026102120070008919853
VEHICLE: 29980
PRODUCT QTY (LTR) AMOUNT
SPECIAL 42.05 171.43
TOTAL: AED 180
VAT : AED 8.57
VAT RATE : 5%
UNIT PRICE : AED 4.28
AUTH CODE: 557401
TXT;

        $enocRes = $this->postJson(route('expenses.scan'), [
            'ocr_text' => $enocText,
        ]);

        $enocRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.vendor_name', 'ENOC Retail LLC')
            ->assertJsonPath('data.vendor_trn', '100221692500003')
            ->assertJsonPath('data.category', 'fuel')
            ->assertJsonPath('data.date', '2026-10-21')
            ->assertJsonPath('data.bill_number', '593450')
            ->assertJsonPath('data.type', 'card')
            ->assertJsonPath('data.card_last_four', '1648')
            ->assertJsonPath('data.vehicle_number', '29980')
            ->assertJsonPath('data.subtotal', 171.43)
            ->assertJsonPath('data.vat_amount', 8.57)
            ->assertJsonPath('data.grand_total', 180);

        $this->assertStringContainsString('42.05 L @ AED 4.28', (string) $enocRes->json('data.description'));
    }

    public function test_receipt_scan_with_uploaded_file_requests_client_ocr_when_no_server_ocr_available(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $file = \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg', 600, 900);

        $response = $this->post(route('expenses.scan'), [
            'receipt' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('success', true);
    }

    public function test_expenses_page_renders_scan_endpoint_and_saves_scanned_ocr_metadata(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $page = $this->get('/expenses');
        $page->assertOk();
        $page->assertSee('data-receipt-scan-url="' . route('expenses.scan') . '"', false);
        $page->assertSee('data-store-url="' . route('expenses.store') . '"', false);
        $page->assertSee('id="expMethod"', false);
        $page->assertSee('id="expReceiptCurrent"', false);

        $vehicle = \App\Models\Vehicle::create([
            'name' => 'Fuel Van',
            'registration_number' => 'DXB B 29980',
            'is_active' => true,
        ]);

        $card = \App\Models\CompanyCard::create([
            'card_name' => 'ADCB Fuel Card',
            'last_four' => '1648',
            'is_active' => true,
        ]);

        $ocrPayload = json_encode([
            'vendor_name' => 'ENOC Retail LLC',
            'vendor_trn' => '100221692500003',
            'vehicle_number' => '29980',
            'card_last_four' => '1648',
            'grand_total' => 180.00,
        ]);

        $res = $this->post('/expenses', [
            'category' => 'fuel',
            'vehicle_id' => $vehicle->id,
            'type' => 'card',
            'company_card_id' => $card->id,
            'vendor_name' => 'ENOC Retail LLC',
            'vendor_trn' => '100221692500003',
            'bill_number' => '593450',
            'date' => '2026-10-21',
            'subtotal' => 171.43,
            'vat_rate' => 0.05,
            'description' => 'Fuel (Special) - 42.05 L @ AED 4.28 | Vehicle: 29980 | Card: •••• 1648',
            'ocr_data' => $ocrPayload,
        ]);

        $res->assertRedirect();

        $saved = Expense::where('bill_number', '593450')->first();
        $this->assertNotNull($saved);
        $this->assertEquals('100221692500003', $saved->vendor_trn);
        $this->assertEquals(180.00, (float) $saved->grand_total);
        $this->assertEquals($vehicle->id, $saved->vehicle_id);
        $this->assertEquals($card->id, $saved->company_card_id);
        $this->assertEquals('1648', $saved->ocr_data['card_last_four'] ?? null);
    }
}
