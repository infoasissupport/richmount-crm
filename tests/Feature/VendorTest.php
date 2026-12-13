<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'type' => 'card',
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
            'type' => 'card',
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
        $expense->update(['vendor_id' => $vendor->id]);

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
}
