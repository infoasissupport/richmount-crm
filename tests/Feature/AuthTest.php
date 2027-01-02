<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_guest_can_view_login_page(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('Sign in');
        $response->assertSeeText('RICH MOUNT');
    }

    public function test_user_can_login_with_correct_credentials(): void
    {
        $response = $this->post('/login', [
            'email' => 'john.doe@richmount.ae',
            'password' => 'demo1234',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_user_cannot_login_with_invalid_credentials(): void
    {
        $response = $this->post('/login', [
            'email' => 'john.doe@richmount.ae',
            'password' => 'wrongpassword',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_only_super_admin_can_switch_profiles_and_see_switcher(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $estimation = User::where('role_name', 'estimation')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $accountant = User::where('role_name', 'accountant')->firstOrFail();

        // Super Admin sees the switcher on Profile, Settings, and Users, and can switch
        $this->actingAs($admin)->get('/profile')
            ->assertOk()
            ->assertSee('Switch Demo Role')
            ->assertSee('id="userSwitch"', false);

        $this->actingAs($admin)->get('/settings')
            ->assertOk()
            ->assertSee('id="switchRoleForm"', false);

        $this->actingAs($admin)->get('/users')
            ->assertOk()
            ->assertSee('title="Switch to this user"', false);

        foreach ([$estimation, $engineer, $accountant] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/profile')
                ->assertOk()
                ->assertSee('pf-grid is-single', false)
                ->assertDontSee('Switch Demo Role')
                ->assertDontSee('id="userSwitch"', false);

            $this->actingAs($nonAdmin)->post('/switch-user', [
                'user_id' => $admin->id,
            ])->assertForbidden();

            $this->actingAs($nonAdmin)->post('/switch-back-admin')->assertForbidden();

            $this->assertSame($nonAdmin->id, auth()->id());
        }

        // Super Admin switches to Estimation user -> sees Return to Admin controls, can switch back
        $this->actingAs($admin)->post('/switch-user', [
            'user_id' => $estimation->id,
        ])->assertRedirect();

        $this->assertEquals($estimation->id, auth()->id());
        $this->assertSame($admin->id, session('impersonator_super_admin_id'));

        $this->get('/profile')
            ->assertOk()
            ->assertSee('id="topbarReturnAdminBtn"', false)
            ->assertSee('id="returnAdminCard"', false)
            ->assertDontSee('id="userSwitch"', false);

        // Returning back restores Super Admin and clears the session marker
        $this->post('/switch-back-admin')->assertRedirect();
        $this->assertSame($admin->id, auth()->id());
        $this->assertNull(session('impersonator_super_admin_id'));

        $this->get('/profile')
            ->assertOk()
            ->assertDontSee('id="topbarReturnAdminBtn"', false)
            ->assertDontSee('id="returnAdminCard"', false)
            ->assertSee('id="userSwitch"', false);

        // Custom user types (e.g. Site Manager) also appear in Switch Demo Role
        \Spatie\Permission\Models\Role::create(['name' => 'site_manager', 'guard_name' => 'web']);
        $siteManager = User::factory()->create([
            'name' => 'Sneha',
            'email' => 'sneha@richmount.ae',
            'role_name' => 'site_manager',
            'is_active' => true,
        ]);
        $siteManager->assignRole('site_manager');

        $this->actingAs($admin)->get('/profile')
            ->assertOk()
            ->assertSee('Sneha')
            ->assertSee('sneha@richmount.ae');

        $this->actingAs($admin)->post('/switch-user', ['user_id' => $siteManager->id])
            ->assertRedirect();
        $this->assertSame($siteManager->id, auth()->id());
    }

    public function test_authenticated_user_can_logout(): void
    {
        $john = User::where('email', 'john.doe@richmount.ae')->first();
        $this->actingAs($john);

        $response = $this->post('/logout');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_hides_super_admin_signup_when_super_admin_exists(): void
    {
        $response = $this->get('/login');
        $response->assertOk();
        $response->assertDontSee('Sign up as Super Admin');

        $this->get('/register')->assertRedirect('/login');

        $this->post('/register', [
            'name' => 'Another Admin',
            'email' => 'another.admin@richmount.ae',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertRedirect('/login');

        $this->assertDatabaseMissing('users', ['email' => 'another.admin@richmount.ae']);
        $this->assertGuest();
    }

    public function test_guest_can_view_registration_page_when_no_super_admin_exists(): void
    {
        User::where('role_name', 'super_admin')->forceDelete();

        $this->get('/login')->assertOk()->assertSee('Sign up as Super Admin');

        $response = $this->get('/register');
        $response->assertStatus(200);
        $response->assertSee('Sign up');
        $response->assertSee('Super Admin');
        $response->assertSee('Create Super Admin Account');
        $response->assertSee('css/style.css?v=');
    }

    public function test_guest_can_register_initial_super_admin_when_none_exists(): void
    {
        User::where('role_name', 'super_admin')->forceDelete();

        $response = $this->post('/register', [
            'name' => 'Sara Al Nuaimi',
            'email' => 'sara@richmount.ae',
            'phone' => '+971 50 999 8877',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role_name' => 'engineer', // Even if submitted, role is locked to super_admin
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::where('email', 'sara@richmount.ae')->first();
        $this->assertNotNull($user);
        $this->assertEquals('super_admin', $user->role_name);
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertTrue($user->all_branches);
    }

    public function test_registration_requires_valid_data(): void
    {
        User::where('role_name', 'super_admin')->forceDelete();

        $response = $this->post('/register', [
            'name' => '',
            'email' => 'invalid-email',
            'password' => '123',
            'password_confirmation' => '456',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'password']);
        $this->assertGuest();
    }

    public function test_super_admin_can_lock_and_unlock_user_and_block_access_with_locked_message(): void
    {
        $admin = User::where('role_name', 'super_admin')->firstOrFail();
        $engineer = User::where('role_name', 'engineer')->firstOrFail();

        // Issue a Sanctum token before locking to verify active API sessions are revoked too
        $token = $engineer->createToken('test-device')->plainTextToken;

        // Non-admin cannot lock accounts
        $this->actingAs($engineer)
            ->post(route('users.toggle-lock', $admin))
            ->assertForbidden();

        // Super Admin cannot lock themselves
        $this->actingAs($admin)
            ->post(route('users.toggle-lock', $admin))
            ->assertRedirect();
        $this->assertTrue((bool) $admin->fresh()->is_active);

        // Super Admin sees lock button on /users and locks engineer
        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee(route('users.toggle-lock', $engineer), false);

        $this->actingAs($admin)
            ->post(route('users.toggle-lock', $engineer))
            ->assertRedirect(route('users.index'));

        $this->assertFalse((bool) $engineer->fresh()->is_active);
        $this->assertSame(0, $engineer->tokens()->count());

        // Users table displays Locked pill for locked account
        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Locked');

        // Web login shows locked message
        auth()->logout();
        $this->post('/login', [
            'email' => $engineer->email,
            'password' => 'demo1234',
        ])->assertSessionHasErrors([
            'email' => 'Your account is locked. Please contact Super Admin.',
        ]);
        $this->assertGuest();

        // Existing web session for a locked user is signed out and shown locked message
        $this->actingAs($engineer->fresh())
            ->get('/')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Your account is locked. Please contact Super Admin.',
            ]);
        $this->assertGuest();

        // Mobile API login shows locked message
        $this->postJson('/api/v1/auth/login', [
            'email' => $engineer->email,
            'password' => 'demo1234',
        ])->assertStatus(403)
            ->assertJsonPath('account_locked', true)
            ->assertJsonPath('message', 'Your account is locked. Please contact Super Admin.');

        // Old bearer token is unauthorized (revoked) and even actingAs sanctum hits EnsureUserIsActive
        $this->withToken($token)->getJson('/api/v1/user/me')->assertUnauthorized();
        $this->actingAs($engineer->fresh(), 'sanctum')
            ->getJson('/api/v1/user/me')
            ->assertStatus(403)
            ->assertJsonPath('account_locked', true)
            ->assertJsonPath('message', 'Your account is locked. Please contact Super Admin.');

        // Super Admin unlocks engineer -> web & mobile login work again
        auth()->shouldUse('web');
        $this->actingAs($admin)
            ->post(route('users.toggle-lock', $engineer))
            ->assertRedirect(route('users.index'));
        $this->assertTrue((bool) $engineer->fresh()->is_active);

        $this->post('/logout');
        $this->post('/login', [
            'email' => $engineer->email,
            'password' => 'demo1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($engineer, 'web');

        $this->postJson('/api/v1/auth/login', [
            'email' => $engineer->email,
            'password' => 'demo1234',
        ])->assertOk()
            ->assertJsonPath('success', true);
    }
}
