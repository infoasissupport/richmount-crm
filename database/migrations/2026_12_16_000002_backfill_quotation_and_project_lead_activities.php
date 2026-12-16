<?php

use App\Models\LeadActivity;
use App\Models\Project;
use App\Models\Quotation;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Quotation::with(['preparedBy', 'histories.user'])
            ->whereNotNull('lead_id')
            ->chunkById(100, function ($quotations) {
                foreach ($quotations as $quote) {
                    $authorName = $quote->preparedBy?->name ?? 'System';

                    $hasCreatedEntry = LeadActivity::where('lead_id', $quote->lead_id)
                        ->where('text', 'like', "%{$quote->quote_number}%")
                        ->where(function ($q) {
                            $q->where('text', 'like', '%created as draft%')
                                ->orWhere('text', 'like', '%cloned%');
                        })
                        ->exists();

                    if (! $hasCreatedEntry) {
                        $this->insertActivity(
                            $quote->lead_id,
                            $quote->prepared_by_id,
                            'quote',
                            "Quotation {$quote->quote_number} created as draft by {$authorName}",
                            ['quotation_id' => $quote->id],
                            $quote->created_at
                        );
                    }

                    foreach ($quote->histories->sortBy('id') as $history) {
                        if (! in_array($history->action, ['submitted', 'approved', 'rejected', 'sent', 'awarded', 'reopened'], true)) {
                            continue;
                        }

                        $actorName = $history->user?->name ?? 'System';
                        $text = $this->formatHistoryText($quote, $history->action, (string) $history->text, $actorName);

                        $exists = LeadActivity::where('lead_id', $quote->lead_id)
                            ->where('text', $text)
                            ->exists();

                        // Also avoid duplicating older rejection rows logged before metadata/history backfill
                        if (! $exists && $history->action === 'rejected') {
                            $exists = LeadActivity::where('lead_id', $quote->lead_id)
                                ->where('kind', 'status')
                                ->where('text', 'like', "Quotation {$quote->quote_number} rejected:%")
                                ->exists();
                        }

                        if ($exists) {
                            continue;
                        }

                        $this->insertActivity(
                            $quote->lead_id,
                            $history->user_id,
                            'status',
                            $text,
                            ['quotation_id' => $quote->id, 'history_id' => $history->id],
                            $history->created_at
                        );
                    }
                }
            });

        Project::with(['createdBy', 'quotation'])
            ->whereNotNull('lead_id')
            ->chunkById(100, function ($projects) {
                foreach ($projects as $project) {
                    $exists = LeadActivity::where('lead_id', $project->lead_id)
                        ->where('kind', 'project')
                        ->where('text', 'like', "%{$project->project_number}%")
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $actorName = $project->createdBy?->name ?? 'System';
                    $text = $project->quotation
                        ? "Project {$project->project_number} created from awarded quotation {$project->quotation->quote_number}"
                        : "Project {$project->project_number} created by {$actorName}";

                    $this->insertActivity(
                        $project->lead_id,
                        $project->created_by_id,
                        'project',
                        $text,
                        array_filter([
                            'quotation_id' => $project->quotation_id,
                            'project_id' => $project->id,
                        ]),
                        $project->created_at
                    );
                }
            });
    }

    public function down(): void
    {
        // Non-destructive backfill migration.
    }

    private function formatHistoryText(Quotation $quote, string $action, string $rawText, string $actorName): string
    {
        return match ($action) {
            'submitted' => "Quotation {$quote->quote_number} submitted for approval by {$actorName}",
            'approved' => "Quotation {$quote->quote_number} approved by {$actorName}",
            'sent' => str_contains($rawText, $quote->quote_number)
                ? $rawText
                : "Quotation {$quote->quote_number} sent by {$actorName}",
            'awarded' => "Quotation {$quote->quote_number} marked as Awarded (AED ".number_format((float) $quote->grand_total, 2).')',
            'rejected', 'reopened' => str_contains($rawText, $quote->quote_number)
                ? $rawText
                : (preg_replace('/^Quotation\b/', "Quotation {$quote->quote_number}", $rawText) ?: "Quotation {$quote->quote_number}: {$rawText}"),
            default => $rawText,
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function insertActivity(
        int $leadId,
        ?int $userId,
        string $kind,
        string $text,
        array $metadata,
        mixed $timestamp
    ): void {
        $activity = LeadActivity::create([
            'lead_id' => $leadId,
            'user_id' => $userId,
            'kind' => $kind,
            'text' => $text,
            'metadata' => $metadata,
        ]);

        if ($timestamp) {
            $activity->timestamps = false;
            $activity->update([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }
};
