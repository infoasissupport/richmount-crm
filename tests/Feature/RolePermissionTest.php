<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
        $branchCount = \App\Models\Branch::count();
        User::query()->update(['cash_balance' => 250]);

        $this->artisan('app:clear-dummy-data')->assertSuccessful();

        $this->assertSame($userCount, User::count());
        $this->assertSame($roleCount, Role::count());
        $this->assertSame($branchCount, \App\Models\Branch::count());
        $this->assertSame(0, \App\Models\Lead::count());
        $this->assertSame(0, \App\Models\Quotation::count());
        $this->assertSame(0, \App\Models\Project::count());
        $this->assertSame(0, \App\Models\Expense::count());
        $this->assertSame(0, \App\Models\Transfer::count());
        $this->assertSame(0.0, (float) User::firstOrFail()->cash_balance);
        $this->assertTrue(User::where('role_name', 'super_admin')->firstOrFail()->hasRole('super_admin'));
    }
}
