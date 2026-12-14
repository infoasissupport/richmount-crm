<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderVendorTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $this->project = Project::where('status', 'inprogress')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'po_date' => now()->toDateString(),
            'items' => [['description' => 'Gypsum panels', 'quantity' => 10, 'unit_price' => 50]],
        ], $overrides);
    }

    public function test_vendor_picked_from_the_list_copies_its_name_and_trn_onto_the_po(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Saint-Gobain Gyproc', 'trn' => '100123456700003']);

        $this->actingAs($this->superAdmin)
            ->post(route('po.store', $this->project), $this->payload([
                'vendor_id' => $vendor->id,
                'vendor_trn' => 'typed-trn-is-ignored',
            ]))
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('project_id', $this->project->id)->latest('id')->firstOrFail();
        $this->assertSame('Saint-Gobain Gyproc', $po->vendor_name);
        $this->assertSame('100123456700003', $po->vendor_trn);
    }

    public function test_new_vendor_is_added_to_the_vendor_list_with_the_po(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('po.store', $this->project), $this->payload([
                'create_vendor' => 1,
                'vendor_name' => 'Al Futtaim Steel',
                'vendor_trn' => '100999888700003',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vendors', [
            'name' => 'Al Futtaim Steel',
            'trn' => '100999888700003',
            'created_by_id' => $this->superAdmin->id,
        ]);
        $this->assertDatabaseHas('purchase_orders', [
            'project_id' => $this->project->id,
            'vendor_name' => 'Al Futtaim Steel',
            'vendor_trn' => '100999888700003',
        ]);
    }

    public function test_po_needs_a_vendor_from_the_list_or_a_new_unique_vendor(): void
    {
        Vendor::factory()->create(['name' => 'Existing Vendor']);
        $this->actingAs($this->superAdmin);

        $this->post(route('po.store', $this->project), $this->payload())
            ->assertSessionHasErrors(['vendor_id' => 'Select the vendor from the vendor list, or add a new vendor.']);

        $this->post(route('po.store', $this->project), $this->payload(['create_vendor' => 1, 'vendor_name' => 'Existing Vendor']))
            ->assertSessionHasErrors('vendor_name');

        $this->assertDatabaseMissing('purchase_orders', ['project_id' => $this->project->id, 'vendor_name' => 'Existing Vendor']);
    }

    public function test_project_page_lists_vendors_in_the_po_vendor_dropdown(): void
    {
        Vendor::factory()->create(['name' => 'Dropdown Vendor LLC']);

        $this->actingAs($this->superAdmin)
            ->get(route('projects.show', $this->project))
            ->assertOk()
            ->assertSee('id="vVendorPick"', false)
            ->assertSee('Dropdown Vendor LLC');
    }
}
