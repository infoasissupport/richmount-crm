<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_grant_and_revoke_a_role_permission_and_it_is_audited(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());
        $accountant = Role::findByName('accountant', 'web');
        $this->assertFalse($accountant->hasPermissionTo('leads.view'));

        $this->patchJson(route('roles.permissions.update'), ['role' => 'accountant', 'permission' => 'leads.view', 'granted' => true])
            ->assertOk()
            ->assertJson(['granted' => true]);
        $this->assertTrue($accountant->fresh()->hasPermissionTo('leads.view'));

        $this->patchJson(route('roles.permissions.update'), ['role' => 'accountant', 'permission' => 'leads.view', 'granted' => false])
            ->assertOk()
            ->assertJson(['granted' => false]);
        $this->assertFalse($accountant->fresh()->hasPermissionTo('leads.view'));

        $this->assertSame(
            ['permission_granted', 'permission_revoked'],
            AuditLog::whereIn('action', ['permission_granted', 'permission_revoked'])->orderBy('id')->pluck('action')->all()
        );
    }

    public function test_super_admin_role_and_unknown_permissions_cannot_be_changed(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());

        $this->patchJson(route('roles.permissions.update'), ['role' => 'super_admin', 'permission' => 'users.edit', 'granted' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
        $this->assertTrue(Role::findByName('super_admin', 'web')->hasPermissionTo('users.edit'));

        $this->patchJson(route('roles.permissions.update'), ['role' => 'engineer', 'permission' => 'no.such.permission', 'granted' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permission');
    }

    public function test_user_without_roles_edit_cannot_change_permissions(): void
    {
        $this->actingAs(User::where('role_name', 'engineer')->first());

        $this->patchJson(route('roles.permissions.update'), ['role' => 'engineer', 'permission' => 'users.edit', 'granted' => true])
            ->assertForbidden();
        $this->assertFalse(Role::findByName('engineer', 'web')->hasPermissionTo('users.edit'));
    }

    public function test_matrix_renders_checkboxes_for_editable_roles_only(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->first());

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('data-perm-role="engineer"', false)
            ->assertDontSee('data-perm-role="super_admin"', false);
    }

    public function test_clear_dummy_data_command_wipes_business_tables_and_preserves_users_roles_and_permissions(): void
    {
        $userCount = User::count();
        $roleCount = Role::count();
        $branchCount = Branch::count();
        User::query()->update(['cash_balance' => 250]);

        $this->artisan('app:clear-dummy-data')->assertSuccessful();

        $this->assertSame($userCount, User::count());
        $this->assertSame($roleCount, Role::count());
        $this->assertSame($branchCount, Branch::count());
        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Quotation::count());
        $this->assertSame(0, Project::count());
        $this->assertSame(0, Expense::count());
        $this->assertSame(0, Transfer::count());
        $this->assertSame(0.0, (float) User::firstOrFail()->cash_balance);
        $this->assertTrue(User::where('role_name', 'super_admin')->firstOrFail()->hasRole('super_admin'));
    }

    public function test_super_admin_can_create_custom_user_type_assign_permissions_and_create_employee_with_it(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();
        $this->actingAs($superAdmin);

        // Create custom user type with specific permissions
        $this->post(route('roles.store'), [
            'display_name' => 'Site Supervisor',
            'permissions' => ['dashboard.view', 'leads.view', 'leads.create', 'projects.view', 'expenses.view', 'expenses.create'],
        ])->assertRedirect(route('users.index').'#matrix')->assertSessionHasNoErrors();

        $role = Role::findByName('site_supervisor', 'web');
        $this->assertSame('Site Supervisor', $role->display_name);
        $this->assertTrue($role->hasPermissionTo('leads.create'));
        $this->assertFalse($role->hasPermissionTo('users.edit'));

        // Matrix & user form now show the custom user type and its editable permission checkboxes
        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('Site Supervisor')
            ->assertSee('value="site_supervisor"', false)
            ->assertSee('data-perm-role="site_supervisor"', false);

        // Matrix toggle works for the new custom user type
        $this->patchJson(route('roles.permissions.update'), [
            'role' => 'site_supervisor',
            'permission' => 'quotes.view',
            'granted' => true,
        ])->assertOk()->assertJson(['granted' => true]);
        $this->assertTrue($role->fresh()->hasPermissionTo('quotes.view'));

        // Create a new employee with the custom user type + multi-branch access
        $this->post(route('users.store'), [
            'name' => 'Vikram Nair',
            'email' => 'vikram@richmount.ae',
            'password' => 'secret123',
            'role_name' => 'site_supervisor',
            'branch_id' => $branch->id,
            'all_branches' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $employee = User::where('email', 'vikram@richmount.ae')->firstOrFail();
        $this->assertSame('site_supervisor', $employee->role_name);
        $this->assertSame('Site Supervisor', $employee->role_label);
        $this->assertTrue($employee->hasRole('site_supervisor'));
        $this->assertTrue($employee->can('leads.create'));
        $this->assertTrue($employee->can('quotes.view'));
        $this->assertFalse($employee->can('users.edit'));

        // Signed-in employee with custom user type accesses permitted pages and is blocked from unpermitted ones
        $this->actingAs($employee)->get(route('dashboard'))->assertOk();
        $this->actingAs($employee)->get(route('leads.index'))->assertOk();
        $this->actingAs($employee)->get(route('projects.index'))->assertOk();
        $this->actingAs($employee)->get(route('users.index'))->assertForbidden();
    }

    public function test_custom_user_type_can_copy_permissions_be_renamed_and_deleted_when_unused(): void
    {
        $superAdmin = User::where('role_name', 'super_admin')->firstOrFail();
        $branch = Branch::firstOrFail();
        $this->actingAs($superAdmin);

        // Copy permissions from engineer when creating a new custom role
        $this->post(route('roles.store'), [
            'display_name' => 'Junior Engineer',
            'copy_from' => 'engineer',
        ])->assertRedirect(route('users.index').'#matrix')->assertSessionHasNoErrors();

        $custom = Role::findByName('junior_engineer', 'web');
        $this->assertTrue($custom->hasPermissionTo('expenses.create'));

        // Duplicate name or reserved super_admin rejected
        $this->post(route('roles.store'), ['display_name' => 'Junior Engineer'])
            ->assertSessionHasErrors('display_name');
        $this->post(route('roles.store'), ['display_name' => 'Super Admin'])
            ->assertSessionHasErrors('display_name');

        // Rename custom user type
        $this->put(route('roles.update', $custom), [
            'display_name' => 'Field Coordinator',
            'permissions' => ['dashboard.view', 'projects.view'],
        ])->assertRedirect(route('users.index').'#matrix')->assertSessionHasNoErrors();

        $this->assertSame('Field Coordinator', $custom->fresh()->display_name);
        $this->assertTrue($custom->fresh()->hasPermissionTo('projects.view'));
        $this->assertFalse($custom->fresh()->hasPermissionTo('expenses.create'));

        // Cannot delete while a user is assigned to it
        $user = User::create([
            'name' => 'Field User',
            'email' => 'field@richmount.ae',
            'password' => bcrypt('secret123'),
            'role_name' => $custom->name,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $user->syncRoles([$custom->name]);

        $this->delete(route('roles.destroy', $custom))
            ->assertRedirect(route('users.index').'#matrix')
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('roles', ['id' => $custom->id]);

        // Reassign user, then deletion succeeds
        $user->update(['role_name' => 'engineer']);
        $user->syncRoles(['engineer']);

        $this->delete(route('roles.destroy', $custom))
            ->assertRedirect(route('users.index').'#matrix')
            ->assertSessionHas('toast_info');
        $this->assertDatabaseMissing('roles', ['id' => $custom->id]);

        // Built-in system roles cannot be deleted
        $engineerRole = Role::findByName('engineer', 'web');
        $this->delete(route('roles.destroy', $engineerRole))
            ->assertRedirect(route('users.index').'#matrix')
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('roles', ['id' => $engineerRole->id]);
    }

    public function test_user_without_roles_edit_cannot_manage_user_types(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        $this->actingAs($engineer)
            ->post(route('roles.store'), ['display_name' => 'Unauthorized Role'])
            ->assertForbidden();
    }

    public function test_site_in_charge_loses_lead_and_quotation_access_but_keeps_the_rest(): void
    {
        $project = Project::whereNotNull('quotation_id')->whereNotNull('lead_id')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->first();
        $role = Role::create(['name' => 'site_in_charge', 'guard_name' => 'web']);
        $role->syncPermissions(Role::findByName('engineer', 'web')->permissions);
        $siteInCharge = User::factory()->create(['role_name' => 'site_in_charge', 'branch_id' => $project->branch_id]);
        $siteInCharge->syncRoles(['site_in_charge']);

        (require database_path('migrations/2026_12_31_060333_revoke_leads_and_quotes_from_site_in_charge_role.php'))->up();

        $this->actingAs($siteInCharge->fresh());
        foreach (['dashboard', 'projects.index', 'expenses.index'] as $page) {
            $this->get(route($page))
                ->assertOk()
                ->assertDontSee('title="Lead Management"', false)
                ->assertDontSee('title="Quotations"', false)
                ->assertSee('title="Projects"', false)
                ->assertSee('title="Expenses"', false);
        }
        foreach (['leads.index', 'quotations.index'] as $page) {
            $this->get(route($page))
                ->assertForbidden()
                ->assertSee("You don't have access to this page", false)
                ->assertSee('Go to Dashboard')
                ->assertSee('title="Projects"', false);
        }

        $this->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee($project->quotation->quote_number)
            ->assertDontSee(route('quotations.builder', ['id' => $project->quotation->id]), false)
            ->assertDontSee(route('leads.show', $project->lead), false);

        $this->actingAs($engineer)->get(route('dashboard'))
            ->assertSee('title="Lead Management"', false)
            ->assertSee('title="Quotations"', false);
    }

    public function test_login_skips_an_intended_page_the_user_cannot_open(): void
    {
        $accountant = User::where('role_name', 'accountant')->first();
        $estimation = User::where('role_name', 'estimation')->first();
        $accountant->update(['password' => 'Secret-pass-1']);
        $estimation->update(['password' => 'Secret-pass-1']);

        $this->get(route('leads.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $accountant->email, 'password' => 'Secret-pass-1'])
            ->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        $this->get(route('leads.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $estimation->email, 'password' => 'Secret-pass-1'])
            ->assertRedirect(route('leads.index'));
    }
}
