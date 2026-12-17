<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_audit_log_is_paginated_on_its_own_page_parameter(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        AuditLog::query()->delete();
        foreach (range(1, 20) as $i) {
            AuditLog::create(['user_id' => $admin->id, 'action' => 'login', 'description' => "Audit entry {$i}"]);
        }

        $this->get('/users')
            ->assertOk()
            ->assertViewHas('auditLogs', fn ($logs) => $logs->count() === 15 && $logs->total() === 20)
            ->assertSee('audit_page=2', false);

        $this->get('/users?audit_page=2')
            ->assertOk()
            ->assertViewHas('auditLogs', fn ($logs) => $logs->count() === 5 && $logs->currentPage() === 2)
            ->assertViewHas('users', fn ($users) => $users->currentPage() === 1);
    }

    public function test_audit_log_filters_by_search_action_and_period(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        AuditLog::query()->delete();
        AuditLog::create(['user_id' => $admin->id, 'action' => 'login', 'description' => 'Signed in today']);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'deleted', 'description' => 'Deleted user Old Staff']);
        $oldEntry = AuditLog::create(['user_id' => $admin->id, 'action' => 'login', 'description' => 'Signed in long ago']);
        $oldEntry->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->get('/users?audit_search=Old+Staff')
            ->assertOk()
            ->assertViewHas('auditLogs', fn ($logs) => $logs->pluck('description')->all() === ['Deleted user Old Staff']);

        $this->get('/users?audit_action=login')
            ->assertViewHas('auditLogs', fn ($logs) => $logs->total() === 2);

        $this->get('/users?audit_action=login&audit_period=30')
            ->assertViewHas('auditLogs', fn ($logs) => $logs->pluck('description')->all() === ['Signed in today'])
            ->assertViewHas('auditActions', fn ($actions) => $actions->all() === ['deleted', 'login']);
    }

    public function test_super_admin_can_view_users_list(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->get('/users');
        $response->assertStatus(200);
        $response->assertSee('Users &amp; Roles', false);
        $response->assertSee('Aisha Rahman');
    }

    public function test_super_admin_can_create_user(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $branch = Branch::first();
        $this->actingAs($admin);

        $response = $this->post('/users', [
            'name' => 'Kareem Mostafa',
            'email' => 'kareem@richmount.ae',
            'password' => 'secret123',
            'role_name' => 'engineer',
            'branch_id' => $branch->id,
            'phone' => '+971 50 123 9988',
        ]);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', ['email' => 'kareem@richmount.ae']);

        $user = User::where('email', 'kareem@richmount.ae')->first();
        $this->assertTrue($user->hasRole('engineer'));
    }

    public function test_engineer_cannot_create_user(): void
    {
        $engineer = User::where('email', 'ali.khan@richmount.ae')->first();
        $this->actingAs($engineer);

        $response = $this->post('/users', [
            'name' => 'Unauthorized User',
            'email' => 'unauth@richmount.ae',
            'password' => 'secret123',
            'role_name' => 'engineer',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('users', ['email' => 'unauth@richmount.ae']);
    }

    public function test_super_admin_can_update_user(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $ali = User::where('email', 'ali.khan@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->put("/users/{$ali->id}", [
            'name' => 'Ali Khan Updated',
            'email' => 'ali.khan@richmount.ae',
            'role_name' => 'engineer',
            'phone' => '+971 50 999 8877',
        ]);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', [
            'id' => $ali->id,
            'name' => 'Ali Khan Updated',
            'phone' => '+971 50 999 8877',
        ]);
    }

    public function test_super_admin_can_delete_user(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->first();
        $ramesh = User::where('email', 'ramesh.nair@richmount.ae')->first();
        $this->actingAs($admin);

        $response = $this->delete("/users/{$ramesh->id}");
        $response->assertRedirect('/users');

        $this->assertSoftDeleted('users', ['id' => $ramesh->id]);
    }

    public function test_cannot_create_or_promote_second_super_admin(): void
    {
        $admin = User::where('email', 'john.doe@richmount.ae')->firstOrFail();
        $ali = User::where('email', 'ali.khan@richmount.ae')->firstOrFail();
        $this->actingAs($admin);

        $this->post('/users', [
            'name' => 'Second Admin',
            'email' => 'second.admin@richmount.ae',
            'password' => 'secret123',
            'role_name' => 'super_admin',
        ])->assertSessionHasErrors('role_name');

        $this->assertDatabaseMissing('users', ['email' => 'second.admin@richmount.ae']);

        $this->put("/users/{$ali->id}", [
            'name' => $ali->name,
            'email' => $ali->email,
            'role_name' => 'super_admin',
        ])->assertSessionHasErrors('role_name');

        $this->assertEquals('engineer', $ali->fresh()->role_name);

        // Existing Super Admin can still update their own account
        $this->put("/users/{$admin->id}", [
            'name' => 'John Doe',
            'email' => $admin->email,
            'role_name' => 'super_admin',
        ])->assertSessionHasNoErrors();
    }
}
