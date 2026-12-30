<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Project;
use App\Models\User;
use App\Models\Vehicle;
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
        $this->assertSame('Wages', $expense->categoryLabel());
    }

    public function test_party_name_is_dropped_for_other_types(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'meals', 'wages_party' => 'Should Not Save']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('expenses', ['wages_party' => 'Should Not Save']);
    }

    public function test_parking_needs_a_project_or_a_vehicle(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'parking']))
            ->assertSessionHasErrors(['vehicle_id' => 'Select a project or a vehicle for this expense.']);
    }

    public function test_parking_cannot_be_charged_to_both(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload([
                'category' => 'parking',
                'project_id' => $this->project()->id,
                'vehicle_id' => $this->vehicle()->id,
            ]))
            ->assertSessionHasErrors(['vehicle_id' => 'Parking is charged to a project or a vehicle, not both.']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function parkingTargets(): array
    {
        return ['project' => ['project'], 'vehicle' => ['vehicle']];
    }

    #[DataProvider('parkingTargets')]
    public function test_parking_is_saved_against_one_project_or_vehicle(string $target): void
    {
        $fields = $target === 'project' ? ['project_id' => $this->project()->id] : ['vehicle_id' => $this->vehicle()->id];

        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'parking'] + $fields))
            ->assertSessionHasNoErrors();

        $expense = Expense::where('category', 'parking')->firstOrFail();
        $this->assertSame($fields['project_id'] ?? null, $expense->project_id);
        $this->assertSame($fields['vehicle_id'] ?? null, $expense->vehicle_id);
    }

    public function test_fuel_still_needs_a_vehicle(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('expenses.store'), $this->payload(['category' => 'fuel', 'project_id' => $this->project()->id]))
            ->assertSessionHasErrors(['vehicle_id' => 'Select the vehicle for this fuel expense.']);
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
                'Purchase (Materials / Fuel / Rental)',
                'Asset Purchase (Tools, Equipment &amp; Vehicle)',
                'Transportation &amp; Delivery',
                'Fuel (Vehicle)',
                'Wages',
                'Food &amp; Refreshment',
                'Parking',
                'Permit Fee',
                'Other Expense',
            ], false);
    }
}
