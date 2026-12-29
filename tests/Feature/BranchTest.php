<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_view_branches(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->get('/branches');
        $response->assertStatus(200);
        $response->assertSee('Head Office');
        $response->assertSee('Branch 1 (R & A)');
        $response->assertSee('Branch 2 (N & R)');
    }

    public function test_branches_list_can_be_searched_and_filtered_by_status(): void
    {
        $this->actingAs(User::where('email', 'john.doe@richmount.ae')->first());
        Branch::where('name', 'Branch 2 (N & R)')->update(['is_active' => false]);

        $this->get('/branches?branch_search=RMW')
            ->assertOk()
            ->assertSee('Branch 1 (R & A)')
            ->assertDontSee('Industrial Area 12');

        $inactive = $this->get('/branches?branch_status=inactive')->assertOk();
        $inactive->assertSee('Industrial Area 12');
        $inactive->assertDontSee('Business Bay, Tower A');

        $this->get('/branches?branch_search=no-such-branch')
            ->assertOk()
            ->assertSee('No branches match your filters.');
    }

    public function test_engineers_list_can_be_searched_and_filtered_by_branch(): void
    {
        $this->actingAs(User::where('email', 'john.doe@richmount.ae')->first());
        $headOffice = Branch::where('name', 'Head Office')->first();
        $branch1 = Branch::where('name', 'Branch 1 (R & A)')->first();
        $headEngineer = User::where('role_name', 'engineer')->where('branch_id', $headOffice->id)->first();
        $branch1Engineer = User::where('role_name', 'engineer')->where('branch_id', $branch1->id)->first();

        $this->get('/branches?engineer_search='.urlencode($headEngineer->email))
            ->assertOk()
            ->assertSee($headEngineer->email)
            ->assertDontSee($branch1Engineer->email);

        $this->get('/branches?engineer_branch='.$branch1->id)
            ->assertOk()
            ->assertSee($branch1Engineer->email)
            ->assertDontSee($headEngineer->email);
    }

    public function test_super_admin_can_create_branch(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->post('/branches', [
            'name' => 'Ras Al Khaimah Branch',
            'short_name' => 'RAK',
            'code' => 'Branch 4',
            'country' => 'UAE',
            'quote_format' => 'format_1',
            'trn_number' => '100 234 567 800 004',
            'phone' => '+971 7 123 4567',
        ]);

        $response->assertRedirect('/branches');
        $this->assertDatabaseHas('branches', ['code' => 'Branch 4']);
    }

    public function test_super_admin_can_update_branch(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $branch = Branch::first();
        $this->actingAs($admin);

        $response = $this->put("/branches/{$branch->id}", [
            'name' => 'Dubai Main HQ',
            'short_name' => 'Dubai HQ',
            'code' => $branch->code,
            'country' => 'UAE',
            'quote_format' => 'format_1',
        ]);

        $response->assertRedirect('/branches');
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Dubai Main HQ',
        ]);
    }

    public function test_user_can_switch_active_branch(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $branch = Branch::first();
        $this->actingAs($admin);

        $response = $this->post('/switch-branch', [
            'branch_id' => $branch->id,
        ]);

        $response->assertSessionHas('active_branch_id', $branch->id);
        $response->assertSessionHas('toast_info');
    }

    public function test_user_can_switch_to_all_branches(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->post('/switch-branch', [
            'branch_id' => 'all',
        ]);

        $response->assertSessionHas('active_branch_id', 'all');
        $response->assertSessionHas('toast_info');
    }

    public function test_branch_list_pages_ten_rows_at_a_time_while_json_returns_all(): void
    {
        $this->actingAs(User::where('email', 'john.doe@richmount.ae')->firstOrFail());

        foreach (range(1, 10) as $index) {
            Branch::create([
                'name' => 'Paged Branch '.$index,
                'short_name' => 'PB'.$index,
                'code' => 'Paged '.$index,
                'country' => 'UAE',
                'quote_format' => 'format_1',
            ]);
        }
        $branchCount = Branch::count();

        $this->get('/branches')
            ->assertOk()
            ->assertViewHas('branches', fn ($branches) => $branches->count() === 10 && $branches->total() === $branchCount)
            ->assertSee('branch_page=2', false);

        $this->get('/branches?branch_page=2')
            ->assertViewHas('branches', fn ($branches) => $branches->count() === $branchCount - 10);

        $this->getJson('/branches')
            ->assertOk()
            ->assertJsonCount($branchCount, 'branches');
    }

    public function test_branch_document_numbers_use_branch_prefixes_and_continue_across_years(): void
    {
        $headOffice = Branch::where('name', 'Head Office')->firstOrFail();
        $branch1 = Branch::where('name', 'Branch 1 (R & A)')->firstOrFail();
        $branch2 = Branch::where('name', 'Branch 2 (N & R)')->firstOrFail();
        $admin = User::where('role_name', 'super_admin')->firstOrFail();

        $this->travelTo(\Carbon\Carbon::create(2027, 6, 15));

        $this->assertSame('RMC-LD-1001-27', \App\Models\Lead::nextLeadNumber($headOffice->id));
        $this->assertSame('RMC-QTN-1001-27', \App\Models\Quotation::nextQuoteNumber($headOffice->id));
        $this->assertSame('RMC-PRJ-1001-27', \App\Models\Project::nextProjectNumber($headOffice->id));
        $this->assertSame('RMC-EXP-1001-27', \App\Models\Expense::nextExpenseNumber($headOffice->id));
        $this->assertSame('RMC-TRF-1001-27', \App\Models\Transfer::nextTransferNumber($headOffice->id));

        $this->assertSame('RMW-LD-1001-27', \App\Models\Lead::nextLeadNumber($branch1->id));
        $this->assertSame('RMW-QTN-1001-27', \App\Models\Quotation::nextQuoteNumber($branch1->id));
        $this->assertSame('RMW-PRJ-1001-27', \App\Models\Project::nextProjectNumber($branch1->id));
        $this->assertSame('RMW-EXP-1001-27', \App\Models\Expense::nextExpenseNumber($branch1->id));
        $this->assertSame('RMW-TRF-1001-27', \App\Models\Transfer::nextTransferNumber($branch1->id));

        $this->assertSame('RMA-LD-1001-27', \App\Models\Lead::nextLeadNumber($branch2->id));
        $this->assertSame('RMA-QTN-1001-27', \App\Models\Quotation::nextQuoteNumber($branch2->id));
        $this->assertSame('RMA-PRJ-1001-27', \App\Models\Project::nextProjectNumber($branch2->id));
        $this->assertSame('RMA-EXP-1001-27', \App\Models\Expense::nextExpenseNumber($branch2->id));
        $this->assertSame('RMA-TRF-1001-27', \App\Models\Transfer::nextTransferNumber($branch2->id));

        $lead = \App\Models\Lead::create([
            'lead_number' => \App\Models\Lead::nextLeadNumber($headOffice->id),
            'lead_date' => now()->toDateString(),
            'company_name' => 'Alpha Client',
            'customer_name' => 'Alpha Client',
            'subject' => 'Alpha Site Inquiry',
            'branch_id' => $headOffice->id,
            'created_by_id' => $admin->id,
            'stage' => 'new',
            'status' => 'New',
        ]);
        \App\Models\Quotation::create([
            'quote_number' => 'RMC-QTN-1001-27_R1',
            'lead_id' => $lead->id,
            'branch_id' => $headOffice->id,
            'prepared_by_id' => $admin->id,
            'quote_date' => now()->toDateString(),
            'status' => 'sent',
            'subtotal' => 100,
            'vat_rate' => 0.05,
            'vat_amount' => 5,
            'grand_total' => 105,
        ]);
        \App\Models\Project::create([
            'project_number' => \App\Models\Project::nextProjectNumber($headOffice->id),
            'name' => 'Alpha Project',
            'branch_id' => $headOffice->id,
            'created_by_id' => $admin->id,
            'client_name' => 'Alpha Client',
            'contract_value' => 105,
            'status' => 'open',
        ]);
        \App\Models\Expense::create([
            'expense_number' => \App\Models\Expense::nextExpenseNumber($headOffice->id),
            'branch_id' => $headOffice->id,
            'user_id' => $admin->id,
            'vendor_name' => 'Alpha Vendor',
            'date' => now()->toDateString(),
            'type' => 'cash',
            'category' => 'purchase',
            'subtotal' => 50,
            'vat_rate' => 0.05,
            'vat_amount' => 2.5,
            'grand_total' => 52.5,
            'status' => 'pending',
        ]);
        \App\Models\Transfer::create([
            'transfer_number' => \App\Models\Transfer::nextTransferNumber($headOffice->id),
            'date' => now()->toDateString(),
            'from_user_id' => null,
            'to_user_id' => User::where('role_name', 'engineer')->firstOrFail()->id,
            'branch_id' => $headOffice->id,
            'created_by_id' => $admin->id,
            'amount' => 100,
            'original_amount' => 100,
            'payment_method' => 'cash',
            'status' => 'pending',
        ]);

        // After 2027 (in 2028), suffix switches to -28 while numbering continues cleanly from 1002
        $this->travelTo(\Carbon\Carbon::create(2028, 1, 5));

        $this->assertSame('RMC-LD-1002-28', \App\Models\Lead::nextLeadNumber($headOffice->id));
        $this->assertSame('RMC-QTN-1002-28', \App\Models\Quotation::nextQuoteNumber($headOffice->id));
        $this->assertSame('RMC-PRJ-1002-28', \App\Models\Project::nextProjectNumber($headOffice->id));
        $this->assertSame('RMC-EXP-1002-28', \App\Models\Expense::nextExpenseNumber($headOffice->id));
        $this->assertSame('RMC-TRF-1002-28', \App\Models\Transfer::nextTransferNumber($headOffice->id));

        // Branch 1 still starts at 1001 independently, with -28 suffix in 2028
        $this->assertSame('RMW-LD-1001-28', \App\Models\Lead::nextLeadNumber($branch1->id));
    }
}
