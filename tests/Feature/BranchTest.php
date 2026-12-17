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
        $response->assertSee('Dubai Branch');
        $response->assertSee('Abu Dhabi Branch');
        $response->assertSee('Sharjah Branch');
    }

    public function test_branches_list_can_be_searched_and_filtered_by_status(): void
    {
        $this->actingAs(User::where('email', 'john.doe@richmount.ae')->first());
        Branch::where('name', 'Sharjah Branch')->update(['is_active' => false]);

        $this->get('/branches?branch_search=Abu')
            ->assertOk()
            ->assertSee('Abu Dhabi Branch')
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
        $dubai = Branch::where('name', 'Dubai Branch')->first();
        $abuDhabi = Branch::where('name', 'Abu Dhabi Branch')->first();
        $dubaiEngineer = User::where('role_name', 'engineer')->where('branch_id', $dubai->id)->first();
        $abuDhabiEngineer = User::where('role_name', 'engineer')->where('branch_id', $abuDhabi->id)->first();

        $this->get('/branches?engineer_search='.urlencode($dubaiEngineer->email))
            ->assertOk()
            ->assertSee($dubaiEngineer->email)
            ->assertDontSee($abuDhabiEngineer->email);

        $this->get('/branches?engineer_branch='.$abuDhabi->id)
            ->assertOk()
            ->assertSee($abuDhabiEngineer->email)
            ->assertDontSee($dubaiEngineer->email);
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
}
