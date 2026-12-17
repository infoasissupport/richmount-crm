<?php

namespace Tests\Feature;

use App\Models\LeadActivity;
use App\Models\Quotation;
use App\Models\QuotationHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadTimelineBackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_command_adds_sent_and_awarded_entries_missing_from_the_lead_timeline_once(): void
    {
        $user = User::where('role_name', 'estimation')->firstOrFail();
        $quote = Quotation::firstOrFail();
        // as on a server still running the older code: the steps are in the quotation history only
        LeadActivity::where('lead_id', $quote->lead_id)->delete();
        QuotationHistory::create(['quotation_id' => $quote->id, 'user_id' => $user->id, 'action' => 'sent', 'text' => "Quotation {$quote->quote_number} sent to client@example.com via Gmail"]);
        QuotationHistory::create(['quotation_id' => $quote->id, 'user_id' => $user->id, 'action' => 'awarded', 'text' => 'Quotation marked as Awarded']);

        $this->artisan('leads:backfill-timeline')->assertSuccessful();

        $timeline = LeadActivity::where('lead_id', $quote->lead_id)->pluck('text');
        $this->assertContains("Quotation {$quote->quote_number} sent to client@example.com via Gmail", $timeline);
        $this->assertTrue($timeline->contains(fn (string $text) => str_starts_with($text, "Quotation {$quote->quote_number} marked as Awarded")));

        // running it again adds nothing
        $count = LeadActivity::count();
        $this->artisan('leads:backfill-timeline')->assertSuccessful();
        $this->assertSame($count, LeadActivity::count());
    }
}
