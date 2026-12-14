<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_search_finds_project_by_number_and_links_to_it(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());
        $project = Project::firstOrFail();

        $response = $this->getJson(route('search', ['q' => $project->project_number]));

        $response->assertOk();
        $projects = collect($response->json('groups'))->firstWhere('label', 'Projects');
        $this->assertNotNull($projects);
        $this->assertContains(route('projects.show', $project), array_column($projects['items'], 'url'));
    }

    public function test_search_finds_lead_by_company_name(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());
        $lead = Lead::firstOrFail();

        $response = $this->getJson(route('search', ['q' => $lead->company_name]));

        $leads = collect($response->json('groups'))->firstWhere('label', 'Leads');
        $this->assertNotNull($leads);
        $this->assertContains(route('leads.show', $lead), array_column($leads['items'], 'url'));
    }

    public function test_search_needs_at_least_two_characters(): void
    {
        $this->actingAs(User::where('role_name', 'super_admin')->firstOrFail());

        $this->getJson(route('search', ['q' => 'a']))->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_search_hides_records_the_user_cannot_access(): void
    {
        $accountant = User::where('role_name', 'accountant')->firstOrFail();
        $this->actingAs($accountant);
        $lead = Lead::firstOrFail();

        $response = $this->getJson(route('search', ['q' => $lead->lead_number]));

        $this->assertNull(collect($response->json('groups'))->firstWhere('label', 'Leads'));
    }

    public function test_engineer_only_finds_their_own_expenses(): void
    {
        $engineer = User::where('role_name', 'engineer')->firstOrFail();
        $this->actingAs($engineer);
        $othersExpense = Expense::where('user_id', '!=', $engineer->id)->firstOrFail();

        $response = $this->getJson(route('search', ['q' => $othersExpense->expense_number]));

        $expenses = collect($response->json('groups'))->firstWhere('label', 'Expenses');
        $this->assertNotContains($othersExpense->expense_number, collect($expenses['items'] ?? [])->pluck('title')->map(fn ($t) => strtok($t, ' '))->all());
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson(route('search', ['q' => 'test']))->assertUnauthorized();
    }

    public function test_topbar_global_search_uses_relative_same_origin_url(): void
    {
        $user = User::where('role_name', 'estimation')->firstOrFail();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('const searchUrl = "\/search";', false)
            ->assertDontSee('const searchUrl = "http', false);
    }
}
