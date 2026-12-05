<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_mobile_client_can_login_and_receive_token(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ali.khan@richmount.ae',
            'password' => 'demo1234',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'token',
                'token_type',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'role_label',
                    'permissions',
                ],
            ]);

        $this->assertNotEmpty($response->json('token'));
    }

    public function test_mobile_client_can_access_profile_with_token(): void
    {
        $user = User::where('email', 'ali.khan@richmount.ae')->first();
        $token = $user->createToken('test-device')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/user/me');

        $response->assertStatus(200)
            ->assertJsonPath('user.email', 'ali.khan@richmount.ae')
            ->assertJsonPath('user.role', 'engineer');
    }

    public function test_engineer_can_access_all_web_modules_via_mobile_api(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $token = $engineer->createToken('flutter-test')->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($headers)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonStructure(['success', 'data' => ['kpis', 'pipeline', 'recent_leads']]);

        $this->withHeaders($headers)->getJson('/api/v1/leads')
            ->assertOk()
            ->assertJsonStructure(['success', 'kpis', 'data']);

        $this->withHeaders($headers)->getJson('/api/v1/quotations')
            ->assertOk()
            ->assertJsonStructure(['success', 'kpis', 'data']);

        $this->withHeaders($headers)->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonStructure(['success', 'kpis', 'data']);

        $this->withHeaders($headers)->getJson('/api/v1/expenses')
            ->assertOk()
            ->assertJsonStructure(['success', 'kpis', 'data']);

        $this->withHeaders($headers)->getJson('/api/v1/expenses/meta')
            ->assertOk()
            ->assertJsonStructure(['success', 'projects', 'vehicles', 'company_cards', 'transfer_recipients']);

        $this->withHeaders($headers)->getJson('/api/v1/expenses/ledger')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'ledger' => ['current_balance', 'total_credited', 'total_received', 'total_spent', 'history'],
            ]);

        $this->withHeaders($headers)->getJson('/api/v1/transfers')
            ->assertOk()
            ->assertJsonStructure(['success', 'data']);

        $this->withHeaders($headers)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonStructure(['success', 'unread_count', 'notifications']);

        $this->withHeaders($headers)->getJson('/api/v1/reports?type=profitability')
            ->assertOk()
            ->assertJsonStructure(['success', 'report_type', 'data']);

        $this->withHeaders($headers)->postJson('/api/v1/expenses/scan-receipt', [
            'ocr_text' => "PURELINE FIBERGLASS LLC\nTRN: 100495802900003\nLPO No. 696\nTotal AED 105.00",
        ])->assertOk()
            ->assertJsonPath('data.vendor_trn', '100495802900003')
            ->assertJsonPath('data.lpo_number', '696');
    }
}
