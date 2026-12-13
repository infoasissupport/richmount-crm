<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadCommentTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->engineer = User::where('email', 'ali.khan@richmount.ae')->first();
        $this->lead = Lead::where('assigned_engineer_id', $this->engineer->id)->where('stage', 'draft')->first();
    }

    public function test_assigned_engineer_adds_a_comment_that_everyone_who_opens_the_lead_sees(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('leads.comments.store', $this->lead), ['body' => 'Client wants the ceiling work first.'])
            ->assertRedirect(route('leads.show', $this->lead).'#leadComments');

        $this->assertDatabaseHas('lead_comments', [
            'lead_id' => $this->lead->id,
            'user_id' => $this->engineer->id,
            'body' => 'Client wants the ceiling work first.',
        ]);

        $estimator = User::where('role_name', 'estimation')->first();
        $superAdmin = User::where('role_name', 'super_admin')->first();

        foreach ([$this->engineer, $estimator, $superAdmin] as $viewer) {
            $this->actingAs($viewer)->get(route('leads.show', $this->lead))
                ->assertOk()
                ->assertSeeInOrder(['Engineer Notes &amp; Comments (1)', $this->engineer->name, 'Client wants the ceiling work first.'], false);
        }
    }

    public function test_only_the_engineer_sees_the_comment_box(): void
    {
        $this->actingAs($this->engineer)->get(route('leads.show', $this->lead))
            ->assertSee(route('leads.comments.store', $this->lead), false);

        $estimator = User::where('role_name', 'estimation')->first();
        $this->actingAs($estimator)->get(route('leads.show', $this->lead))
            ->assertOk()
            ->assertDontSee(route('leads.comments.store', $this->lead), false);
    }

    public function test_comment_policy_allows_only_the_engineer_who_can_open_the_lead(): void
    {
        $otherEngineer = User::where('role_name', 'engineer')->whereKeyNot($this->engineer->id)->first();

        $this->assertTrue($this->engineer->can('comment', $this->lead));
        $this->assertFalse($otherEngineer->can('comment', $this->lead));
        $this->assertFalse(User::where('role_name', 'estimation')->first()->can('comment', $this->lead));
        $this->assertFalse(User::where('role_name', 'super_admin')->first()->can('comment', $this->lead));
        $this->assertFalse(User::where('role_name', 'accountant')->first()->can('comment', $this->lead));
    }

    public function test_estimator_cannot_post_a_comment(): void
    {
        $estimator = User::where('role_name', 'estimation')->first();

        $this->actingAs($estimator)
            ->post(route('leads.comments.store', $this->lead), ['body' => 'Not allowed'])
            ->assertForbidden();

        $this->assertDatabaseCount('lead_comments', 0);
    }

    public function test_guest_is_sent_to_sign_in(): void
    {
        $this->post(route('leads.comments.store', $this->lead), ['body' => 'Hello'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('lead_comments', 0);
    }

    public function test_comment_text_is_required(): void
    {
        $this->actingAs($this->engineer)
            ->post(route('leads.comments.store', $this->lead), ['body' => ''])
            ->assertSessionHasErrors(['body' => 'The comment field is required.']);

        $this->assertDatabaseCount('lead_comments', 0);
    }

    public function test_comment_html_is_escaped(): void
    {
        LeadComment::factory()->for($this->lead)->create([
            'user_id' => $this->engineer->id,
            'body' => '<script>alert(1)</script>',
        ]);

        $this->actingAs($this->engineer)->get(route('leads.show', $this->lead))
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
