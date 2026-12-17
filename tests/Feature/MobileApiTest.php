<?php

namespace Tests\Feature;

use App\Models\Lead;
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

    public function test_mobile_quotation_builder_meta_full_create_preview_and_poc_endpoints(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $lead = Lead::accessibleBy($engineer)->whereDoesntHave('quotations')->first()
            ?? Lead::create([
                'lead_number' => 'LD-2026-9805',
                'lead_date' => now()->toDateString(),
                'company_name' => 'Mobile Quote Fresh LLC',
                'subject' => 'Mobile Quotation Scope',
                'branch_id' => $engineer->branch_id,
                'assigned_engineer_id' => $engineer->id,
                'created_by_id' => $engineer->id,
                'stage' => 'new',
                'status' => 'New',
            ]);
        $token = $engineer->createToken('flutter-test')->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->withHeaders($headers)
            ->getJson('/api/v1/quotations/builder-meta?lead_id=' . $lead->id)
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'types',
                'units',
                'validity_options',
                'output_modes',
                'section_presets',
                'catalog',
                'standard_scopes',
                'default_terms',
                'default_payment_terms',
                'terms_catalog',
                'payment_terms_catalog',
                'engineers',
                'templates',
                'contacts',
                'defaults',
            ]);

        $contactRes = $this->withHeaders($headers)->postJson('/api/v1/quotation-contacts', [
            'name' => 'Mobile Test Engineer',
            'position' => 'Senior Engineer',
            'phone' => '+971501234567',
        ])->assertCreated();
        $contactId = $contactRes->json('contact.id');

        $tplRes = $this->withHeaders($headers)->postJson('/api/v1/quotation-templates', [
            'kind' => 'terms',
            'name' => 'Mobile Standard Terms',
            'body' => '1. Mobile test clause.',
        ])->assertCreated();
        $tplId = $tplRes->json('template.id');

        $payload = [
            'lead_id' => $lead->id,
            'quote_date' => now()->toDateString(),
            'validity_days' => 45,
            'output_type' => 'tax',
            'quote_type' => 'section',
            'client_company' => 'Client Co LLC',
            'client_address' => 'Dubai, UAE',
            'pr_number' => 'PR-101',
            'site_visited_by' => $engineer->name,
            'project_title' => 'Fit-Out Renovation',
            'discount_type' => 'pct',
            'discount_value' => 10,
            'vat_rate' => 0.05,
            'technical_description' => 'Full execution scope',
            'terms_conditions' => '1. Valid 45 days',
            'payment_terms' => '50% Advance',
            'internal_notes' => 'Internal margin check',
            'poc_name' => 'Mobile Test Engineer',
            'poc_position' => 'Senior Engineer',
            'poc_phone' => '+971501234567',
            'items' => [
                ['type' => 'section', 'description' => 'PRELIMINARIES'],
                ['type' => 'item', 'pricing' => 'priced', 'description' => '<b>Site mobilization</b>', 'quantity' => 2, 'unit' => 'Nos', 'unit_price' => 500],
                ['type' => 'subdesc', 'description' => 'Includes barricading'],
                ['type' => 'item', 'pricing' => 'included', 'hide_pricing' => true, 'description' => 'Safety signage', 'quantity' => 1, 'unit' => 'Lsm', 'unit_price' => 0],
                ['type' => 'note', 'description' => 'Client to provide water access'],
            ],
        ];

        $this->withHeaders($headers)
            ->post('/api/v1/quotations/preview-pdf', $payload)
            ->assertOk();

        $createRes = $this->withHeaders($headers)
            ->postJson('/api/v1/quotations', $payload)
            ->assertCreated()
            ->assertJsonPath('quotation.quote_type', 'section')
            ->assertJsonPath('quotation.output_type', 'tax')
            ->assertJsonPath('quotation.client_company', 'Client Co LLC')
            ->assertJsonPath('quotation.subtotal', '1000.00')
            ->assertJsonPath('quotation.discount_amount', '100.00')
            ->assertJsonPath('quotation.vat_amount', '45.00')
            ->assertJsonPath('quotation.grand_total', '945.00');

        $this->assertCount(5, $createRes->json('quotation.line_items'));

        $this->withHeaders($headers)->deleteJson('/api/v1/quotation-contacts/' . $contactId)->assertOk();
        $this->withHeaders($headers)->deleteJson('/api/v1/quotation-templates/' . $tplId)->assertOk();
    }
}
