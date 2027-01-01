<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Project;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Support\ExpenseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpenseCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();

        $this->engineer = User::where('role_name', 'engineer')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function payload(array $fields): array
    {
        return $fields + [
            'type' => 'cash',
            'subtotal' => 100,
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
            'vat_rate' => '0.05',
            'date' => now()->toDateString(),
            'description' => 'Category rule test',
        ];
    }

    private function vehicle(): Vehicle
    {
        return Vehicle::create(['name' => 'Site Pickup', 'registration_number' => 'DXB P 1234', 'is_active' => true]);
    }

    private function project(): Project
    {
        return Project::create([
            'project_number' => 'PRJ-CAT-001',
            'name' => 'Category Project',
            'branch_id' => $this->engineer->branch_id,
            'client_name' => 'Category Client',
            'contract_value' => 1000,
            'status' => 'open',
        ]);
    }

    public function test_wages_need_the_party_name_and_store_it(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'wages']))
            ->assertSessionHasErrors(['wages_party' => 'Enter the party name for these wages.']);

        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'wages', 'wages_party' => 'Al Noor Labour Supply']))
            ->assertSessionHasNoErrors();

        $expense = Expense::where('wages_party', 'Al Noor Labour Supply')->firstOrFail();
        $this->assertSame('wages', $expense->category);
        $this->assertSame('Wages (Outside Labour)', $expense->categoryLabel());
    }

    public function test_accountant_can_select_wages_party_from_zoho_vendor_sync_on_create_and_approval(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $zohoVendor = Vendor::create([
            'name' => 'Al Manar Technical Workers LLC',
            'zoho_contact_id' => 'zc_9001',
        ]);

        // Accountant creating a Wages expense picks from Zoho vendor list
        $this->actingAs($accountant)
            ->post(route('expenses.store'), $this->payload([
                'category' => 'wages',
                'vendor_id' => $zohoVendor->id,
            ]))
            ->assertSessionHasNoErrors();

        $acctExpense = Expense::where('user_id', $accountant->id)->where('category', 'wages')->firstOrFail();
        $this->assertSame($zohoVendor->id, $acctExpense->vendor_id);
        $this->assertSame('Al Manar Technical Workers LLC', $acctExpense->wages_party);

        // Engineer submits Wages with typed party, Accountant links official Zoho vendor on approval
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload([
                'category' => 'wages',
                'wages_party' => 'Al Manar Labour',
            ]))
            ->assertSessionHasNoErrors();

        $engExpense = Expense::where('user_id', $this->engineer->id)->where('category', 'wages')->firstOrFail();
        $this->actingAs($accountant)
            ->post(route('finance.expenses.approve', $engExpense), [
                'vendor_id' => $zohoVendor->id,
                'verify_bill' => '1',
            ])
            ->assertRedirect();

        $engExpense->refresh();
        $this->assertSame('approved', $engExpense->status);
        $this->assertSame($zohoVendor->id, $engExpense->vendor_id);
        $this->assertSame('Al Manar Technical Workers LLC', $engExpense->wages_party);
    }

    public function test_travelling_expense_requires_party_name_and_mode(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'travelling']))
            ->assertSessionHasErrors([
                'wages_party' => 'Enter the party name for this travelling expense.',
                'travel_mode' => 'Select the travel mode (Air, Metro, Taxi, or Others).',
            ]);

        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload([
                'category' => 'travelling',
                'wages_party' => 'Ramesh Kumar',
                'travel_mode' => 'bus',
            ]))
            ->assertSessionHasErrors(['travel_mode']);

        foreach (['air', 'metro', 'taxi', 'others'] as $mode) {
            $this->actingAs($this->engineer)
                ->post(route('expenses.store'), $this->payload([
                    'category' => 'travelling',
                    'wages_party' => "Traveller {$mode}",
                    'travel_mode' => $mode,
                ]))
                ->assertSessionHasNoErrors();

            $saved = Expense::where('wages_party', "Traveller {$mode}")->firstOrFail();
            $this->assertSame('travelling', $saved->category);
            $this->assertSame($mode, $saved->travel_mode);
        }
    }

    public function test_party_name_and_travel_mode_are_dropped_for_other_types(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload([
                'category' => 'meals',
                'wages_party' => 'Should Not Save',
                'travel_mode' => 'air',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('expenses', ['wages_party' => 'Should Not Save']);
        $this->assertDatabaseMissing('expenses', ['category' => 'meals', 'travel_mode' => 'air']);
    }

    public function test_vehicle_parking_and_vehicle_fuel_require_vehicle(): void
    {
        $project = $this->project();

        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'parking', 'project_id' => $project->id]))
            ->assertSessionHasErrors(['vehicle_id' => 'Select the vehicle for this parking expense.']);

        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'fuel', 'project_id' => $project->id]))
            ->assertSessionHasErrors(['vehicle_id' => 'Select the vehicle for this fuel expense.']);

        $vehicle = $this->vehicle();
        foreach (['parking', 'fuel'] as $cat) {
            $this->actingAs($this->engineer)
                ->post(route('expenses.store'), $this->payload([
                    'category' => $cat,
                    'project_id' => $project->id,
                    'vehicle_id' => $vehicle->id,
                ]))
                ->assertSessionHasNoErrors();

            $expense = Expense::where('category', $cat)->firstOrFail();
            $this->assertNull($expense->project_id);
            $this->assertSame($vehicle->id, $expense->vehicle_id);
        }
    }

    public function test_only_three_categories_sync_as_zoho_bills(): void
    {
        $billCategories = [
            ExpenseCategory::Purchase->value,
            ExpenseCategory::AssetPurchase->value,
            ExpenseCategory::AssetPurchaseVehicle->value,
        ];

        foreach (ExpenseCategory::cases() as $case) {
            $this->assertSame(
                in_array($case->value, $billCategories, true),
                $case->syncsAsZohoBill(),
                "Unexpected Zoho Bill flag for {$case->value}"
            );
        }
    }

    public function test_old_expense_types_are_no_longer_accepted(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'materials']))
            ->assertSessionHasErrors('category');
    }

    public function test_form_lists_the_new_expense_types(): void
    {
        $this->actingAs($this->engineer)->get(route('expenses.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Purchase (Materials / Tools / Site Fuel / Rental)',
                'Asset Purchase (FA &amp; Equipments)',
                'Asset Purchase (Vehicle)',
                'Delivery &amp; Transportation Expense',
                'Travelling Expense',
                'Vehicle Fuel Expense',
                'Food &amp; Refreshment Expense',
                'Vehicle Parking Expense',
                'Permit &amp; Gate Pass Expense',
                'Wages (Outside Labour)',
                'Housekeeping Expense',
                'Digital &amp; IT Service Expense',
                'Other Miscellaneous Expense',
            ], false);
    }
}
