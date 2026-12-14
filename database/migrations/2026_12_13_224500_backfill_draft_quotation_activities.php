<?php

use App\Models\LeadActivity;
use App\Models\Quotation;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Quotation::with('preparedBy')
            ->where('status', 'draft')
            ->chunkById(100, function ($quotations) {
                foreach ($quotations as $quote) {
                    $alreadyLogged = LeadActivity::where('lead_id', $quote->lead_id)
                        ->where('text', 'like', "%{$quote->quote_number}%")
                        ->exists();

                    if ($alreadyLogged) {
                        continue;
                    }

                    $authorName = $quote->preparedBy?->name ?? 'System';
                    $activity = LeadActivity::create([
                        'lead_id' => $quote->lead_id,
                        'user_id' => $quote->prepared_by_id,
                        'kind' => 'quote',
                        'text' => "Quotation {$quote->quote_number} created as draft by {$authorName}",
                        'metadata' => ['quotation_id' => $quote->id],
                    ]);

                    if ($quote->created_at) {
                        $activity->timestamps = false;
                        $activity->update([
                            'created_at' => $quote->created_at,
                            'updated_at' => $quote->updated_at ?? $quote->created_at,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Non-destructive backfill migration.
    }
};
