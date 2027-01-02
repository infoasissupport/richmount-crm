<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Project;
use App\Models\User;
use App\Models\Vendor;
use App\Models\ZohoConnection;
use App\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VendorTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->accountant = User::where('role_name', 'accountant')->firstOrFail();
    }

    private function makePendingExpense(): Expense
    {
        return app(ExpenseService::class)->createExpense([
            'category' => 'purchase',
            'type' => 'cash',
            'vendor_name' => 'Typed By Engineer',
            'vendor_trn' => '111',
            'subtotal' => 100.00,
            'date' => now()->toDateString(),
        ], $this->engineer);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'category' => 'purchase',
            'type' => 'cash',
            'subtotal' => 100.00,
            'date' => now()->toDateString(),
        ], $overrides);
    }

    public function test_accountant_linking_a_vendor_copies_its_trn_and_address_ignoring_typed_values(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Danube Building Materials', 'trn' => '100000000000003', 'address' => 'Al Quoz, Dubai']);
        $expense = $this->makePendingExpense();

        $this->actingAs($this->accountant)
            ->put("/expenses/{$expense->id}", $this->payload([
                'vendor_id' => $vendor->id,
                'vendor_name' => 'Something Else',
                'vendor_trn' => '999',
                'vendor_address' => 'Edited address',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame($vendor->id, $expense->vendor_id);
        $this->assertSame('Danube Building Materials', $expense->vendor_name);
        $this->assertSame('100000000000003', $expense->vendor_trn);
        $this->assertSame('Al Quoz, Dubai', $expense->vendor_address);
    }

    public function test_accountant_can_create_a_new_vendor_from_the_expense(): void
    {
        $expense = $this->makePendingExpense();

        $this->actingAs($this->accountant)
            ->put("/expenses/{$expense->id}", $this->payload([
                'create_vendor' => '1',
                'vendor_name' => 'Emarat Fuel Station',
                'vendor_trn' => '100200300400500',
                'vendor_address' => 'Sheikh Zayed Road, Dubai',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $vendor = Vendor::where('name', 'Emarat Fuel Station')->firstOrFail();
        $this->assertSame('100200300400500', $vendor->trn);
        $this->assertSame($this->accountant->id, $vendor->created_by_id);
        $this->assertSame($vendor->id, $expense->refresh()->vendor_id);
    }

    public function test_new_vendor_needs_a_name_that_is_not_already_listed(): void
    {
        Vendor::factory()->create(['name' => 'ENOC']);
        $expense = $this->makePendingExpense();

        $this->actingAs($this->accountant)
            ->put("/expenses/{$expense->id}", $this->payload(['create_vendor' => '1', 'vendor_name' => 'ENOC']))
            ->assertSessionHasErrors(['vendor_name' => 'This vendor is already in the vendor list. Select it from the list instead.']);

        $this->actingAs($this->accountant)
            ->put("/expenses/{$expense->id}", $this->payload(['create_vendor' => '1', 'vendor_name' => '']))
            ->assertSessionHasErrors('vendor_name');

        $this->assertSame(1, Vendor::count());
    }

    public function test_engineer_cannot_use_the_vendor_list(): void
    {
        $vendor = Vendor::factory()->create();
        $expense = $this->makePendingExpense();
        $expense->update(['status' => 'rejected']);

        $this->actingAs($this->engineer)
            ->put("/expenses/{$expense->id}", $this->payload(['vendor_id' => $vendor->id]))
            ->assertSessionHasErrors('vendor_id');

        $this->actingAs($this->engineer)
            ->put("/expenses/{$expense->id}", $this->payload(['create_vendor' => '1', 'vendor_name' => 'New Co']))
            ->assertSessionHasErrors('create_vendor');

        $this->assertNull($expense->refresh()->vendor_id);
        $this->assertSame(1, Vendor::count());
    }

    public function test_engineer_edit_keeps_the_vendor_accounts_linked(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Linked Supplier', 'trn' => '123456789012345']);
        $expense = $this->makePendingExpense();
        $expense->update(['vendor_id' => $vendor->id, 'status' => 'rejected']);

        $this->actingAs($this->engineer)
            ->put("/expenses/{$expense->id}", $this->payload(['vendor_name' => 'Changed', 'vendor_trn' => '000']))
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame($vendor->id, $expense->vendor_id);
        $this->assertSame('Linked Supplier', $expense->vendor_name);
        $this->assertSame('123456789012345', $expense->vendor_trn);
    }

    public function test_only_accountants_see_the_vendor_list_in_the_expense_form(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Listed Vendor LLC']);

        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('id="expVendorPick"', false)
            ->assertSee('Listed Vendor LLC');

        $this->actingAs($this->engineer)->get('/expenses')
            ->assertOk()
            ->assertDontSee('id="expVendorPick"', false)
            ->assertDontSee('Listed Vendor LLC');
    }

    public function test_vendor_list_displays_name_with_trn_in_brackets_on_web_and_mobile_api(): void
    {
        $withTrn = Vendor::factory()->create([
            'name' => 'Al Futtaim L.L C',
            'trn' => '100200300400500',
            'address' => 'Festival City, Dubai',
        ]);
        $withoutTrn = Vendor::factory()->create([
            'name' => 'No TRN Supplier',
            'trn' => null,
        ]);

        $this->assertSame('Al Futtaim L.L C (TRN: 100200300400500)', $withTrn->displayLabel());
        $this->assertSame('No TRN Supplier', $withoutTrn->displayLabel());

        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('Al Futtaim L.L C (TRN: 100200300400500)')
            ->assertSee('No TRN Supplier');

        $project = Project::where('status', 'inprogress')->firstOrFail();
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $this->actingAs($superAdmin)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Al Futtaim L.L C (TRN: 100200300400500)');

        $this->actingAs($this->accountant, 'sanctum')->getJson('/api/v1/expenses/meta')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $withTrn->id,
                'name' => 'Al Futtaim L.L C',
                'trn' => '100200300400500',
                'label' => 'Al Futtaim L.L C (TRN: 100200300400500)',
            ]);

        $this->actingAs($this->engineer, 'sanctum')->getJson('/api/v1/expenses/meta')
            ->assertOk()
            ->assertJsonPath('vendors', []);
    }

    public function test_vendor_list_automatically_pulls_zoho_vendors_and_supports_manual_sync(): void
    {
        config(['zoho.mock_driver' => false]);
        Cache::flush();

        ZohoConnection::create([
            'client_id' => 'client_123',
            'client_secret' => 'secret_123',
            'access_token' => 'live_token',
            'refresh_token' => 'refresh_token',
            'organization_id' => 'org_999',
            'organization_name' => 'Rich Mount UAE',
            'api_domain' => 'https://www.zohoapis.com',
            'accounts_server' => 'https://accounts.zoho.com',
            'token_expires_at' => now()->addHour(),
        ]);

        Http::fake([
            'https://www.zohoapis.com/books/v3/contacts/zc_102*' => Http::response([
                'code' => 0,
                'contact' => [
                    'contact_id' => 'zc_102',
                    'contact_name' => 'Danube Hardware LLC',
                    'tax_reg_no' => '100999888777666',
                    'billing_address' => ['address' => 'Al Quoz Industrial 2', 'city' => 'Dubai'],
                ],
            ]),
            'https://www.zohoapis.com/books/v3/contacts*' => Http::response([
                'code' => 0,
                'contacts' => [
                    [
                        'contact_id' => 'zc_101',
                        'contact_name' => 'Al Futtaim L.L C',
                        'company_name' => 'Al Futtaim L.L C',
                        'status' => 'active',
                        'tax_reg_no' => '100555666777888',
                        'billing_address' => [
                            'address' => 'Festival Tower',
                            'city' => 'Dubai',
                            'country' => 'UAE',
                        ],
                    ],
                    [
                        'contact_id' => 'zc_102',
                        'contact_name' => 'Danube Hardware LLC',
                        'status' => 'active',
                        'tax_reg_no' => '',
                        // Empty tax_reg_no key on list item -> still triggers contact detail lookup
                    ],
                    [
                        'contact_id' => 'zc_103',
                        'contact_name' => 'Abu Shahid Auto Elect LLC',
                        'status' => 'active',
                        'tax_reg_no' => '',
                        'tax_info_list' => [
                            ['place_of_supply' => 'DU'],
                            ['tax_reg_no' => '100777111222333'],
                        ],
                    ],
                ],
                'page_context' => ['has_more_page' => false],
            ]),
        ]);

        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('id="syncZohoVendorsBtn"', false)
            ->assertSee('Al Futtaim L.L C (TRN: 100555666777888)')
            ->assertSee('Danube Hardware LLC (TRN: 100999888777666)')
            ->assertSee('Abu Shahid Auto Elect LLC (TRN: 100777111222333)');

        $this->assertDatabaseHas('vendors', [
            'zoho_contact_id' => 'zc_101',
            'name' => 'Al Futtaim L.L C',
            'trn' => '100555666777888',
            'address' => 'Festival Tower, Dubai, UAE',
        ]);

        $this->assertDatabaseHas('vendors', [
            'zoho_contact_id' => 'zc_102',
            'name' => 'Danube Hardware LLC',
            'trn' => '100999888777666',
            'address' => 'Al Quoz Industrial 2, Dubai',
        ]);

        $this->assertDatabaseHas('vendors', [
            'zoho_contact_id' => 'zc_103',
            'name' => 'Abu Shahid Auto Elect LLC',
            'trn' => '100777111222333',
        ]);

        // Manual sync endpoint works for Accountant and denies Engineer
        $this->actingAs($this->engineer)->postJson('/zoho/vendors/sync')->assertForbidden();

        $this->actingAs($this->accountant)->postJson('/zoho/vendors/sync')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment([
                'name' => 'Al Futtaim L.L C',
                'label' => 'Al Futtaim L.L C (TRN: 100555666777888)',
            ]);
    }

    public function test_accountant_can_select_zoho_vendor_while_approving_engineer_expense(): void
    {
        $zohoVendor = Vendor::factory()->create([
            'zoho_contact_id' => 'zc_alfuttaim_555',
            'name' => 'Al Futtaim L.L C',
            'trn' => '100555666777888',
            'address' => 'Festival Tower, Dubai',
        ]);

        // Engineer records scanned vendor details (not linked to Vendor List yet)
        $expense = $this->makePendingExpense();
        $this->assertNull($expense->vendor_id);
        $this->assertSame('Typed By Engineer', $expense->vendor_name);

        // Finance page renders approve modal with Zoho Vendor List picker
        $this->actingAs($this->accountant)->get('/expenses')
            ->assertOk()
            ->assertSee('id="approveExpenseModal"', false)
            ->assertSee('id="approveExpenseVendorPick"', false)
            ->assertSee('Al Futtaim L.L C (TRN: 100555666777888)');

        // Accountant selects correct Zoho vendor and approves (with verify_bill)
        $this->actingAs($this->accountant)
            ->post("/finance/expenses/{$expense->id}/approve", [
                'verify_bill' => '1',
                'vendor_id' => $zohoVendor->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $expense->refresh();
        $this->assertSame('approved', $expense->status);
        $this->assertNotNull($expense->verified_at);
        $this->assertSame($zohoVendor->id, $expense->vendor_id);
        $this->assertSame('Al Futtaim L.L C', $expense->vendor_name);
        $this->assertSame('100555666777888', $expense->vendor_trn);
        $this->assertSame('Festival Tower, Dubai', $expense->vendor_address);

        // Also supports creating a new vendor right during approval
        $secondExpense = $this->makePendingExpense();
        $this->actingAs($this->accountant)
            ->post("/finance/expenses/{$secondExpense->id}/approve", [
                'verify_bill' => '0',
                'create_vendor' => '1',
                'vendor_name' => 'New Zoho Vendor LLC',
                'vendor_trn' => '100777888999000',
                'vendor_address' => 'Business Bay, Dubai',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $secondExpense->refresh();
        $this->assertSame('approved', $secondExpense->status);
        $this->assertNull($secondExpense->verified_at);
        $this->assertSame('New Zoho Vendor LLC', $secondExpense->vendor_name);
        $this->assertDatabaseHas('vendors', [
            'id' => $secondExpense->vendor_id,
            'name' => 'New Zoho Vendor LLC',
            'trn' => '100777888999000',
        ]);
    }
}
