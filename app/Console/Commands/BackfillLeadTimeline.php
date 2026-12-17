<?php

namespace App\Console\Commands;

use App\Models\LeadActivity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leads:backfill-timeline')]
#[Description('Add missing quotation (submitted, approved, sent, awarded…) and project entries to lead Activity Timelines from the saved quotation history. Safe to run again: existing entries are skipped.')]
class BackfillLeadTimeline extends Command
{
    /**
     * Runs the same backfill as the 2026_12_16_000002 migration, which only ever runs once; this covers quotations
     * sent or awarded on a server that was still on the older code after that migration ran.
     */
    public function handle(): int
    {
        $before = LeadActivity::count();

        $backfill = require database_path('migrations/2026_12_16_000002_backfill_quotation_and_project_lead_activities.php');
        $backfill->up();

        $this->components->info('Added '.(LeadActivity::count() - $before).' missing timeline entries.');

        return self::SUCCESS;
    }
}
