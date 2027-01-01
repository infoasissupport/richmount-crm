<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CompanyCard;
use App\Models\Expense;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\ExpenseRejectedNotification;
use App\Notifications\ExpenseSubmittedNotification;
use App\Services\ExpenseService;
use App\Services\ZohoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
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
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'Speedy Hardware Deira',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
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
        $vehicle = Vehicle::create(['name' => 'Site Pickup', 'registration_number' => 'DXB C 55120', 'is_active' => true]);
        $card = CompanyCard::create(['card_name' => 'Fuel Card', 'last_four' => '1234', 'is_active' => true]);

        $response = $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'ENOC Fuel Station',
            'date' => now()->toDateString(),
            'type' => 'card',
            'company_card_id' => $card->id,
            'vehicle_id' => $vehicle->id,
            'category' => 'fuel',
            'subtotal' => 150.00,
            'description' => 'Company car fuel',
        ]);

        $response->assertRedirect();

        $expense = Expense::where('vendor_name', 'ENOC Fuel Station')->first();
        $this->assertNotNull($expense);
        $this->assertEquals('card', $expense->type);
        $this->assertEquals($card->id, $expense->company_card_id);
        $this->assertEquals('pending', $expense->status);
    }

    public function test_credit_bill_is_owed_to_a_vendor_and_never_touches_petty_cash(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $balance = (float) $engineer->cash_balance;
        $bill = [
            'project_id' => Project::firstOrFail()->id,
            'date' => now()->toDateString(),
            'type' => 'credit_bill',
            'category' => 'meals',
            'grand_total' => 525,
            'payment_due_date' => now()->addDays(30)->toDateString(),
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ];

        $this->actingAs($engineer);
        $this->get(route('expenses.index'))->assertOk()->assertSee('value="credit_bill"', false);
        $this->post(route('expenses.store'), $bill)->assertSessionHasErrors('vendor_name');
        $this->post(route('expenses.store'), ['vendor_name' => 'Credit Supplier', 'payment_due_date' => now()->subDay()->toDateString()] + $bill)
            ->assertSessionHasErrors('payment_due_date');
        $this->post(route('expenses.store'), ['vendor_name' => 'Credit Supplier'] + $bill)->assertSessionHasNoErrors();

        $expense = Expense::where('vendor_name', 'Credit Supplier')->sole();
        $this->assertSame('credit_bill', $expense->type);
        $this->assertSame(now()->addDays(30)->toDateString(), $expense->payment_due_date->toDateString());
        $this->get(route('expenses.index', ['tab' => 'credit_bill']))->assertOk()
            ->assertSee($expense->expense_number)
            ->assertViewHas('expenses', fn ($rows) => $rows->every(fn (Expense $row) => $row->type === 'credit_bill'));

        app(ExpenseService::class)->approveExpense($expense, $accountant);
        $this->assertSame($balance, (float) $engineer->fresh()->cash_balance);

        // meals normally go to Zoho Expenses as already paid; on credit it is a bill still to be paid
        $log = app(ZohoService::class)->syncExpense($expense->fresh());
        $this->assertSame('create_bill', $log->action);
        $this->assertStringStartsWith('zh_bill_', $expense->fresh()->zoho_expense_id);
    }

    public function test_changing_a_credit_bill_to_cash_clears_its_due_date(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $data = [
            'project_id' => Project::firstOrFail()->id,
            'vendor_name' => 'Credit Supplier',
            'date' => now()->toDateString(),
            'category' => 'purchase',
            'grand_total' => 105,
            'payment_due_date' => now()->addWeek()->toDateString(),
        ];
        $this->actingAs($engineer)->post(route('expenses.store'), [
            'type' => 'credit_bill',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ] + $data)->assertSessionHasNoErrors();
        $expense = Expense::where('vendor_name', 'Credit Supplier')->sole();
        $expense->update(['status' => 'rejected']);

        $this->put(route('expenses.update', $expense), ['type' => 'cash'] + $data)->assertSessionHasNoErrors();

        $this->assertSame('cash', $expense->fresh()->type);
        $this->assertNull($expense->fresh()->payment_due_date);
    }

    public function test_every_role_must_attach_a_receipt_to_a_new_expense(): void
    {
        $data = [
            'project_id' => Project::firstOrFail()->id,
            'vendor_name' => 'No Receipt Supplier',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'grand_total' => 105,
        ];

        foreach (['engineer', 'estimation', 'accountant', 'super_admin'] as $role) {
            $user = User::where('role_name', $role)->firstOrFail();

            $this->actingAs($user)->post(route('expenses.store'), $data)
                ->assertSessionHasErrors(['receipt' => 'Attach the receipt or bill for this expense.']);
            $this->actingAs($user, 'sanctum')->postJson('/api/v1/expenses', $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('receipt');
        }

        $this->assertDatabaseMissing('expenses', ['vendor_name' => 'No Receipt Supplier']);
    }

    public function test_editing_an_expense_keeps_its_saved_receipt(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $data = [
            'project_id' => Project::firstOrFail()->id,
            'vendor_name' => 'Receipt Supplier',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'grand_total' => 105,
        ];
        $this->actingAs($engineer)->post(route('expenses.store'), [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ] + $data)->assertSessionHasNoErrors();
        $expense = Expense::where('vendor_name', 'Receipt Supplier')->sole();
        Storage::disk('public')->assertExists($expense->receipt_file);
        $expense->update(['status' => 'rejected']);

        $this->put(route('expenses.update', $expense), ['grand_total' => 210] + $data)->assertSessionHasNoErrors();

        $this->assertSame($expense->receipt_file, $expense->fresh()->receipt_file);
        $this->assertEquals(210, $expense->fresh()->grand_total);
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

    public function test_transfer_can_be_sent_by_card(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());
        $recipient = User::where('role_name', 'engineer')->firstOrFail();

        $this->post('/transfers', [
            'to_user_id' => $recipient->id,
            'amount' => 300,
            'payment_method' => 'card',
            'notes' => 'Float sent by card',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('transfers', ['notes' => 'Float sent by card', 'payment_method' => 'card']);
    }

    public function test_transfer_records_the_disbursing_engineer(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());
        [$sender, $recipient] = User::where('role_name', 'engineer')->take(2)->get();

        $this->post('/transfers', [
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'amount' => 750,
            'payment_method' => 'cash',
            'notes' => 'Engineer to engineer float handover',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer = Transfer::where('notes', 'Engineer to engineer float handover')->firstOrFail();
        $this->assertEquals($sender->id, $transfer->from_user_id);
        $this->assertEquals($recipient->id, $transfer->to_user_id);
    }

    public function test_engineer_can_choose_cross_branch_petty_cash_recipients_for_transfer(): void
    {
        $engineer = User::where('role_name', 'engineer')->where('all_branches', false)->firstOrFail();
        $otherBranch = Branch::where('id', '!=', $engineer->branch_id)->firstOrFail();
        $otherBranchEngineer = User::create([
            'name' => 'Branch Two Engineer',
            'email' => 'branch2eng@richmount.test',
            'password' => 'password',
            'role_name' => 'engineer',
            'branch_id' => $otherBranch->id,
            'all_branches' => false,
            'is_active' => true,
        ]);
        $otherBranchEngineer->assignRole('engineer');

        $this->actingAs($engineer);

        $response = $this->get('/expenses');

        $response->assertOk();
        $response->assertSee('const selfId = "";', false);
        $response->assertViewHas('transferRecipients', function ($recipients) use ($otherBranchEngineer) {
            $expected = User::whereIn('role_name', User::pettyCashRoleNames())
                ->where('is_active', true)
                ->pluck('id')
                ->sort()
                ->values();

            return $recipients->pluck('id')->sort()->values()->all() === $expected->all()
                && $recipients->contains('id', $otherBranchEngineer->id);
        });

        // Mobile API also returns cross-branch recipients
        $apiRecipients = collect($this->actingAs($engineer, 'sanctum')
            ->getJson('/api/v1/expenses/meta')
            ->assertOk()
            ->json('transfer_recipients'));
        $this->assertTrue($apiRecipients->contains('id', $otherBranchEngineer->id));

        // Submitting an internal transfer to the other branch engineer succeeds
        $this->actingAs($engineer)->post('/transfers', [
            'from_user_id' => $engineer->id,
            'to_user_id' => $otherBranchEngineer->id,
            'amount' => 250,
            'payment_method' => 'cash',
            'notes' => 'Cross-branch petty cash transfer',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $transfer = Transfer::where('notes', 'Cross-branch petty cash transfer')->firstOrFail();
        $this->assertSame($otherBranchEngineer->id, $transfer->to_user_id);
        $this->assertSame('pending', $transfer->status);
    }

    public function test_transfer_rejects_same_disbursing_and_receiving_engineer(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        $this->post('/transfers', [
            'from_user_id' => $engineer->id,
            'to_user_id' => $engineer->id,
            'amount' => 750,
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('from_user_id');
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
        return app(ExpenseService::class)->createExpense([
            'category' => 'purchase',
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
                'category' => 'asset_purchase',
                'type' => 'cash',
                'vendor_name' => 'Corrected Vendor',
                'subtotal' => 200.00,
                'date' => now()->toDateString(),
            ])
            ->assertRedirect('/finance')
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('Corrected Vendor', $expense->vendor_name);
        $this->assertSame('asset_purchase', $expense->category);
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
                'category' => 'asset_purchase', 'type' => 'cash', 'subtotal' => 1, 'date' => now()->toDateString(),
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
                'category' => 'asset_purchase', 'type' => 'cash', 'subtotal' => 1, 'date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_accountant_expense_bills_render_pending_rows_as_editable(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $accountant = User::where('role_name', 'accountant')->first();
        $expense = $this->makePendingExpense($engineer);

        $this->actingAs($accountant)
            ->get('/expenses')
            ->assertOk()
            ->assertSee('onPendingExpenseRowClick', false)
            ->assertSee('Click to edit '.$expense->expense_number, false)
            ->assertSee('id="expenseForm"', false);
    }

    public function test_accountant_expense_bills_show_three_pending_cards_per_page(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $project = Project::first();

        foreach (range(1, 4) as $index) {
            $this->actingAs($engineer)->post('/expenses', [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
                'project_id' => $project->id,
                'branch_id' => $engineer->branch_id,
                'vendor_name' => 'Paged Vendor '.$index,
                'date' => now()->toDateString(),
                'type' => 'cash',
                'category' => 'asset_purchase',
                'subtotal' => 50,
            ])->assertRedirect();
        }

        $pendingTotal = Expense::where('status', 'pending')->count();
        $accountant = User::where('role_name', 'accountant')->first();

        $this->actingAs($accountant)->get('/expenses')
            ->assertOk()
            ->assertViewHas('pendingExpenses', fn ($paginator) => $paginator->count() === 3 && $paginator->total() === $pendingTotal)
            ->assertSee('pending_page=2', false);

        $this->actingAs($accountant)->get('/expenses?pending_page=2')
            ->assertOk()
            ->assertViewHas('pendingExpenses', fn ($paginator) => $paginator->currentPage() === 2 && $paginator->count() >= 1);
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
                    '*' => ['id', 'expense_number', 'vendor_name', 'grand_total', 'status'],
                ],
            ],
        ]);
    }

    public function test_receipt_scanner_extracts_emarat_and_enoc_receipt_fields_and_matches_records(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $vehicle = Vehicle::create([
            'name' => 'Site Pickup',
            'registration_number' => 'DXB A 87910',
            'is_active' => true,
        ]);

        $card = CompanyCard::create([
            'card_name' => 'ENBD Fleet Card',
            'last_four' => '7965',
            'is_active' => true,
        ]);

        // 1. Emarat Fuel Receipt
        $emaratText = <<<'TXT'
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
        $enocText = <<<'TXT'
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

        $file = UploadedFile::fake()->image('receipt.jpg', 600, 900);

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
        $page->assertSee('data-receipt-scan-url="'.route('expenses.scan').'"', false);
        $page->assertSee('data-store-url="'.route('expenses.store').'"', false);
        $page->assertSee('id="expMethod"', false);
        $page->assertSee('id="expReceiptCurrent"', false);

        $vehicle = Vehicle::create([
            'name' => 'Fuel Van',
            'registration_number' => 'DXB B 29980',
            'is_active' => true,
        ]);

        $card = CompanyCard::create([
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
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'fuel',
            'vehicle_id' => $vehicle->id,
            'type' => 'card',
            'company_card_id' => $card->id,
            'vendor_name' => 'ENOC Retail LLC',
            'vendor_trn' => '100221692500003',
            'bill_number' => '593450',
            'date' => now()->toDateString(),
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

    public function test_receipt_scanner_reads_supplier_tax_invoice_references(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $invoice = "PURELINE FIBERGLASS LLC\nPO Box.98925, Abu Hail, Dubai, UAE\nTRN:100495802900003\nTAX INVOICE\n"
            ."Invoice Date 21-Nov-2026\nInvoice No. PLF-5783/2026\nLPO No. 696\nTerms 0\nJob Details : P-5445\n";

        $data = $this->postJson(route('expenses.scan'), ['ocr_text' => $invoice])->assertOk()->json('data');

        $this->assertSame('100495802900003', $data['vendor_trn']);
        $this->assertSame('2026-11-21', $data['date']);
        $this->assertSame('PLF-5783/2026', $data['bill_number']);
        $this->assertSame('696', $data['lpo_number']);
        $this->assertSame('0', $data['payment_terms']);
        $this->assertSame('P-5445', $data['job_reference']);
    }

    public function test_expense_saves_and_edits_invoice_reference_fields(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase', 'type' => 'cash', 'subtotal' => 1500, 'date' => now()->toDateString(),
            'vendor_name' => 'Pureline Fiberglass LLC', 'vendor_trn' => '100495802900003',
            'bill_number' => 'PLF-5783/2026', 'lpo_number' => '696', 'payment_terms' => '0', 'job_reference' => 'P-5445',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $expense = Expense::where('bill_number', 'PLF-5783/2026')->firstOrFail();
        $this->assertSame(['696', '0', 'P-5445', '100495802900003'], [$expense->lpo_number, $expense->payment_terms, $expense->job_reference, $expense->vendor_trn]);
        $this->assertSame('696', $expense->editPayload()['lpo_number']);

        $expense->update(['status' => 'rejected']);
        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase', 'type' => 'cash', 'subtotal' => 1500, 'date' => now()->toDateString(),
            'lpo_number' => '700', 'payment_terms' => '30 days', 'job_reference' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame(['700', '30 days', null], [$expense->lpo_number, $expense->payment_terms, $expense->job_reference]);
    }

    public function test_expense_line_items_drive_totals_and_are_replaced_on_edit(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase', 'type' => 'cash', 'date' => now()->toDateString(), 'vat_rate' => '0.05',
            'subtotal' => '1', // ignored: the lines decide the totals
            'items' => [
                ['description' => 'PVC Cylindrical Vertical Tank', 'quantity' => '1', 'rate' => '1500'],
                ['description' => 'Delivery', 'quantity' => '2', 'rate' => '50'],
                ['description' => '', 'quantity' => '1', 'rate' => ''], // blank row is dropped
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $expense = Expense::latest('id')->firstOrFail();
        $this->assertEquals(1600.00, (float) $expense->subtotal);
        $this->assertEquals(80.00, (float) $expense->vat_amount);
        $this->assertEquals(1680.00, (float) $expense->grand_total);
        $this->assertCount(2, $expense->items);
        $this->assertEquals([1500.00, 75.00, 1575.00], [(float) $expense->items[0]->gross, (float) $expense->items[0]->vat_amount, (float) $expense->items[0]->amount]);
        $this->assertSame('Delivery', $expense->editPayload()['items'][1]['description']);

        // editing a rejected expense replaces the lines; removing them all falls back to the typed amount
        $expense->update(['status' => 'rejected']);
        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase', 'type' => 'cash', 'date' => now()->toDateString(), 'vat_rate' => '0',
            'items' => [['description' => 'Tank only', 'quantity' => '1', 'rate' => '1500']],
        ])->assertSessionHasNoErrors();
        $expense->refresh();
        $this->assertCount(1, $expense->items);
        $this->assertEquals(1500.00, (float) $expense->grand_total);

        $expense->update(['status' => 'rejected']);
        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase', 'type' => 'cash', 'date' => now()->toDateString(), 'vat_rate' => '0.05', 'subtotal' => '200',
        ])->assertSessionHasNoErrors();
        $expense->refresh();
        $this->assertCount(0, $expense->items);
        $this->assertEquals(210.00, (float) $expense->grand_total);
    }

    public function test_expense_without_amount_or_lines_is_rejected(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase', 'type' => 'cash', 'date' => now()->toDateString(),
            'items' => [['description' => '', 'quantity' => '1', 'rate' => '']],
        ])->assertSessionHasErrors('subtotal');
    }

    public function test_vendor_address_is_scanned_saved_and_editable(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $invoice = "PURELINE FIBERGLASS LLC\nZAKHIR BUSINESS CENTRE, OFFICE No.102, Near Abuhail Park\n"
            ."PO Box.98925, Abu Hail, Dubai, UAE. Tel. +971 4 2659337\nTRN:100495802900003\nTAX INVOICE\n"
            ."Bill To : RICH MOUNT CONTRACTING & INTERIORS L.L.C\nAL WASL BUILDING, OFFICE NO. 05,\n";

        $address = $this->postJson(route('expenses.scan'), ['ocr_text' => $invoice])->assertOk()->json('data.vendor_address');
        $this->assertStringContainsString('ZAKHIR BUSINESS CENTRE', $address);
        $this->assertStringContainsString('PO Box.98925', $address);
        $this->assertStringNotContainsString('AL WASL', $address); // the customer's Bill To address is not the vendor's

        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase', 'type' => 'cash', 'subtotal' => 100, 'date' => now()->toDateString(),
            'vendor_name' => 'Pureline Fiberglass LLC', 'vendor_address' => $address,
        ])->assertSessionHasNoErrors();

        $expense = Expense::latest('id')->firstOrFail();
        $this->assertSame($address, $expense->vendor_address);
        $this->assertSame($address, $expense->editPayload()['vendor_address']);
    }

    public function test_receipt_scanner_reads_invoice_line_items(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $invoice = "TAX INVOICE\nInvoice No. PLF-5783/2026\nSl# Description Qty. Rate Gross VAT Amount Inc. VAT\n"
            ."1 PVC CYLINDRICAL VERTICAL TANK 1 1,500.00 1,500.00 75.00 1,575.00\nCapacity: 1000usg\n";

        $data = $this->postJson(route('expenses.scan'), ['ocr_text' => $invoice])->assertOk()->json('data');

        $this->assertCount(1, $data['items']);
        $this->assertSame('PVC CYLINDRICAL VERTICAL TANK', $data['items'][0]['description']);
        $this->assertEquals([1, 1500, 1500, 75], [$data['items'][0]['quantity'], $data['items'][0]['rate'], $data['items'][0]['gross'], $data['items'][0]['vat_amount']]);
        $this->assertEquals(1500, $data['subtotal']);
        $this->assertStringContainsString('PVC CYLINDRICAL VERTICAL TANK', (string) $data['description']);
    }

    public function test_receipt_scanner_extracts_trn_company_address_lpo_and_description_from_two_column_tax_invoices(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $invoice = <<<'TXT'
TAX INVOICE
PURELINE FIBERGLASS LLC
ZAKHIR BUSINESS CENTRE, OFFICE No.102, Near Abuhail Park   Invoice No. PLF-5783/2026
PO Box.98925, Abu Hail, Dubai, UAE. Tel. +971 4 2659337    Date: 21-Nov-2026
Tax Reg. No: 100 4958 0290 0003
Bill To : RICH MOUNT CONTRACTING & INTERIORS L.L.C
TRN: 100999999900003
P.O. No.: PO-2026-88
Sl# Description Qty. Rate Gross VAT Amount Inc. VAT
1 PVC CYLINDRICAL VERTICAL TANK 1 1,500.00 1,500.00 75.00 1,575.00
Total AED 1,575.00
TXT;

        $data = $this->postJson(route('expenses.scan'), ['ocr_text' => $invoice])->assertOk()->json('data');

        $this->assertSame('100495802900003', $data['vendor_trn']);
        $this->assertSame('PURELINE FIBERGLASS LLC', $data['vendor_name']);
        $this->assertStringContainsString('ZAKHIR BUSINESS CENTRE', (string) $data['vendor_address']);
        $this->assertStringContainsString('PO Box.98925', (string) $data['vendor_address']);
        $this->assertStringNotContainsString('PLF-5783/2026', (string) $data['vendor_address']);
        $this->assertSame('PO-2026-88', $data['lpo_number']);
        $this->assertSame('PVC CYLINDRICAL VERTICAL TANK', $data['description']);
    }

    public function test_receipt_scanner_does_not_pick_bill_to_company_or_po_box_as_lpo(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $invoice = <<<'TXT'
AL AMAL HARDWARE
P.O. Box 12345, Deira, Dubai, UAE
TRN: 100111222300003
Bill To: RICH MOUNT CONTRACTING & INTERIORS L.L.C
LPO No.
Terms: 30 days
Cement Bags 50kg   1,200.00
Total AED 1,260.00
TXT;

        $data = $this->postJson(route('expenses.scan'), ['ocr_text' => $invoice])->assertOk()->json('data');

        $this->assertSame('AL AMAL HARDWARE', $data['vendor_name']);
        $this->assertSame('100111222300003', $data['vendor_trn']);
        $this->assertStringContainsString('P.O. Box 12345', (string) $data['vendor_address']);
        $this->assertNull($data['lpo_number']);
        $this->assertStringContainsString('Cement Bags 50kg', (string) $data['description']);
    }

    public function test_accountants_are_notified_when_engineer_submits_expense_via_web_or_api(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::firstOrFail();

        $accountant->notifications()->delete();

        // 1. Web submission
        $this->actingAs($engineer)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'Test Notification Hardware',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'subtotal' => 113.00,
            'description' => 'Site consumables',
        ])->assertRedirect();

        $webExpense = Expense::where('vendor_name', 'Test Notification Hardware')->firstOrFail();

        $notification = $accountant->notifications()->latest('created_at')->first();
        $this->assertNotNull($notification);
        $this->assertSame(ExpenseSubmittedNotification::class, $notification->type);
        $this->assertSame('expense', $notification->data['type']);
        $this->assertSame($webExpense->id, $notification->data['expense_id']);
        $this->assertSame("New Expense Submitted: {$webExpense->expense_number}", $notification->data['title']);
        $this->assertSame('/expenses#pendingExpensesTable', $notification->data['link']);

        // Notification appears in the accountant's notifications API feed & topbar
        $this->actingAs($accountant)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'expense',
                'title' => "New Expense Submitted: {$webExpense->expense_number}",
                'link' => '/expenses#pendingExpensesTable',
            ]);

        // 2. Mobile API submission
        $accountant->notifications()->delete();

        $this->actingAs($engineer, 'sanctum')->postJson('/api/v1/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'Mobile App Hardware',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'subtotal' => 50.00,
            'description' => 'Mobile receipt',
        ])->assertCreated();

        $apiExpense = Expense::where('vendor_name', 'Mobile App Hardware')->firstOrFail();
        $apiNotification = $accountant->notifications()->latest('created_at')->first();
        $this->assertNotNull($apiNotification);
        $this->assertSame($apiExpense->id, $apiNotification->data['expense_id']);
    }

    public function test_engineer_is_notified_when_accountant_rejects_expense(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::firstOrFail();

        $this->actingAs($engineer)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $engineer->branch_id,
            'vendor_name' => 'Rejected Receipt Vendor',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'subtotal' => 200.00,
            'description' => 'Unclear bill',
        ])->assertRedirect();

        $expense = Expense::where('vendor_name', 'Rejected Receipt Vendor')->firstOrFail();
        $engineer->notifications()->delete();

        $this->actingAs($accountant)->post(route('finance.expenses.reject', $expense), [
            'reason' => 'Missing tax invoice copy',
        ])->assertRedirect();

        $this->assertSame('rejected', $expense->fresh()->status);

        $notification = $engineer->notifications()->latest('created_at')->first();
        $this->assertNotNull($notification);
        $this->assertSame(ExpenseRejectedNotification::class, $notification->type);
        $this->assertSame('expense', $notification->data['type']);
        $this->assertSame($expense->id, $notification->data['expense_id']);
        $this->assertSame("Expense Rejected: {$expense->expense_number}", $notification->data['title']);
        $this->assertStringContainsString('Missing tax invoice copy', $notification->data['text']);
        $this->assertSame('/expenses?tab=rejected#expensesTable', $notification->data['link']);

        $this->actingAs($engineer)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'expense',
                'title' => "Expense Rejected: {$expense->expense_number}",
                'link' => '/expenses?tab=rejected#expensesTable',
            ]);
    }

    public function test_engineer_can_edit_and_resubmit_rejected_expense_via_web_and_api(): void
    {
        $engineers = User::where('role_name', 'engineer')->take(2)->get();
        $owner = $engineers[0];
        $otherEngineer = $engineers[1];
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $project = Project::firstOrFail();

        $expense = $this->makePendingExpense($owner);
        $this->actingAs($accountant)->post(route('finance.expenses.reject', $expense), [
            'reason' => 'Wrong invoice total',
        ])->assertRedirect();

        $expense->refresh();
        $this->assertSame('rejected', $expense->status);

        // Rejected expense shows Edit & Resubmit on engineer's rejected tab, not to another engineer
        $this->actingAs($owner)
            ->get('/expenses?tab=rejected')
            ->assertOk()
            ->assertSee("aria-label=\"Edit &amp; Resubmit {$expense->expense_number}\"", false)
            ->assertSee('Wrong invoice total');

        $this->actingAs($otherEngineer)
            ->put("/expenses/{$expense->id}", [
                'category' => 'asset_purchase',
                'type' => 'cash',
                'vendor_name' => 'Tamper',
                'subtotal' => 99,
                'date' => now()->toDateString(),
            ])
            ->assertForbidden();

        // Owner edits & resubmits via web -> returns to pending, clears rejection/approver fields, notifies accountant
        $accountant->notifications()->delete();

        $this->actingAs($owner)
            ->from('/expenses?tab=rejected')
            ->put("/expenses/{$expense->id}", [
                'project_id' => $project->id,
                'category' => 'asset_purchase',
                'type' => 'cash',
                'vendor_name' => 'Corrected Hardware Store',
                'subtotal' => 250.00,
                'date' => now()->toDateString(),
                'description' => 'Updated invoice copy',
            ])
            ->assertRedirect('/expenses?tab=rejected')
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('pending', $expense->status);
        $this->assertNull($expense->rejection_reason);
        $this->assertNull($expense->approved_by_id);
        $this->assertNull($expense->approved_at);
        $this->assertSame('Corrected Hardware Store', $expense->vendor_name);
        $this->assertEquals(262.50, (float) $expense->grand_total);

        $notification = $accountant->notifications()->latest('created_at')->first();
        $this->assertNotNull($notification);
        $this->assertSame("Expense Resubmitted: {$expense->expense_number}", $notification->data['title']);

        // Reject again and verify mobile API returns can_edit=true and supports resubmission
        $this->actingAs($accountant)->post(route('finance.expenses.reject', $expense), [
            'reason' => 'Missing LPO number',
        ])->assertRedirect();

        $listJson = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/expenses?tab=rejected')
            ->assertOk()
            ->json('data.data');
        $row = collect($listJson)->firstWhere('id', $expense->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['can_edit']);
        $this->assertSame('rejected', $row['edit_payload']['status']);

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/expenses/{$expense->id}", [
                '_method' => 'PUT',
                'project_id' => $project->id,
                'category' => 'asset_purchase',
                'type' => 'cash',
                'vendor_name' => 'Corrected Hardware Store',
                'lpo_number' => 'LPO-900',
                'subtotal' => 250.00,
                'date' => now()->toDateString(),
            ])
            ->assertOk()
            ->assertJsonPath('expense.status', 'pending')
            ->assertJsonPath('expense.lpo_number', 'LPO-900');
    }

    public function test_project_engineers_do_not_see_the_zoho_petty_cash_account(): void
    {
        foreach (['engineer' => false, 'accountant' => true] as $role => $seesAccount) {
            $user = User::where('role_name', $role)->firstOrFail();
            $user->update(['zoho_petty_cash_account_id' => "ZOHO-ACC-{$role}"]);
            $page = $this->actingAs($user)->get(route('expenses.index'))->assertOk()->assertSee('id="cashList"', false);

            foreach (['Zoho Petty Cash', 'Zoho account', "ZOHO-ACC-{$role}"] as $text) {
                $seesAccount ? $page->assertSee($text) : $page->assertDontSee($text);
            }
        }
    }

    public function test_estimation_user_has_petty_cash_expenses_and_internal_transfers(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->where('branch_id', $estimator->branch_id)->firstOrFail();
        $project = Project::firstOrFail();

        $estimator->update(['cash_balance' => 0]);

        // Even with all_branches = true, Estimation sees only their own cash & expenses/transfers
        $otherExpense = $this->makePendingExpense($engineer);

        $this->actingAs($estimator)->get('/expenses')
            ->assertOk()
            ->assertSee('My Cash in Hand')
            ->assertSee('Add Expense')
            ->assertSee('New Transfer')
            ->assertDontSee($otherExpense->expense_number);

        $this->actingAs($estimator)->get(route('expenses.ledger', $engineer))->assertForbidden();

        // Accountant allocates AED 1,000 to Estimation from Main Float; Estimation confirms receipt
        $this->actingAs($accountant)->post('/transfers', [
            'from_user_id' => '',
            'to_user_id' => $estimator->id,
            'amount' => 1000,
            'payment_method' => 'cash',
            'notes' => 'Estimation office float',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $allocation = Transfer::where('notes', 'Estimation office float')->firstOrFail();
        $this->assertTrue($allocation->isCashAllocation());

        $this->actingAs($estimator)->post(route('finance.transfers.approve', $allocation))->assertRedirect();
        $this->assertEquals(1000.00, (float) $estimator->fresh()->cash_balance);

        // Estimation records a cash expense (AED 100 + 5 VAT = 105) -> Accountant approves -> balance 895
        $this->actingAs($estimator)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $estimator->branch_id,
            'vendor_name' => 'Plotter Print Shop',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'subtotal' => 100.00,
            'description' => 'Drawing prints',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $estExpense = Expense::where('vendor_name', 'Plotter Print Shop')->firstOrFail();
        $this->actingAs($accountant)->post(route('finance.expenses.approve', $estExpense))->assertRedirect();
        $this->assertEquals(895.00, (float) $estimator->fresh()->cash_balance);

        // Estimation transfers AED 200 to Engineer -> Engineer accepts -> balances update immediately without Accountant verification
        $engBalanceBefore = (float) $engineer->fresh()->cash_balance;

        $this->actingAs($estimator)->post('/transfers', [
            'from_user_id' => $estimator->id,
            'to_user_id' => $engineer->id,
            'amount' => 200,
            'payment_method' => 'cash',
            'notes' => 'Estimation to engineer handover',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $peerTransfer = Transfer::where('notes', 'Estimation to engineer handover')->firstOrFail();
        $this->assertTrue($peerTransfer->isEngineerToEngineer());

        $this->actingAs($engineer)->post(route('finance.transfers.approve', $peerTransfer))->assertRedirect();
        $this->assertSame('approved', $peerTransfer->fresh()->status);

        $this->assertEquals(695.00, (float) $estimator->fresh()->cash_balance);
        $this->assertEquals($engBalanceBefore + 200, (float) $engineer->fresh()->cash_balance);

        // Mobile API returns Estimation's own cash_in_hand and recipients including Engineer & Accountant
        $this->actingAs($estimator, 'sanctum')
            ->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonPath('kpis.cash_in_hand', 695);
    }

    public function test_accountant_has_personal_petty_cash_expense_creation_and_internal_transfers(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $project = Project::firstOrFail();

        $accountant->update(['cash_balance' => 0]);
        $estimatorBalanceBefore = (float) $estimator->fresh()->cash_balance;

        // Accountant sees Add Expense, My Petty Cash sender option, and staff rows in Cash in Hand & Reports
        $this->actingAs($accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('Add Expense')
            ->assertSee("My Petty Cash ({$accountant->name})")
            ->assertSee($estimator->name)
            ->assertSee($accountant->name);

        $this->actingAs($accountant)->get('/reports?type=cash')
            ->assertOk()
            ->assertSee($estimator->name)
            ->assertSee($accountant->name);

        // Super Admin allocates AED 1,500 from Main Float to Accountant; Accountant confirms receipt
        $this->actingAs($superAdmin)->post('/transfers', [
            'from_user_id' => '',
            'to_user_id' => $accountant->id,
            'amount' => 1500,
            'payment_method' => 'cash',
            'notes' => 'Accountant petty cash float',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $allocation = Transfer::where('notes', 'Accountant petty cash float')->firstOrFail();
        $this->actingAs($accountant)->post(route('finance.transfers.approve', $allocation))->assertRedirect();
        $this->assertEquals(1500.00, (float) $accountant->fresh()->cash_balance);

        // Accountant records a cash expense -> auto-approved immediately -> balance debits without manual approval
        $this->actingAs($accountant)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'branch_id' => $accountant->branch_id,
            'vendor_name' => 'Office Courier LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'other',
            'subtotal' => 100.00,
            'description' => 'Document courier',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $accExpense = Expense::where('vendor_name', 'Office Courier LLC')->firstOrFail();
        $this->assertSame('approved', $accExpense->status);
        $this->assertEquals($accountant->id, $accExpense->approved_by_id);
        $this->assertEquals($accountant->id, $accExpense->verified_by_id);
        $this->assertEquals(1395.00, (float) $accountant->fresh()->cash_balance);

        // Accountant transfers AED 300 from My Petty Cash to Estimation -> Estimation accepts -> balances update immediately
        $this->actingAs($accountant)->post('/transfers', [
            'from_user_id' => $accountant->id,
            'to_user_id' => $estimator->id,
            'amount' => 300,
            'payment_method' => 'cash',
            'notes' => 'Accountant to estimation handover',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $accTransfer = Transfer::where('notes', 'Accountant to estimation handover')->firstOrFail();
        $this->assertTrue($accTransfer->isEngineerToEngineer());

        $this->actingAs($estimator)->post(route('finance.transfers.approve', $accTransfer))->assertRedirect();
        $this->assertSame('approved', $accTransfer->fresh()->status);

        $this->assertEquals(1095.00, (float) $accountant->fresh()->cash_balance);
        $this->assertEquals($estimatorBalanceBefore + 300, (float) $estimator->fresh()->cash_balance);

        // Mobile API meta includes Estimation & Accountant in transfer_recipients
        $recipients = collect($this->actingAs($accountant, 'sanctum')
            ->getJson('/api/v1/expenses/meta')
            ->assertOk()
            ->json('transfer_recipients'));
        $this->assertTrue($recipients->contains('id', $estimator->id));
        $this->assertTrue($recipients->contains('id', $accountant->id));
    }

    public function test_expense_entry_with_vat_included_amount_extracts_subtotal_and_vat(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $project = Project::whereIn('status', ['open', 'inprogress'])->firstOrFail();

        $this->actingAs($engineer);

        // Form renders Amount Incl. VAT (AED) backed by grand_total
        $this->get('/expenses')
            ->assertOk()
            ->assertSee('Amount Incl. VAT (AED)')
            ->assertSee('name="grand_total"', false);

        // Entering AED 180 with 5% UAE VAT splits into 171.43 subtotal + 8.57 VAT = 180.00 grand_total
        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'vendor_name' => 'ENOC Retail LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'grand_total' => 180.00,
            'vat_rate' => '0.05',
            'description' => 'Site supplies',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $expense = Expense::where('vendor_name', 'ENOC Retail LLC')->latest('id')->firstOrFail();
        $this->assertEquals(171.43, (float) $expense->subtotal);
        $this->assertEquals(8.57, (float) $expense->vat_amount);
        $this->assertEquals(180.00, (float) $expense->grand_total);
        $this->assertEquals(180.00, (float) ($expense->editPayload()['grand_total'] ?? 0));

        // Updating after rejection with AED 210 recalculates subtotal = 200.00 and VAT = 10.00
        $expense->update(['status' => 'rejected']);
        $this->put("/expenses/{$expense->id}", [
            'project_id' => $project->id,
            'vendor_name' => 'ENOC Retail LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'grand_total' => 210.00,
            'vat_rate' => '0.05',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertEquals(200.00, (float) $expense->subtotal);
        $this->assertEquals(10.00, (float) $expense->vat_amount);
        $this->assertEquals(210.00, (float) $expense->grand_total);

        // Zero-rated VAT keeps subtotal = grand_total with 0.00 VAT
        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'project_id' => $project->id,
            'vendor_name' => 'Zero Rated Vendor LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'asset_purchase',
            'grand_total' => 180.00,
            'vat_rate' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $zeroRated = Expense::where('vendor_name', 'Zero Rated Vendor LLC')->latest('id')->firstOrFail();
        $this->assertEquals(180.00, (float) $zeroRated->subtotal);
        $this->assertEquals(0.00, (float) $zeroRated->vat_amount);
        $this->assertEquals(180.00, (float) $zeroRated->grand_total);
    }

    public function test_expense_history_can_be_limited_to_a_date_period(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();

        foreach (['EXP-PERIOD-NEW' => now(), 'EXP-PERIOD-OLD' => now()->subDays(40)] as $number => $date) {
            Expense::create([
                'expense_number' => $number,
                'branch_id' => $branch->id,
                'user_id' => $admin->id,
                'category' => 'purchase',
                'vendor_name' => 'Period Vendor',
                'date' => $date->toDateString(),
                'type' => 'cash',
                'subtotal' => 100,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'grand_total' => 100,
                'status' => 'pending',
            ]);
        }

        $history = fn (array $filters) => app(ExpenseService::class)
            ->expenseHistory($admin, $filters + ['search' => 'EXP-PERIOD'])
            ->pluck('expense_number')
            ->all();

        $this->assertSame(['EXP-PERIOD-NEW'], $history(['period' => '30']));
        $this->assertEqualsCanonicalizing(['EXP-PERIOD-NEW', 'EXP-PERIOD-OLD'], $history(['period' => 'all']));
    }

    public function test_expense_invoice_date_must_be_in_current_year_and_not_in_the_future(): void
    {
        Storage::fake('public');

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $yearStart = now()->startOfYear()->toDateString();
        $today = now()->toDateString();
        $previousYearDate = now()->startOfYear()->subDay()->toDateString();
        $futureDate = now()->addDay()->toDateString();

        $this->actingAs($engineer);

        $indexResponse = $this->get('/expenses');
        $indexResponse->assertOk();
        $indexResponse->assertSee('min="'.$yearStart.'"', false);
        $indexResponse->assertSee('max="'.$today.'"', false);

        $basePayload = [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'Date Guard Vendor',
            'subtotal' => 100,
            'vat_rate' => '0',
        ];

        $this->post('/expenses', $basePayload + ['date' => $previousYearDate])
            ->assertSessionHasErrors('date');

        $this->post('/expenses', $basePayload + ['date' => $futureDate])
            ->assertSessionHasErrors('date');

        $this->post('/expenses', $basePayload + ['date' => $yearStart])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense = Expense::where('vendor_name', 'Date Guard Vendor')->latest('id')->firstOrFail();
        $expense->update(['status' => 'rejected']);

        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'Date Guard Vendor',
            'subtotal' => 100,
            'vat_rate' => '0',
            'date' => $futureDate,
        ])->assertSessionHasErrors('date');

        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'Date Guard Vendor',
            'subtotal' => 100,
            'vat_rate' => '0',
            'date' => $previousYearDate,
        ])->assertSessionHasErrors('date');

        $this->put("/expenses/{$expense->id}", [
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'Date Guard Vendor',
            'subtotal' => 100,
            'vat_rate' => '0',
            'date' => $today,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_rejected_expense_view_payload_shows_rejected_by_instead_of_approved_by(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();

        $expense = Expense::create([
            'expense_number' => 'EXP-REJECT-VIEW-1',
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'fuel',
            'vendor_name' => 'ENOC Retail LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'status' => 'pending',
        ]);

        app(ExpenseService::class)->rejectExpense($expense, 'Missing receipt image', $accountant);
        $expense->refresh()->load(['approvedBy', 'branch', 'user']);

        $rejectedPayload = $expense->viewPayload();
        $expectedActor = $accountant->name.' · '.now()->format('d M Y');

        $this->assertNull($rejectedPayload['summary']['approval']);
        $this->assertSame($expectedActor, $rejectedPayload['summary']['rejection']);
        $this->assertSame(['Rejected By', $expectedActor], collect($rejectedPayload['sections']['Expense'])->firstWhere(0, 'Rejected By'));
        $this->assertNull(collect($rejectedPayload['sections']['Expense'])->firstWhere(0, 'Approved By'));

        $this->actingAs($engineer)
            ->get('/expenses?tab=rejected')
            ->assertOk()
            ->assertSee('Rejected by ', false)
            ->assertDontSee('"approval":"'.$expectedActor.'"', false);

        app(ExpenseService::class)->approveExpense($expense, $accountant);
        $expense->refresh()->load(['approvedBy', 'branch', 'user']);

        $approvedPayload = $expense->viewPayload();
        $this->assertSame($expectedActor, $approvedPayload['summary']['approval']);
        $this->assertNull($approvedPayload['summary']['rejection']);
        $this->assertSame(['Approved By', $expectedActor], collect($approvedPayload['sections']['Expense'])->firstWhere(0, 'Approved By'));
        $this->assertNull(collect($approvedPayload['sections']['Expense'])->firstWhere(0, 'Rejected By'));
    }

    public function test_rejected_expense_can_be_voided_via_web_and_mobile_api(): void
    {
        $engineers = User::where('role_name', 'engineer')->get();
        $engineer = $engineers->firstOrFail();
        $otherEngineer = $engineers->count() > 1 ? $engineers->last() : null;
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();
        $initialBalance = (float) $engineer->cash_balance;

        $expense = Expense::create([
            'expense_number' => 'EXP-VOID-1',
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'fuel',
            'vendor_name' => 'ENOC Retail LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
            'status' => 'pending',
        ]);

        // Pending expense cannot be voided
        $this->actingAs($engineer)
            ->post("/expenses/{$expense->id}/void")
            ->assertForbidden();

        app(ExpenseService::class)->rejectExpense($expense, 'Duplicate invoice', $accountant);
        $expense->refresh();

        if ($otherEngineer && $otherEngineer->id !== $engineer->id) {
            $this->actingAs($otherEngineer)
                ->post("/expenses/{$expense->id}/void")
                ->assertForbidden();
        }

        // Edit & View payloads expose void_url for rejected expenses
        $this->actingAs($engineer)
            ->get('/expenses?tab=rejected')
            ->assertOk()
            ->assertSee(trim(json_encode(route('expenses.void', $expense)), '"'), false)
            ->assertSee('id="expVoidBtn"', false);

        // Submitter voids the rejected expense
        $this->actingAs($engineer)
            ->post("/expenses/{$expense->id}/void")
            ->assertRedirect()
            ->assertSessionHas('toast_success');

        $expense->refresh();
        $engineer->refresh();
        $this->assertSame('void', $expense->status);
        $this->assertEquals($initialBalance, (float) $engineer->cash_balance);

        // Voided expense cannot be resubmitted or voided again, and shows in the Voided tab
        $this->actingAs($engineer)
            ->put("/expenses/{$expense->id}", [
                'category' => 'fuel',
                'type' => 'cash',
                'subtotal' => 100,
                'date' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($engineer)
            ->post("/expenses/{$expense->id}/void")
            ->assertForbidden();

        $this->actingAs($engineer)
            ->get('/expenses?tab=void')
            ->assertOk()
            ->assertSee('EXP-VOID-1')
            ->assertSee('Void');

        // Mobile API: rejected expense can be voided and appears under tab=void with can_void/can_edit false
        $apiExpense = Expense::create([
            'expense_number' => 'EXP-VOID-API-1',
            'branch_id' => $branch->id,
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'vendor_name' => 'Void API Vendor',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 200,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'grand_total' => 200,
            'status' => 'rejected',
            'rejection_reason' => 'Wrong project',
        ]);

        $token = $engineer->createToken('test')->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];

        $this->withHeaders($headers)
            ->postJson("/api/v1/expenses/{$apiExpense->id}/void")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('expense.status', 'void');

        $this->withHeaders($headers)
            ->getJson('/api/v1/expenses?tab=void')
            ->assertOk()
            ->assertJsonPath('data.data.0.expense_number', 'EXP-VOID-API-1')
            ->assertJsonPath('data.data.0.can_void', false)
            ->assertJsonPath('data.data.0.can_edit', false);
    }

    public function test_expenses_entered_by_accountant_do_not_require_approval(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        // Modal button says "Save Expense" for Accountant, "Submit for Approval" for Engineer
        $this->actingAs($accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('data-default-label="Save Expense"', false)
            ->assertSee('>Save Expense</span>', false);

        $this->actingAs($engineer)->get('/expenses')
            ->assertOk()
            ->assertSee('data-default-label="Submit for Approval"', false)
            ->assertSee('>Submit for Approval</span>', false);

        // Accountant web expense creation is approved & verified immediately
        $this->actingAs($accountant)->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase',
            'type' => 'credit_bill',
            'vendor_name' => 'Accountant Direct Vendor',
            'date' => now()->toDateString(),
            'grand_total' => 250,
            'vat_rate' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $webExpense = Expense::where('vendor_name', 'Accountant Direct Vendor')->firstOrFail();
        $this->assertSame('approved', $webExpense->status);
        $this->assertSame($accountant->id, $webExpense->approved_by_id);
        $this->assertSame($accountant->id, $webExpense->verified_by_id);

        // Accountant mobile API expense creation is also auto-approved immediately
        $this->actingAs($accountant, 'sanctum')->postJson('/api/v1/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'category' => 'purchase',
            'type' => 'credit_bill',
            'vendor_name' => 'Accountant Mobile Vendor',
            'date' => now()->toDateString(),
            'grand_total' => 300,
            'vat_rate' => '0',
        ])->assertCreated()
            ->assertJsonPath('expense.status', 'approved');
    }

    public function test_only_super_admin_can_delete_vehicles_and_company_cards(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        $vehicleWebJson = Vehicle::create([
            'name' => 'DXB-AA-1111',
            'registration_number' => 'DXB-AA-1111',
            'ownership' => 'company',
            'is_active' => true,
        ]);

        $vehicleWebRedirect = Vehicle::create([
            'name' => 'DXB-BB-2222',
            'registration_number' => 'DXB-BB-2222',
            'ownership' => 'non_company',
            'is_active' => true,
        ]);

        $vehicleApi = Vehicle::create([
            'name' => 'DXB-CC-3333',
            'registration_number' => 'DXB-CC-3333',
            'ownership' => 'company',
            'is_active' => true,
        ]);

        $cardWeb = CompanyCard::create([
            'card_name' => 'Emirates NBD Corporate',
            'last_four' => '4242',
            'is_active' => true,
        ]);

        $cardApi = CompanyCard::create([
            'card_name' => 'ADCB Fuel Card',
            'last_four' => '8899',
            'is_active' => true,
        ]);

        $branch = Branch::firstOrFail();

        $linkedVehicleExpense = Expense::create([
            'branch_id' => $branch->id,
            'expense_number' => 'RMC-EXP-9901-27',
            'user_id' => $accountant->id,
            'category' => 'fuel',
            'type' => 'cash',
            'vehicle_id' => $vehicleWebJson->id,
            'vendor_name' => 'ENOC',
            'date' => now()->toDateString(),
            'amount' => 100,
            'vat_amount' => 0,
            'grand_total' => 100,
            'status' => 'approved',
        ]);

        $linkedCardExpense = Expense::create([
            'branch_id' => $branch->id,
            'expense_number' => 'RMC-EXP-9902-27',
            'user_id' => $accountant->id,
            'category' => 'purchase',
            'type' => 'company_card',
            'company_card_id' => $cardApi->id,
            'vendor_name' => 'Danube',
            'date' => now()->toDateString(),
            'amount' => 200,
            'vat_amount' => 0,
            'grand_total' => 200,
            'status' => 'approved',
        ]);

        // Only Super Admin sees delete controls on /expenses and /vehicles
        $this->actingAs($superAdmin)->get('/expenses')
            ->assertOk()
            ->assertSee('id="deleteExpenseVehicleButton"', false)
            ->assertSee('id="deleteExpenseCardButton"', false);

        $this->actingAs($superAdmin)->get('/vehicles')
            ->assertOk()
            ->assertSee('DXB-AA-1111')
            ->assertSee('Emirates NBD Corporate')
            ->assertSee(route('vehicles.destroy', $vehicleWebJson), false)
            ->assertSee(route('company-cards.destroy', $cardWeb), false);

        foreach ([$accountant, $engineer] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/expenses')
                ->assertOk()
                ->assertDontSee('id="deleteExpenseVehicleButton"', false)
                ->assertDontSee('id="deleteExpenseCardButton"', false);

            $this->actingAs($nonAdmin)->delete("/vehicles/{$vehicleWebJson->id}")->assertForbidden();
            $this->actingAs($nonAdmin)->delete("/company-cards/{$cardWeb->id}")->assertForbidden();
            $this->actingAs($nonAdmin, 'sanctum')->deleteJson("/api/v1/vehicles/{$vehicleApi->id}")->assertForbidden();
            $this->actingAs($nonAdmin, 'sanctum')->deleteJson("/api/v1/company-cards/{$cardApi->id}")->assertForbidden();
        }

        $this->assertDatabaseHas('vehicles', ['id' => $vehicleWebJson->id]);
        $this->assertDatabaseHas('company_cards', ['id' => $cardWeb->id]);

        // Super Admin deletes via Web (AJAX JSON & form redirect) and Mobile API
        $this->actingAs($superAdmin)
            ->deleteJson("/vehicles/{$vehicleWebJson->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($superAdmin)
            ->delete("/vehicles/{$vehicleWebRedirect->id}")
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->deleteJson("/company-cards/{$cardWeb->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($superAdmin, 'sanctum')
            ->deleteJson("/api/v1/vehicles/{$vehicleApi->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($superAdmin, 'sanctum')
            ->deleteJson("/api/v1/company-cards/{$cardApi->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('vehicles', ['id' => $vehicleWebJson->id]);
        $this->assertDatabaseMissing('vehicles', ['id' => $vehicleWebRedirect->id]);
        $this->assertDatabaseMissing('vehicles', ['id' => $vehicleApi->id]);
        $this->assertDatabaseMissing('company_cards', ['id' => $cardWeb->id]);
        $this->assertDatabaseMissing('company_cards', ['id' => $cardApi->id]);

        // Linked expenses remain intact with nullified references
        $this->assertNull($linkedVehicleExpense->fresh()->vehicle_id);
        $this->assertNull($linkedCardExpense->fresh()->company_card_id);
    }

    public function test_estimation_user_can_only_edit_rejected_expenses(): void
    {
        $estimation = User::where('role_name', 'estimation')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();

        $expense = Expense::create([
            'branch_id' => $branch->id,
            'expense_number' => 'RMC-EXP-9950-27',
            'user_id' => $estimation->id,
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'POPULAR COMPUTERS',
            'date' => now()->toDateString(),
            'amount' => 1123,
            'vat_amount' => 0,
            'grand_total' => 1123,
            'status' => 'pending',
        ]);

        // Pending expense: Estimation user does not see edit option on web or mobile API and gets 403 on update
        $this->actingAs($estimation)->get('/expenses')
            ->assertOk()
            ->assertDontSee('data-edit-expense>', false)
            ->assertDontSee('aria-label="Edit ' . $expense->expense_number . '"', false);

        $this->actingAs($estimation, 'sanctum')->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $expense->id)
            ->assertJsonPath('data.data.0.can_edit', false);

        $this->actingAs($estimation)
            ->put("/expenses/{$expense->id}", [
                'category' => 'purchase',
                'type' => 'cash',
                'vendor_name' => 'Updated Name',
                'date' => now()->toDateString(),
                'grand_total' => 1123,
                'vat_rate' => '0',
            ])
            ->assertForbidden();

        // Accountant rejects the expense
        $this->actingAs($accountant)
            ->post("/finance/expenses/{$expense->id}/reject", ['reason' => 'Wrong amount'])
            ->assertRedirect();

        $this->assertSame('rejected', $expense->fresh()->status);

        // Rejected expense: Estimation user now sees edit option and can resubmit
        $this->actingAs($estimation)->get('/expenses')
            ->assertOk()
            ->assertSee('data-edit-expense', false)
            ->assertSee('Edit &amp; Resubmit', false);

        $this->actingAs($estimation, 'sanctum')->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $expense->id)
            ->assertJsonPath('data.data.0.can_edit', true);

        $this->actingAs($estimation)
            ->put("/expenses/{$expense->id}", [
                'category' => 'purchase',
                'type' => 'cash',
                'vendor_name' => 'POPULAR COMPUTERS LLC',
                'date' => now()->toDateString(),
                'grand_total' => 1123,
                'vat_rate' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('pending', $expense->fresh()->status);
        $this->assertSame('POPULAR COMPUTERS LLC', $expense->fresh()->vendor_name);
    }

    public function test_receipt_scanner_ignores_background_gibberish_and_detects_dirham_symbol_totals(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->firstOrFail());

        // 1. Noisy Emarat thermal receipt on dark fabric (missing Emarat text, Dirham symbol read as Ð / fused digit 2215.03, fold across Tota!)
        $noisyEmaratText = <<<'TXT'
EVE pdt eer MMR Ee eh ORB Je Tc Bt AL sl WE Bem
i i A i Al { tel 1H hots elif i [idl an it Wr Wr hn By
Dana
04-2613658
TRN:100293326300003
Tax Invoice
Date 24-10-2026 13:03:28
Receipt No: 777581
Special (C) 50.24 4.28 215.03
Tota! Amount Ð215.03
VAT SUMMARY
CODE PERCENT VAT Amt
C 5% 10.24
Payment:
Bank 2215.03
TXT;

        $data = $this->postJson(route('expenses.scan'), ['ocr_text' => $noisyEmaratText])
            ->assertOk()
            ->json('data');

        $this->assertSame('Emarat - Dana', $data['vendor_name']);
        $this->assertSame('100293326300003', $data['vendor_trn']);
        $this->assertNull($data['vendor_address']);
        $this->assertSame('2026-10-24', $data['date']);
        $this->assertSame('777581', $data['bill_number']);
        $this->assertEquals(215.03, $data['grand_total']);
        $this->assertEquals(10.24, $data['vat_amount']);

        // 2. Unknown vendor with gibberish header and split "Total Amount" line + "tel" noise
        $unknownNoisy = <<<'TXT'
EVE pdt eer MMR Ee eh ORB Je Tc Bt AL sl WE Bem
i i A i Al { tel 1H hots elif i [idl an it Wr Wr hn By
Tax Invoice
Date 24-10-2026
Total Amount
Ð215,03
TXT;

        $unknownData = $this->postJson(route('expenses.scan'), ['ocr_text' => $unknownNoisy])
            ->assertOk()
            ->json('data');

        $this->assertNull($unknownData['vendor_name']);
        $this->assertNull($unknownData['vendor_address']);
        $this->assertEquals(215.03, $unknownData['grand_total']);
    }

    public function test_project_engineer_cannot_edit_pending_expense_until_rejected(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();

        $expense = Expense::create([
            'branch_id' => $branch->id,
            'expense_number' => 'RMC-EXP-9960-27',
            'user_id' => $engineer->id,
            'category' => 'purchase',
            'type' => 'card',
            'vendor_name' => 'Emarat',
            'date' => now()->toDateString(),
            'amount' => 50,
            'vat_amount' => 0,
            'grand_total' => 50,
            'status' => 'pending',
        ]);

        // While pending, engineer sees no edit button on web/mobile and gets 403 on update
        $this->actingAs($engineer)->get('/expenses')
            ->assertOk()
            ->assertDontSee('data-edit-expense>', false)
            ->assertDontSee('aria-label="Edit ' . $expense->expense_number . '"', false);

        $this->actingAs($engineer, 'sanctum')->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $expense->id)
            ->assertJsonPath('data.data.0.can_edit', false);

        $this->actingAs($engineer)
            ->put("/expenses/{$expense->id}", [
                'category' => 'purchase',
                'type' => 'card',
                'vendor_name' => 'Edited Before Reject',
                'date' => now()->toDateString(),
                'grand_total' => 50,
                'vat_rate' => '0',
            ])
            ->assertForbidden();

        // Accountant still can edit pending expenses
        $this->assertTrue($accountant->can('update', $expense));

        // Accountant rejects it -> now engineer can edit and resubmit
        $this->actingAs($accountant)
            ->post("/finance/expenses/{$expense->id}/reject", ['reason' => 'Wrong category'])
            ->assertRedirect();

        $this->actingAs($engineer)->get('/expenses')
            ->assertOk()
            ->assertSee('data-edit-expense', false)
            ->assertSee('Edit &amp; Resubmit', false);

        $this->actingAs($engineer, 'sanctum')->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $expense->id)
            ->assertJsonPath('data.data.0.can_edit', true);

        $this->actingAs($engineer)
            ->put("/expenses/{$expense->id}", [
                'category' => 'fuel',
                'type' => 'card',
                'vehicle_id' => Vehicle::active()->first()?->id ?? Vehicle::create(['name' => 'V1', 'registration_number' => 'DXB-1', 'ownership' => 'company', 'is_active' => true])->id,
                'company_card_id' => CompanyCard::active()->first()?->id ?? CompanyCard::create(['card_name' => 'C1', 'is_active' => true])->id,
                'vendor_name' => 'Emarat Corrected',
                'date' => now()->toDateString(),
                'grand_total' => 50,
                'vat_rate' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('pending', $expense->fresh()->status);
        $this->assertSame('Emarat Corrected', $expense->fresh()->vendor_name);
    }
}
