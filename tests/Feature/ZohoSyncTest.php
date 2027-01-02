<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CompanyCard;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\ZohoConnection;
use App\Models\ZohoSyncLog;
use App\Services\ProjectService;
use App\Services\ZohoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ZohoSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();
    }

    public function test_accountant_can_view_zoho_books_dashboard(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $response = $this->get('/zoho');
        $response->assertOk();
        $response->assertViewHas(['status', 'logs', 'tab']);
        $response->assertSee('Connected to Zoho Books');
        $response->assertSee('Sync Log');
    }

    public function test_zoho_service_syncs_project(): void
    {
        $zohoService = app(ZohoService::class);
        $project = Project::first();
        $this->assertNotNull($project);

        $log = $zohoService->syncProject($project);

        $this->assertEquals('synced', $log->status);
        $this->assertEquals('project', $log->entity_type);
        $this->assertNotNull($log->zoho_id);

        $project->refresh();
        $this->assertNotNull($project->zoho_project_id);
        $this->assertEquals('synced', $project->zoho_status);
    }

    public function test_zoho_service_syncs_tax_invoice(): void
    {
        $zohoService = app(ZohoService::class);
        $invoice = Invoice::first();
        $this->assertNotNull($invoice);

        $log = $zohoService->syncInvoice($invoice);

        $this->assertEquals('synced', $log->status);
        $this->assertEquals('invoice', $log->entity_type);
        $this->assertNotNull($log->zoho_id);

        $invoice->refresh();
        $this->assertNotNull($invoice->zoho_invoice_id);
        $this->assertEquals('synced', $invoice->zoho_status);
    }

    public function test_zoho_service_syncs_expense(): void
    {
        $zohoService = app(ZohoService::class);
        $expense = Expense::first();
        $this->assertNotNull($expense);

        $log = $zohoService->syncExpense($expense);

        $this->assertEquals('synced', $log->status);
        $this->assertEquals('expense', $log->entity_type);
        $this->assertNotNull($log->zoho_id);

        $expense->refresh();
        $this->assertNotNull($expense->zoho_expense_id);
        $this->assertEquals('synced', $expense->zoho_status);
    }

    public function test_accountant_can_trigger_sync_now(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $response = $this->post('/zoho/sync');
        $response->assertRedirect();
        $response->assertSessionHas('toast_success');
    }

    public function test_accountant_can_retry_failed_sync_item(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        $failedLog = ZohoSyncLog::where('status', 'failed')->first();
        $this->assertNotNull($failedLog);

        $response = $this->post("/zoho/logs/{$failedLog->id}/retry");
        $response->assertRedirect();
        $response->assertSessionHas('toast_success');

        $failedLog->refresh();
        $this->assertEquals('synced', $failedLog->status);
    }

    public function test_engineer_cannot_access_or_trigger_zoho_sync(): void
    {
        $engineer = User::where('role_name', 'engineer')->first();
        $this->actingAs($engineer);

        $res1 = $this->get('/zoho');
        $res1->assertForbidden();

        $res2 = $this->post('/zoho/sync');
        $res2->assertForbidden();
    }

    public function test_oauth_connect_callback_and_disconnect_flow(): void
    {
        config()->set('zoho.mock_driver', false);
        config()->set('zoho.client_id', '1000.TESTCLIENT');
        config()->set('zoho.client_secret', 'secret_123');

        $accountant = User::where('role_name', 'accountant')->first();
        $this->actingAs($accountant);

        // 1. Disconnected state renders Connect Zoho Books card
        $this->get('/zoho')
            ->assertOk()
            ->assertSee('Connect Zoho Books');

        // 2. Connect redirects to Zoho OAuth URL
        $connectRes = $this->post('/zoho/connect', [
            'client_id' => '1000.TESTCLIENT',
            'client_secret' => 'secret_123',
        ]);
        $connectRes->assertRedirect();
        $this->assertStringContainsString('https://accounts.zoho.com/oauth/v2/auth', (string) $connectRes->headers->get('Location'));

        // 3. Callback exchanges code for tokens & fetches organizations
        Http::fake([
            'https://accounts.zoho.com/oauth/v2/token' => Http::response([
                'access_token' => 'live_access_123',
                'refresh_token' => 'live_refresh_456',
                'api_domain' => 'https://www.zohoapis.com',
                'expires_in' => 3600,
            ], 200),
            'https://www.zohoapis.com/books/v3/organizations*' => Http::response([
                'code' => 0,
                'organizations' => [
                    ['organization_id' => '99887766', 'name' => 'Rich Mount Contracting LLC', 'is_default_org' => true],
                    ['organization_id' => '11223344', 'name' => 'Rich Mount Abu Dhabi'],
                ],
            ], 200),
        ]);

        $callbackRes = $this->get('/zoho/callback?code=auth_code_xyz&accounts-server=https://accounts.zoho.com');
        $callbackRes->assertRedirect(route('zoho.index'));

        $conn = ZohoConnection::first();
        $this->assertNotNull($conn);
        $this->assertEquals('99887766', $conn->organization_id);
        $this->assertEquals('Rich Mount Contracting LLC', $conn->organization_name);
        $this->assertEquals('live_refresh_456', $conn->refresh_token);

        // 4. Switch organization
        $this->post('/zoho/organization', ['organization_id' => '11223344'])
            ->assertRedirect(route('zoho.index'));
        $this->assertEquals('11223344', $conn->fresh()->organization_id);

        // 5. Disconnect removes token record
        $this->post('/zoho/disconnect')->assertRedirect(route('zoho.index'));
        $this->assertNull(ZohoConnection::first());
    }

    public function test_live_zoho_sync_creates_petty_cash_account_transfer_project_vendor_expense_and_invoice(): void
    {
        config()->set('zoho.mock_driver', false);

        ZohoConnection::create([
            'client_id' => '1000.TESTCLIENT',
            'client_secret' => 'secret_123',
            'access_token' => 'live_access_token',
            'refresh_token' => 'live_refresh_token',
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'organization_id' => '99887766',
            'organization_name' => 'Rich Mount Contracting LLC',
            'token_expires_at' => now()->addHour(),
        ]);

        Http::fake([
            'https://www.zohoapis.com/books/v3/chartofaccounts*' => function (Request $request) {
                if ($request->method() === 'GET') {
                    return Http::response([
                        'code' => 0,
                        'chartofaccounts' => [
                            ['account_id' => 'acc_bank_1', 'account_name' => 'Emirates NBD Bank', 'account_type' => 'bank', 'is_active' => true],
                            ['account_id' => 'acc_petty_parent', 'account_name' => 'Petty Cash', 'account_type' => 'cash', 'is_active' => true],
                            ['account_id' => 'acc_exp_fuel', 'account_name' => 'Automobile & Fuel Expense', 'account_type' => 'expense', 'is_active' => true],
                            ['account_id' => 'acc_exp_gen', 'account_name' => 'General Materials', 'account_type' => 'cost_of_goods_sold', 'is_active' => true],
                        ],
                    ], 200);
                }

                return Http::response([
                    'code' => 0,
                    'chart_of_account' => [
                        'account_id' => 'acc_petty_eng_1',
                        'account_name' => $request['account_name'],
                        'account_type' => 'cash',
                    ],
                ], 201);
            },
            'https://www.zohoapis.com/books/v3/contacts*' => function (Request $request) {
                if ($request->method() === 'GET') {
                    return Http::response(['code' => 0, 'contacts' => []], 200);
                }
                $type = $request['contact_type'] ?? 'customer';

                return Http::response([
                    'code' => 0,
                    'contact' => [
                        'contact_id' => $type === 'vendor' ? 'zh_ven_101' : 'zh_cust_202',
                        'contact_name' => $request['contact_name'],
                    ],
                ], 201);
            },
            'https://www.zohoapis.com/books/v3/settings/taxes*' => Http::response([
                'code' => 0,
                'taxes' => [
                    ['tax_id' => 'tax_vat_5', 'tax_name' => 'Standard Rate (5%)', 'tax_percentage' => 5],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/projects*' => function (Request $request) {
                if ($request->method() === 'GET') {
                    return Http::response(['code' => 0, 'projects' => []], 200);
                }

                return Http::response([
                    'code' => 0,
                    'project' => ['project_id' => 'zh_live_prj_303', 'project_name' => $request['project_name']],
                ], 201);
            },
            'https://www.zohoapis.com/books/v3/banktransactions*' => Http::response([
                'code' => 0,
                'banktransaction' => ['transaction_id' => 'zh_live_trf_404'],
            ], 201),
            'https://www.zohoapis.com/books/v3/expenses*' => Http::response([
                'code' => 0,
                'expense' => ['expense_id' => 'zh_live_exp_505'],
            ], 201),
            'https://www.zohoapis.com/books/v3/bills*' => Http::response([
                'code' => 0,
                'bill' => ['bill_id' => 'zh_live_bill_707'],
            ], 201),
            'https://www.zohoapis.com/books/v3/invoices*' => Http::response([
                'code' => 0,
                'invoice' => ['invoice_id' => 'zh_live_inv_606'],
            ], 201),
        ]);

        $zohoService = app(ZohoService::class);
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        $accountId = $zohoService->ensurePettyCashAccount($engineer);
        $this->assertEquals('acc_petty_eng_1', $accountId);
        $this->assertEquals('acc_petty_eng_1', $engineer->fresh()->zoho_petty_cash_account_id);

        $project = Project::firstOrFail();
        $project->update(['zoho_project_id' => null]);
        $prjLog = $zohoService->syncProject($project->fresh());
        $this->assertEquals('synced', $prjLog->status);
        $this->assertEquals('zh_live_prj_303', $project->fresh()->zoho_project_id);

        $transfer = Transfer::where('status', 'approved')->firstOrFail();
        $trfLog = $zohoService->syncTransfer($transfer);
        $this->assertEquals('synced', $trfLog->status);
        $this->assertEquals('zh_live_trf_404', $transfer->fresh()->zoho_transfer_id);

        $expense = Expense::where('status', 'approved')->firstOrFail();
        $expense->update(['zoho_expense_id' => null, 'user_id' => $engineer->id, 'type' => 'cash', 'category' => 'fuel']);
        $expLog = $zohoService->syncExpense($expense->fresh());
        $this->assertEquals('synced', $expLog->status);
        $this->assertEquals('zh_live_exp_505', $expense->fresh()->zoho_expense_id);

        $invoice = Invoice::firstOrFail();
        $invoice->update(['zoho_invoice_id' => null]);
        $invLog = $zohoService->syncInvoice($invoice->fresh());
        $this->assertEquals('synced', $invLog->status);
        $this->assertEquals('zh_live_inv_606', $invoice->fresh()->zoho_invoice_id);
    }

    public function test_sync_all_pending_and_project_creation_syncs_popending_projects(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $branch = Branch::firstOrFail();
        $this->actingAs($accountant);

        $popendingProject = app(ProjectService::class)->createProject([
            'name' => 'PO Pending Villa Fitout',
            'client_name' => 'Test Villa LLC',
            'branch_id' => $branch->id,
            'contract_value' => 15000,
        ], $accountant);

        $this->assertEquals('popending', $popendingProject->status);
        $this->assertNotNull($popendingProject->fresh()->zoho_project_id);
        $this->assertEquals('synced', $popendingProject->fresh()->zoho_status);

        // Also clear zoho_project_id and verify syncAllPending() picks up popending projects
        $popendingProject->update(['zoho_project_id' => null, 'zoho_status' => 'pending']);
        app(ZohoService::class)->syncAllPending();
        $this->assertNotNull($popendingProject->fresh()->zoho_project_id);
        $this->assertEquals('synced', $popendingProject->fresh()->zoho_status);
    }

    public function test_vendor_name_syncs_to_zoho_on_expense_create_edit_and_sync_all(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer);

        // 1. Creating a pending expense syncs its vendor to Zoho Books
        $this->post('/expenses', [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'branch_id' => $engineer->branch_id,
            'category' => 'purchase',
            'vendor_name' => 'Ambuja Cement Trading',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 130.00,
            'bill_number' => 'INV-3356',
            'description' => 'Cement purchased',
        ])->assertRedirect();

        $expense = Expense::where('bill_number', 'INV-3356')->firstOrFail();
        $createLog = ZohoSyncLog::where('entity_type', 'vendor')
            ->where('reference', 'Ambuja Cement Trading')
            ->first();
        $this->assertNotNull($createLog);
        $this->assertEquals('synced', $createLog->status);

        // 2. Updating the rejected expense with a new vendor name syncs the updated vendor
        $expense->update(['status' => 'rejected']);
        $this->put("/expenses/{$expense->id}", [
            'branch_id' => $engineer->branch_id,
            'category' => 'purchase',
            'vendor_name' => 'UltraTech Ready Mix LLC',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'subtotal' => 130.00,
            'bill_number' => 'INV-3356',
            'description' => 'Cement purchased',
        ])->assertRedirect();

        $editLog = ZohoSyncLog::where('entity_type', 'vendor')
            ->where('reference', 'UltraTech Ready Mix LLC')
            ->first();
        $this->assertNotNull($editLog);
        $this->assertEquals('synced', $editLog->status);
    }

    public function test_purchase_and_asset_purchase_sync_to_zoho_bills_instead_of_expenses(): void
    {
        config(['zoho.mock_driver' => false]);

        ZohoConnection::create([
            'client_id' => '1000.TESTCLIENT',
            'client_secret' => 'test-secret',
            'organization_id' => '99887766',
            'organization_name' => 'Rich Mount Test',
            'access_token' => 'live-access-token',
            'refresh_token' => 'live-refresh-token',
            'token_expires_at' => now()->addHour(),
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'is_connected' => true,
        ]);

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $engineer->update(['zoho_petty_cash_account_id' => 'acc_petty_eng_9']);

        Http::fake([
            'https://www.zohoapis.com/books/v3/chartofaccounts*' => Http::response([
                'code' => 0,
                'chartofaccounts' => [
                    ['account_id' => 'acc_petty_parent', 'account_name' => 'Petty Cash', 'account_type' => 'cash', 'is_active' => true],
                    ['account_id' => 'acc_petty_eng_9', 'account_name' => "Petty Cash - {$engineer->name}", 'account_type' => 'cash', 'is_active' => true],
                    ['account_id' => 'acc_exp_mat', 'account_name' => 'Cost of Goods Sold - Materials', 'account_type' => 'cost_of_goods_sold', 'is_active' => true],
                    ['account_id' => 'acc_asset_eq', 'account_name' => 'Tools & Equipment Asset', 'account_type' => 'fixed_asset', 'is_active' => true],
                    ['account_id' => 'acc_exp_fuel', 'account_name' => 'Automobile & Fuel Expense', 'account_type' => 'expense', 'is_active' => true],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/contacts*' => function (Request $request) {
                if ($request->method() === 'GET') {
                    return Http::response(['code' => 0, 'contacts' => []], 200);
                }

                return Http::response([
                    'code' => 0,
                    'contact' => ['contact_id' => 'zh_ven_901', 'contact_name' => $request['contact_name']],
                ], 201);
            },
            'https://www.zohoapis.com/books/v3/settings/taxes*' => Http::response([
                'code' => 0,
                'taxes' => [['tax_id' => 'tax_vat_5', 'tax_name' => 'VAT 5%', 'tax_percentage' => 5]],
            ], 200),
            'https://www.zohoapis.com/books/v3/bills/*/attachment*' => Http::response([
                'code' => 0,
                'message' => 'The attachment has been added.',
            ], 200),
            'https://www.zohoapis.com/books/v3/bills*' => Http::response([
                'code' => 0,
                'bill' => ['bill_id' => 'zh_bill_999'],
            ], 201),
            'https://www.zohoapis.com/books/v3/expenses/*/receipt*' => Http::response([
                'code' => 0,
                'message' => 'The receipt has been attached.',
            ], 200),
            'https://www.zohoapis.com/books/v3/expenses*' => Http::response([
                'code' => 0,
                'expense' => ['expense_id' => 'zh_exp_888'],
            ], 201),
        ]);

        $zohoService = app(ZohoService::class);

        $purchaseReceiptPath = UploadedFile::fake()->create('danube-bill.pdf', 20, 'application/pdf')->store('receipts', 'public');
        $fuelReceiptPath = UploadedFile::fake()->create('enoc-receipt.jpg', 20, 'image/jpeg')->store('receipts', 'public');

        $purchaseExpense = Expense::create([
            'expense_number' => 'RMC-EXP-1001-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'Danube Building Materials',
            'bill_number' => 'INV-PUR-01',
            'lpo_number' => 'LPO-44',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'subtotal' => 200.00,
            'vat_rate' => 0.05,
            'vat_amount' => 10.00,
            'grand_total' => 210.00,
            'receipt_file' => $purchaseReceiptPath,
            'description' => 'Cement bags',
            'status' => 'approved',
        ]);
        $purchaseExpense->items()->create([
            'description' => 'Portland Cement',
            'quantity' => 10,
            'rate' => 20,
            'gross' => 200,
            'vat_amount' => 10,
            'amount' => 210,
            'sort_order' => 0,
        ]);

        $assetExpense = Expense::create([
            'expense_number' => 'RMC-EXP-1002-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'Bosch Tools UAE',
            'bill_number' => 'INV-AST-02',
            'date' => now()->toDateString(),
            'type' => 'card',
            'category' => 'asset_purchase',
            'subtotal' => 500.00,
            'vat_rate' => 0.05,
            'vat_amount' => 25.00,
            'grand_total' => 525.00,
            'description' => 'Hammer drill',
            'status' => 'approved',
        ]);

        $vehicleExpense = Expense::create([
            'expense_number' => 'RMC-EXP-1004-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'Al Futtaim Motors',
            'bill_number' => 'INV-VEH-04',
            'date' => now()->toDateString(),
            'type' => 'card',
            'category' => 'asset_purchase_vehicle',
            'subtotal' => 45000.00,
            'vat_rate' => 0.05,
            'vat_amount' => 2250.00,
            'grand_total' => 47250.00,
            'description' => 'Site pickup van',
            'status' => 'approved',
        ]);

        $fuelExpense = Expense::create([
            'expense_number' => 'RMC-EXP-1003-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'ENOC',
            'bill_number' => 'RCPT-03',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'fuel',
            'subtotal' => 100.00,
            'vat_rate' => 0.05,
            'vat_amount' => 5.00,
            'grand_total' => 105.00,
            'receipt_file' => $fuelReceiptPath,
            'description' => 'Diesel refill',
            'status' => 'approved',
        ]);

        $purchaseLog = $zohoService->syncExpense($purchaseExpense);
        $assetLog = $zohoService->syncExpense($assetExpense);
        $vehicleLog = $zohoService->syncExpense($vehicleExpense);
        $fuelLog = $zohoService->syncExpense($fuelExpense);

        $this->assertSame('create_bill', $purchaseLog->action);
        $this->assertSame('zh_bill_999', $purchaseLog->zoho_id);
        $this->assertSame('zh_bill_999', $purchaseExpense->fresh()->zoho_expense_id);

        $this->assertSame('create_bill', $assetLog->action);
        $this->assertSame('zh_bill_999', $assetLog->zoho_id);

        $this->assertSame('create_bill', $vehicleLog->action);
        $this->assertSame('zh_bill_999', $vehicleLog->zoho_id);

        $this->assertSame('record_expense', $fuelLog->action);
        $this->assertSame('zh_exp_888', $fuelLog->zoho_id);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/bills')
            && ! str_contains($r->url(), '/attachment')
            && ($r['bill_number'] ?? null) === 'INV-PUR-01'
            && ($r['tax_treatment'] ?? null) === 'vat_registered'
            && ($r['place_of_supply'] ?? null) === 'DU'
            && ($r['line_items'][0]['account_id'] ?? null) === 'acc_exp_mat'
            && (float) ($r['line_items'][0]['quantity'] ?? 0) === 10.0);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/bills')
            && ! str_contains($r->url(), '/attachment')
            && ($r['bill_number'] ?? null) === 'INV-AST-02'
            && ($r['tax_treatment'] ?? null) === 'vat_registered'
            && ($r['line_items'][0]['account_id'] ?? null) === 'acc_asset_eq');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses')
            && ! str_contains($r->url(), '/receipt')
            && $r['reference_number'] === 'RCPT-03'
            && ($r['tax_treatment'] ?? null) === 'vat_registered'
            && ($r['place_of_supply'] ?? null) === 'DU'
            && ($r['tax_id'] ?? null) === 'tax_vat_5');

        // Uploaded CRM receipts are attached to the synced Zoho Bill (/bills/{id}/attachment) and Expense (/expenses/{id}/receipt)
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/bills/zh_bill_999/attachment')
            && $r->isMultipart()
            && str_contains($r->body(), 'name="attachment"'));

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses/zh_exp_888/receipt')
            && $r->isMultipart()
            && str_contains($r->body(), 'name="receipt"'));
    }

    public function test_zoho_connect_uses_selected_regional_accounts_server_and_trims_client_id(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();

        $response = $this->actingAs($superAdmin)->post(route('zoho.connect'), [
            'accounts_server' => 'https://accounts.zoho.ae',
            'client_id' => ' 1000.TESTAE12345 ',
            'client_secret' => 'secret_ae_xyz',
        ]);

        $location = (string) $response->headers->get('Location');
        $response->assertRedirect();
        $this->assertStringStartsWith('https://accounts.zoho.ae/oauth/v2/auth?', $location);
        $this->assertStringContainsString('client_id=1000.TESTAE12345', $location);

        $this->assertDatabaseHas('zoho_connections', [
            'accounts_server' => 'https://accounts.zoho.ae',
            'client_id' => '1000.TESTAE12345',
        ]);
    }

    public function test_live_expense_sync_sends_uae_tax_treatment_place_of_supply_and_tax_id(): void
    {
        config(['zoho.mock_driver' => false]);

        ZohoConnection::create([
            'client_id' => '1000.TESTCLIENT',
            'client_secret' => 'test-secret',
            'organization_id' => '99887766',
            'organization_name' => 'Rich Mount Test',
            'access_token' => 'live-access-token',
            'refresh_token' => 'live-refresh-token',
            'token_expires_at' => now()->addHour(),
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'is_connected' => true,
        ]);

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $engineer->update(['zoho_petty_cash_account_id' => 'acc_petty_eng_9']);

        Http::fake([
            'https://www.zohoapis.com/books/v3/chartofaccounts*' => Http::response([
                'code' => 0,
                'chartofaccounts' => [
                    ['account_id' => 'acc_petty_eng_9', 'account_name' => "Petty Cash - {$engineer->name}", 'account_type' => 'cash', 'is_active' => true],
                    ['account_id' => 'acc_exp_fuel', 'account_name' => 'Automobile & Fuel Expense', 'account_type' => 'expense', 'is_active' => true],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/contacts*' => fn (Request $r) => $r->method() === 'GET'
                ? Http::response(['code' => 0, 'contacts' => []], 200)
                : Http::response(['code' => 0, 'contact' => ['contact_id' => 'zh_ven_555', 'contact_name' => $r['contact_name']]], 201),
            'https://www.zohoapis.com/books/v3/settings/taxes*' => Http::response([
                'code' => 0,
                'taxes' => [
                    ['tax_id' => 'tax_vat_5', 'tax_name' => 'Standard Rate (5%)', 'tax_percentage' => 5],
                    ['tax_id' => 'tax_zero_0', 'tax_name' => 'Zero Rate (0%)', 'tax_percentage' => 0],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/expenses*' => Http::response([
                'code' => 0,
                'expense' => ['expense_id' => 'zh_exp_uae_1'],
            ], 201),
        ]);

        $zohoService = app(ZohoService::class);

        $vatExpense = Expense::create([
            'expense_number' => 'RMC-EXP-2001-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'ADNOC Distribution',
            'vendor_trn' => '100293326300003',
            'vendor_address' => 'Corniche Road, Abu Dhabi, UAE',
            'bill_number' => 'ADN-01',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'fuel',
            'subtotal' => 100.00,
            'vat_rate' => 0.05,
            'vat_amount' => 5.00,
            'grand_total' => 105.00,
            'status' => 'approved',
        ]);

        $zeroExpense = Expense::create([
            'expense_number' => 'RMC-EXP-2002-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vendor_name' => 'Local Cafeteria',
            'bill_number' => 'CAF-02',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'meals',
            'subtotal' => 45.00,
            'vat_rate' => 0.0,
            'vat_amount' => 0.00,
            'grand_total' => 45.00,
            'status' => 'approved',
        ]);

        $this->assertSame('synced', $zohoService->syncExpense($vatExpense)->status);
        $this->assertSame('synced', $zohoService->syncExpense($zeroExpense)->status);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses')
            && ($r['reference_number'] ?? null) === 'ADN-01'
            && ($r['tax_treatment'] ?? null) === 'vat_registered'
            && ($r['place_of_supply'] ?? null) === 'AB'
            && ($r['tax_id'] ?? null) === 'tax_vat_5'
            && ($r['vat_reg_no'] ?? null) === '100293326300003'
            && ($r['is_inclusive_tax'] ?? null) === true);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses')
            && ($r['reference_number'] ?? null) === 'CAF-02'
            && ($r['tax_treatment'] ?? null) === 'vat_not_registered'
            && ($r['place_of_supply'] ?? null) === 'DU'
            && ! array_key_exists('tax_id', $r->data())
            && ($r['is_inclusive_tax'] ?? null) === false);
    }

    public function test_vehicle_parking_and_fuel_expenses_associate_zoho_reporting_tags(): void
    {
        config(['zoho.mock_driver' => false]);

        ZohoConnection::create([
            'client_id' => '1000.TESTCLIENT',
            'client_secret' => 'test-secret',
            'organization_id' => '99887766',
            'organization_name' => 'Rich Mount Test',
            'access_token' => 'live-access-token',
            'refresh_token' => 'live-refresh-token',
            'token_expires_at' => now()->addHour(),
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'is_connected' => true,
        ]);

        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $engineer->update(['zoho_petty_cash_account_id' => 'acc_petty_eng_9']);

        $companyVehicle = Vehicle::create([
            'name' => 'NISSAN NAVARA',
            'registration_number' => 'DD 58759',
            'ownership' => 'company',
            'make_model' => '- NISSAN NAVARA',
            'is_active' => true,
        ]);
        $this->assertSame('DD 58759 - NISSAN NAVARA', $companyVehicle->display_label);

        $nonCompanyVehicle = Vehicle::create([
            'name' => 'RAV 4',
            'registration_number' => 'AA 87910',
            'ownership' => 'non_company',
            'make_model' => 'RAV 4',
            'is_active' => true,
        ]);

        Http::fake([
            'https://www.zohoapis.com/books/v3/chartofaccounts*' => Http::response([
                'code' => 0,
                'chartofaccounts' => [
                    ['account_id' => 'acc_petty_eng_9', 'account_name' => "Petty Cash - {$engineer->name}", 'account_type' => 'cash', 'is_active' => true],
                    ['account_id' => 'acc_exp_parking', 'account_name' => 'Parking Expense', 'account_type' => 'expense', 'is_active' => true],
                    ['account_id' => 'acc_exp_fuel', 'account_name' => 'Automobile & Fuel Expense', 'account_type' => 'expense', 'is_active' => true],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/contacts*' => fn (Request $r) => $r->method() === 'GET'
                ? Http::response(['code' => 0, 'contacts' => []], 200)
                : Http::response(['code' => 0, 'contact' => ['contact_id' => 'zh_ven_777', 'contact_name' => $r['contact_name']]], 201),
            'https://www.zohoapis.com/books/v3/settings/taxes*' => Http::response([
                'code' => 0,
                'taxes' => [['tax_id' => 'tax_vat_5', 'tax_name' => 'Standard Rate (5%)', 'tax_percentage' => 5]],
            ], 200),
            'https://www.zohoapis.com/books/v3/settings/tags*' => Http::response([
                'code' => 0,
                'reporting_tags' => [
                    [
                        'tag_id' => 'tag_comp_veh',
                        'tag_name' => 'COMPANY VEHICLES',
                        'options' => [
                            ['tag_option_id' => 'opt_dd_58759', 'tag_option_name' => 'DD 58759 - NISSAN NAVARA'],
                        ],
                    ],
                    [
                        'tag_id' => 'tag_non_comp_veh',
                        'tag_name' => 'NON COMPANY VEHICLES',
                        'options' => [
                            ['tag_option_id' => 'opt_aa_87910', 'tag_option_name' => 'AA 87910 - RAV 4'],
                        ],
                    ],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/expenses*' => Http::response([
                'code' => 0,
                'expense' => ['expense_id' => 'zh_exp_veh_1'],
            ], 201),
        ]);

        $zohoService = app(ZohoService::class);

        $parkingExpense = Expense::create([
            'expense_number' => 'RMC-EXP-3001-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vehicle_id' => $nonCompanyVehicle->id,
            'vendor_name' => 'RTA Parking',
            'bill_number' => 'AIRPORT PARKING',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'parking',
            'subtotal' => 5.00,
            'vat_rate' => 0.0,
            'vat_amount' => 0.00,
            'grand_total' => 5.00,
            'description' => 'AIRPORT PARKING',
            'status' => 'approved',
        ]);

        $companyFuelExpense = Expense::create([
            'expense_number' => 'RMC-EXP-3002-27',
            'branch_id' => $engineer->branch_id,
            'user_id' => $engineer->id,
            'vehicle_id' => $companyVehicle->id,
            'vendor_name' => 'ADNOC',
            'bill_number' => 'FUEL-DD',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'fuel',
            'subtotal' => 100.00,
            'vat_rate' => 0.05,
            'vat_amount' => 5.00,
            'grand_total' => 105.00,
            'status' => 'approved',
        ]);

        $this->assertSame('synced', $zohoService->syncExpense($parkingExpense)->status);
        $this->assertSame('synced', $zohoService->syncExpense($companyFuelExpense)->status);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses')
            && ($r['reference_number'] ?? null) === 'AIRPORT PARKING'
            && ($r['account_id'] ?? null) === 'acc_exp_parking'
            && ($r['tags'][0]['tag_id'] ?? null) === 'tag_non_comp_veh'
            && ($r['tags'][0]['tag_option_id'] ?? null) === 'opt_aa_87910');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/expenses')
            && ($r['reference_number'] ?? null) === 'FUEL-DD'
            && ($r['account_id'] ?? null) === 'acc_exp_fuel'
            && ($r['tags'][0]['tag_id'] ?? null) === 'tag_comp_veh'
            && ($r['tags'][0]['tag_option_id'] ?? null) === 'opt_dd_58759');
    }

    public function test_credit_card_bill_payment_syncs_to_matching_zoho_credit_card_account(): void
    {
        config()->set('zoho.mock_driver', false);

        ZohoConnection::create([
            'client_id' => 'client_123',
            'client_secret' => 'secret_123',
            'refresh_token' => 'refresh_123',
            'access_token' => 'valid_access_token',
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'token_expires_at' => now()->addHour(),
            'organization_id' => 'org_999',
            'organization_name' => 'Rich Mount Contracting LLC',
        ]);

        Http::fake([
            'https://www.zohoapis.com/books/v3/chartofaccounts*' => Http::response([
                'code' => 0,
                'chartofaccounts' => [
                    ['account_id' => 'acc_petty_eng_1', 'account_name' => 'Petty Cash - Ramesh Nair', 'account_type' => 'cash', 'is_active' => true],
                    ['account_id' => 'acc_card_cbd_4791', 'account_name' => 'CREDIT CARD - 4791 (CBD)', 'account_type' => 'credit_card', 'is_active' => true],
                    ['account_id' => 'acc_card_cbd_4809', 'account_name' => 'CREDIT CARD - 4809 (CBD)', 'account_type' => 'credit_card', 'is_active' => true],
                    ['account_id' => 'acc_card_fab_2616', 'account_name' => 'CREDIT CARD - 2616 (FAB)', 'account_type' => 'credit_card', 'is_active' => true],
                ],
            ], 200),
            'https://www.zohoapis.com/books/v3/banktransactions*' => Http::response([
                'code' => 0,
                'banktransaction' => ['transaction_id' => 'zh_card_pay_901'],
            ], 201),
        ]);

        $engineer = User::where('name', 'Ramesh Nair')->firstOrFail();
        $engineer->update(['zoho_petty_cash_account_id' => 'acc_petty_eng_1']);

        $cbdSecondCard = CompanyCard::create([
            'card_name' => 'CBD',
            'last_four' => '4809',
            'is_active' => true,
        ]);

        $transfer = Transfer::create([
            'transfer_number' => 'RMC-TRF-9001-27',
            'transfer_type' => Transfer::TYPE_CARD_BILL_PAYMENT,
            'date' => now()->toDateString(),
            'from_user_id' => $engineer->id,
            'to_user_id' => null,
            'company_card_id' => $cbdSecondCard->id,
            'branch_id' => $engineer->branch_id,
            'created_by_id' => $engineer->id,
            'amount' => 20000,
            'original_amount' => 20000,
            'payment_method' => 'cash',
            'status' => 'approved',
        ]);

        $log = app(ZohoService::class)->syncTransfer($transfer);
        $this->assertSame('synced', $log->status);
        $this->assertSame('card_payment', $log->action);
        $this->assertSame('zh_card_pay_901', $transfer->fresh()->zoho_transfer_id);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/books/v3/banktransactions')
            && ($r['transaction_type'] ?? null) === 'card_payment'
            && ($r['from_account_id'] ?? null) === 'acc_petty_eng_1'
            && ($r['to_account_id'] ?? null) === 'acc_card_cbd_4809'
            && (float) ($r['amount'] ?? 0) === 20000.0);
    }
}
