<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Models\QuotationHistory;
use App\Models\QuotationLineItem;
use App\Models\User;
use App\Notifications\QuotationApprovedNotification;
use App\Notifications\QuotationRejectedNotification;
use App\Notifications\QuotationSubmittedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class QuotationService
{
    /**
     * Quotation fields the builder sends besides items and totals: type, client / quote details printed on
     * the PDF, payment terms and point of contact. A new quotation takes Quotation::defaultsForLead() for
     * any of them the request leaves out.
     *
     * @var list<string>
     */
    public const HEADER_FIELDS = [
        'quote_type', 'client_company', 'client_address', 'pr_number', 'site_visited_by', 'project_title',
        'payment_terms', 'poc_name', 'poc_position', 'poc_phone',
    ];

    /**
     * Create a new draft quotation for a lead.
     */
    public function createDraft(Lead $lead, array $data, User $author): Quotation
    {
        return DB::transaction(function () use ($lead, $data, $author) {
            $defaults = Quotation::defaultsForLead($lead);
            $headerFields = [];
            foreach (self::HEADER_FIELDS as $field) {
                $headerFields[$field] = array_key_exists($field, $data) ? $data[$field] : $defaults[$field];
            }

            $quote = Quotation::create([
                'quote_number' => null,
                'lead_id' => $lead->id,
                'branch_id' => $lead->branch_id,
                'prepared_by_id' => $author->id,
                'quote_date' => $data['quote_date'] ?? now()->toDateString(),
                'validity_days' => $data['validity_days'] ?? 30,
                'output_type' => $data['output_type'] ?? 'tax',
                'status' => 'draft',
                'discount_type' => $data['discount_type'] ?? 'amt',
                'discount_value' => $data['discount_value'] ?? 0.00,
                'vat_rate' => $data['vat_rate'] ?? 0.05,
                'technical_description' => $data['technical_description'] ?? null,
                'terms_conditions' => $data['terms_conditions'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'auto_saved_at' => now(),
            ] + $headerFields);

            if (! empty($data['items']) && is_array($data['items'])) {
                $this->syncLineItems($quote, $data['items'], $author);
            }

            $quote->recalculateTotals();
            $this->syncAttachments($quote, $data);

            // Lead stage and status update
            $leadUpdates = [];
            if ($lead->stage === 'new') {
                $leadUpdates['stage'] = 'draft';
                $leadUpdates['stage_date'] = now();
            }
            if (in_array(strtolower((string) $lead->status), ['new', 'opened', 'draft'])) {
                $leadUpdates['status'] = 'Proposal';
            }
            if (! empty($leadUpdates)) {
                $lead->update($leadUpdates);
            }

            QuotationHistory::create([
                'quotation_id' => $quote->id,
                'user_id' => $author->id,
                'action' => 'created',
                'text' => 'Draft quotation created',
            ]);

            $lead->activities()->create([
                'user_id' => $author->id,
                'kind' => 'quote',
                'text' => "Draft quotation created by {$author->name}",
                'metadata' => ['quotation_id' => $quote->id],
            ]);

            AuditService::log('created', $quote, "Created draft quotation for {$lead->company_name}");

            return $quote;
        });
    }

    /**
     * Auto-save or update draft line items and totals.
     */
    public function autosaveDraft(Quotation $quotation, array $data, ?User $editor = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $data, $editor) {
            $beforeSnapshot = $editor ? $this->quotationEditSnapshot($quotation) : null;
            $beforeGrandTotal = (float) $quotation->grand_total;

            $headerFields = [];
            foreach (self::HEADER_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $headerFields[$field] = $data[$field];
                }
            }

            $quotation->update($headerFields + [
                'quote_date' => $data['quote_date'] ?? $quotation->quote_date,
                'validity_days' => $data['validity_days'] ?? $quotation->validity_days,
                'output_type' => $data['output_type'] ?? $quotation->output_type,
                'discount_type' => $data['discount_type'] ?? $quotation->discount_type,
                // an emptied discount box arrives as null: that means no discount, not "keep the old one"
                'discount_value' => array_key_exists('discount_value', $data) ? ($data['discount_value'] ?? 0) : $quotation->discount_value,
                'vat_rate' => $data['vat_rate'] ?? $quotation->vat_rate,
                'technical_description' => array_key_exists('technical_description', $data) ? $data['technical_description'] : $quotation->technical_description,
                'terms_conditions' => array_key_exists('terms_conditions', $data) ? $data['terms_conditions'] : $quotation->terms_conditions,
                'internal_notes' => array_key_exists('internal_notes', $data) ? $data['internal_notes'] : $quotation->internal_notes,
                'auto_saved_at' => now(),
            ]);

            if (isset($data['items']) && is_array($data['items'])) {
                $this->syncLineItems($quotation, $data['items'], $editor);
            }

            $quotation->recalculateTotals();
            $this->syncAttachments($quotation, $data);

            if ($editor && $beforeSnapshot !== null) {
                $quotation->unsetRelation('lineItems');
                $quotation->unsetRelation('attachments');
                $afterSnapshot = $this->quotationEditSnapshot($quotation->fresh(['lineItems', 'attachments']));
                $this->recordEditHistoryIfChanged($quotation, $editor, $beforeSnapshot, $afterSnapshot, $beforeGrandTotal);
            }

            return $quotation;
        });
    }

    /**
     * Make the quotation's attachments match the builder's Attachments card (only when the card sent its list,
     * so other callers never wipe them). Matched by file path, so repeated autosaves don't duplicate rows;
     * only files the attachment upload stored are accepted, and removed ones are deleted from disk.
     */
    protected function syncAttachments(Quotation $quotation, array $data): void
    {
        if (empty($data['attachments_sync'])) {
            return;
        }

        $wanted = collect($data['attachments'] ?? [])
            ->filter(fn ($a) => is_array($a) && QuotationAttachment::isUploadPath($a['path'] ?? null)
                && Storage::disk('public')->exists($a['path']))
            ->unique('path')
            ->keyBy('path');

        foreach ($quotation->attachments()->get() as $existing) {
            if (! $wanted->has($existing->file_path)) {
                Storage::disk('public')->delete($existing->file_path);
                $existing->delete();
            }
        }

        $have = $quotation->attachments()->pluck('file_path')->all();
        foreach ($wanted->except($have) as $path => $a) {
            $quotation->attachments()->create([
                'file_name' => trim((string) ($a['name'] ?? '')) ?: basename($path),
                'file_path' => $path,
                'file_size' => Storage::disk('public')->size($path),
            ]);
        }
    }

    /**
     * Replace the quotation's line items with the builder's rows (see lineItemRows()).
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    protected function syncLineItems(Quotation $quotation, array $items, ?User $editor): void
    {
        $rows = $this->lineItemRows($items, $editor, $quotation);

        $quotation->lineItems()->delete();
        foreach ($rows as $row) {
            $quotation->lineItems()->create($row);
        }
    }

    /**
     * The builder's rows as line item attributes, in order, without saving them:
     *  - section: heading title only;  subdesc / note: description only (no pricing);
     *  - item: qty × rate, or "included" / "excluded" with no amount, or an amount typed by an approver.
     * Blank rows are dropped. A typed amount is kept only when $editor may approve quotations, or when it is
     * one an approver already set on $existing (same qty, rate and amount), so other editors can't change it.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function lineItemRows(array $items, ?User $editor, ?Quotation $existing = null): array
    {
        $canOverride = $editor?->can('quotes.approve') ?? false;
        $approvedAmounts = $existing
            ? $existing->lineItems()->where('manual_amount', true)->get()
                ->map(fn (QuotationLineItem $line) => $this->amountKey((float) $line->quantity, (float) $line->unit_price, (float) $line->total_amount))
                ->all()
            : [];

        ksort($items);
        $rows = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $type = in_array($item['type'] ?? 'item', ['section', 'subdesc', 'note'], true) ? $item['type'] : 'item';
            $description = trim((string) ($item['description'] ?? ''));
            $blank = trim(strip_tags($description)) === '';
            $base = ['sort_order' => count($rows) + 1, 'type' => $type, 'pricing' => 'priced', 'hide_pricing' => false,
                'quantity' => 0, 'unit' => '', 'unit_price' => 0, 'total_amount' => 0, 'manual_amount' => false];

            if ($type === 'section') {
                $title = trim(strip_tags($description));
                if ($title !== '') {
                    $rows[] = ['description' => mb_substr($title, 0, 200)] + $base;
                }

                continue;
            }

            if ($type === 'subdesc' || $type === 'note') {
                if (! $blank) {
                    $rows[] = ['description' => mb_substr($description, 0, 5000)] + $base;
                }

                continue;
            }

            $pricing = $item['pricing'] ?? 'priced';
            if (! in_array($pricing, QuotationLineItem::PRICING, true)) {
                $pricing = 'priced';
            }
            // an emptied Qty box means 0 (as the builder shows it); a row sent without a quantity at all still counts 1
            $qty = array_key_exists('quantity', $item) ? (float) $item['quantity'] : 1.0;
            $price = $pricing === 'priced' ? (float) ($item['unit_price'] ?? 0) : 0.0;
            if ($blank && $price == 0.0 && $pricing === 'priced') {
                continue;
            }

            $amount = round($qty * $price, 2);
            $manual = false;
            if ($pricing === 'priced' && ! empty($item['manual_amount']) && isset($item['amount']) && is_numeric($item['amount'])) {
                $typed = round((float) $item['amount'], 2);
                if ($canOverride || in_array($this->amountKey($qty, $price, $typed), $approvedAmounts, true)) {
                    $amount = $typed;
                    $manual = true;
                }
            }

            [$photos, $captions] = $this->linePhotos($item);
            $rows[] = [
                'description' => $blank ? 'Item specifications & scope' : $description,
                'pricing' => $pricing,
                'hide_pricing' => $pricing !== 'priced' && ! empty($item['hide_pricing']),
                'quantity' => $qty,
                // "None" in the Unit dropdown is kept as no unit; a row sent without a unit at all gets Nos
                'unit' => array_key_exists('unit', $item) ? mb_substr(trim((string) $item['unit']), 0, 20) : 'Nos',
                'unit_price' => $price,
                'total_amount' => $pricing === 'priced' ? $amount : 0,
                'manual_amount' => $manual,
                'photos' => $photos,
                'photo_captions' => $captions,
            ] + $base;
        }

        return $rows;
    }

    protected function amountKey(float $qty, float $price, float $amount): string
    {
        return number_format($qty, 3, '.', '').'|'.number_format($price, 2, '.', '').'|'.number_format($amount, 2, '.', '');
    }

    /**
     * Line item photos sent back by the builder: only files the photo upload stored
     * (quotation_photos/<random>.<image ext> on the public disk), at most 3, with their optional captions.
     *
     * @return array{0: list<string>|null, 1: list<string>|null}
     */
    protected function linePhotos(array $item): array
    {
        $captions = is_array($item['photo_captions'] ?? null) ? array_values($item['photo_captions']) : [];
        $kept = collect($item['photos'] ?? [])
            ->values()
            ->map(fn ($path, $index) => ['path' => $path, 'caption' => mb_substr(trim((string) ($captions[$index] ?? '')), 0, 150)])
            ->filter(fn ($photo) => is_string($photo['path'])
                && preg_match('#^quotation_photos/[A-Za-z0-9]{20,64}\.(jpe?g|png|webp|gif)$#', $photo['path'])
                && Storage::disk('public')->exists($photo['path']))
            ->unique('path')
            ->take(3)
            ->values();

        if ($kept->isEmpty()) {
            return [null, null];
        }

        $captionList = $kept->pluck('caption')->all();

        return [$kept->pluck('path')->all(), array_filter($captionList) ? $captionList : null];
    }

    /**
     * Clone an existing quotation into a new draft.
     */
    public function cloneQuote(Quotation $source, User $author, ?int $targetLeadId = null): Quotation
    {
        return DB::transaction(function () use ($source, $author, $targetLeadId) {
            $clone = $source->replicate([
                'quote_number',
                'status',
                'approved_by_id',
                'rejection_reason',
                'award_date',
                'created_at',
                'updated_at',
            ]);

            if ($targetLeadId) {
                $targetLead = Lead::findOrFail($targetLeadId);
                $clone->lead_id = $targetLead->id;
                $clone->branch_id = $targetLead->branch_id;
            }

            $clone->quote_number = null;
            $clone->prepared_by_id = $author->id;
            $clone->status = 'draft';
            $clone->quote_date = now()->toDateString();
            $clone->auto_saved_at = now();
            $clone->save();

            // Clone line items
            foreach ($source->lineItems as $item) {
                $clone->lineItems()->create($item->replicate(['quotation_id', 'created_at', 'updated_at'])->toArray());
            }

            $clone->recalculateTotals();

            $sourceLabel = $this->quoteLabel($source);

            QuotationHistory::create([
                'quotation_id' => $clone->id,
                'user_id' => $author->id,
                'action' => 'cloned',
                'text' => "Cloned from {$sourceLabel}",
            ]);

            $this->recordLeadActivity(
                $clone,
                $author,
                'quote',
                "Draft quotation cloned from {$sourceLabel} by {$author->name}"
            );

            AuditService::log('cloned', $clone, "Cloned draft quotation from {$sourceLabel}");

            return $clone;
        });
    }

    /**
     * Submit draft quotation for estimation review/approval.
     */
    public function submitForApproval(Quotation $quotation, User $author): Quotation
    {
        $quotation->update([
            'status' => 'pending',
        ]);

        $quotation->lead?->update([
            'status' => 'Pending Approval',
        ]);

        QuotationHistory::create([
            'quotation_id' => $quotation->id,
            'user_id' => $author->id,
            'action' => 'submitted',
            'text' => 'Quotation submitted for approval',
        ]);

        $label = $this->quoteLabel($quotation);

        $this->recordLeadActivity(
            $quotation,
            $author,
            'status',
            "{$label} submitted for approval by {$author->name}"
        );

        AuditService::log('submitted', $quotation, "Submitted {$label} for approval");

        $this->notifyApproversOnSubmission($quotation, $author);

        return $quotation;
    }

    /**
     * Notify Estimation User and Super Admin when quotation is submitted for approval.
     */
    protected function notifyApproversOnSubmission(Quotation $quotation, User $author): void
    {
        $recipients = collect();

        // 1. The estimation user who created the parent lead
        if ($quotation->lead && $quotation->lead->createdBy) {
            $recipients->push($quotation->lead->createdBy);
        }

        // 2. Estimation users for this branch
        $estimators = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('role_name', 'estimation')
                    ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'estimation'));
            })
            ->get()
            ->filter(fn (User $u) => $u->canAccessBranch($quotation->branch_id));

        $recipients = $recipients->merge($estimators);

        // 3. Super Admin accounts
        $superAdmins = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('role_name', 'super_admin')
                    ->orWhereHas('roles', fn ($rq) => $rq->where('name', 'super_admin'));
            })
            ->get();

        $recipients = $recipients->merge($superAdmins)
            ->unique('id')
            ->reject(fn (User $u) => $u->id === $author->id);

        foreach ($recipients as $recipient) {
            $recipient->notify(new QuotationSubmittedNotification($quotation, $author));
        }
    }

    /**
     * Approve quotation.
     */
    public function approve(Quotation $quotation, User $approver): Quotation
    {
        $quotation->update([
            'status' => 'approved',
            'approved_by_id' => $approver->id,
            'rejection_reason' => null,
        ]);

        $quotation->lead?->update([
            'status' => 'Approved',
        ]);

        QuotationHistory::create([
            'quotation_id' => $quotation->id,
            'user_id' => $approver->id,
            'action' => 'approved',
            'text' => "Quotation approved by {$approver->name}",
        ]);

        $label = $this->quoteLabel($quotation);

        $this->recordLeadActivity(
            $quotation,
            $approver,
            'status',
            "{$label} approved by {$approver->name}"
        );

        AuditService::log('approved', $quotation, "Approved {$label}");

        $quotation->loadMissing(['lead.assignedEngineer', 'preparedBy']);
        $recipients = collect([
            $quotation->lead?->assignedEngineer,
            $quotation->preparedBy,
        ])
            ->filter()
            ->unique('id')
            ->reject(fn (User $u) => $u->id === $approver->id || $u->isEngineer());

        foreach ($recipients as $recipient) {
            $recipient->notify(new QuotationApprovedNotification($quotation, $approver));
        }

        return $quotation;
    }

    /**
     * Reject / request revision.
     */
    public function reject(Quotation $quotation, string $reason, User $approver): Quotation
    {
        $quotation->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);

        $quotation->lead?->update([
            'status' => 'Revision Req.',
        ]);

        $label = $this->quoteLabel($quotation);

        $this->recordLeadActivity(
            $quotation,
            $approver,
            'status',
            "{$label} rejected: {$reason}"
        );

        QuotationHistory::create([
            'quotation_id' => $quotation->id,
            'user_id' => $approver->id,
            'action' => 'rejected',
            'text' => "Quotation rejected: {$reason}",
        ]);

        AuditService::log('rejected', $quotation, "Rejected {$label} - {$reason}");

        $quotation->loadMissing(['lead.assignedEngineer', 'preparedBy']);
        $recipients = collect([
            $quotation->lead?->assignedEngineer,
            $quotation->preparedBy,
        ])
            ->filter()
            ->unique('id')
            ->reject(fn (User $u) => $u->id === $approver->id);

        foreach ($recipients as $recipient) {
            $recipient->notify(new QuotationRejectedNotification($quotation, $approver, $reason));
        }

        return $quotation;
    }

    /**
     * Approve a quotation and immediately mark it as Sent to customer.
     */
    public function approveAndSend(Quotation $quotation, User $actor, array $sendOptions = []): Quotation
    {
        return DB::transaction(function () use ($quotation, $actor, $sendOptions) {
            $approved = $this->approve($quotation, $actor);

            return $this->sendToCustomer($approved->fresh(), $actor, $sendOptions);
        });
    }

    /**
     * Finalize a newly saved draft when the author triggers the primary workflow action:
     * - Estimation User / Super Admin with send permission: approve and send immediately.
     * - Any other authorized approver: approve directly without a Pending Approval step.
     * - Submitter without approval authority: submit for approval.
     */
    public function finalizeAfterSave(Quotation $quotation, User $user, array $sendOptions = []): ?string
    {
        $fresh = $quotation->fresh();

        if ($user->can('approve', $fresh)) {
            if (($user->isEstimation() || $user->isSuperAdmin()) && $user->can('quotes.send') && $user->canAccessBranch($fresh->branch_id)) {
                $this->approveAndSend($fresh, $user, $sendOptions);

                return 'approved_and_sent';
            }

            $this->approve($fresh, $user);

            return 'approved';
        }

        if ($user->can('submit', $fresh)) {
            $this->submitForApproval($fresh, $user);

            return 'submitted';
        }

        return null;
    }

    /**
     * Mark quotation as Sent to customer.
     * Crucial rule: Updates lead stage to 'sent' and status to 'Closed', hiding it from engineer's view.
     */
    public function sendToCustomer(Quotation $quotation, User $sender, array $options = []): Quotation
    {
        return DB::transaction(function () use ($quotation, $sender, $options) {
            if (empty($quotation->quote_number)) {
                $quotation->quote_number = Quotation::nextQuoteNumber($quotation->branch_id);
            }

            $quotation->update([
                'quote_number' => $quotation->quote_number,
                'status' => 'sent',
            ]);

            // Update lead — engineer sees only assigned leads, once sent lead becomes Closed
            $lead = $quotation->lead;
            $lead->update([
                'stage' => 'sent',
                'status' => 'Closed',
                'stage_date' => now(),
            ]);

            $mode = $options['share_mode'] ?? Quotation::SHARE_MODES[0];
            // the recipient email is optional (e.g. Client Portal, Tender Submission): the history then names only the mode
            $recipient = trim((string) ($options['recipient'] ?? ''));
            $sentText = "Quotation {$quotation->quote_number} sent ".($recipient !== '' ? "to {$recipient} " : '')."via {$mode}";

            QuotationHistory::create([
                'quotation_id' => $quotation->id,
                'user_id' => $sender->id,
                'action' => 'sent',
                'text' => $sentText,
                'metadata' => [
                    'share_mode' => $mode,
                    'recipient' => $recipient !== '' ? $recipient : null,
                    'output_mode' => $options['output_mode'] ?? 'Total + Tax',
                    'message' => $options['message'] ?? null,
                ],
            ]);

            $this->recordLeadActivity(
                $quotation,
                $sender,
                'status',
                $sentText
            );

            AuditService::log('sent', $quotation, "Marked quotation {$quotation->quote_number} as Sent via {$mode}");

            return $quotation;
        });
    }

    /**
     * Mark quotation as Awarded.
     */
    public function markAwarded(Quotation $quotation, User $user): Quotation
    {
        return DB::transaction(function () use ($quotation, $user) {
            $quotation->update([
                'status' => 'awarded',
                'award_date' => now()->toDateString(),
            ]);

            // Update lead
            $lead = $quotation->lead;
            $lead->update([
                'stage' => 'awarded',
                'status' => 'Won',
                'stage_date' => now(),
            ]);

            QuotationHistory::create([
                'quotation_id' => $quotation->id,
                'user_id' => $user->id,
                'action' => 'awarded',
                'text' => "Quotation marked as Awarded ({$quotation->grand_total} AED)",
            ]);

            $this->recordLeadActivity(
                $quotation,
                $user,
                'status',
                "Quotation {$quotation->quote_number} marked as Awarded (AED ".number_format((float) $quotation->grand_total, 2).')'
            );

            AuditService::log('awarded', $quotation, "Awarded quotation {$quotation->quote_number}");

            return $quotation;
        });
    }

    /**
     * Reopen an approved or sent quotation back into draft for editing.
     *
     * @param  list<UploadedFile>  $revisedScopeDocuments
     */
    public function reopenQuote(
        Quotation $quotation,
        User $user,
        string $reason,
        ?int $engineerId = null,
        array $revisedScopeDocuments = []
    ): Quotation {
        $target = DB::transaction(function () use ($quotation, $user, $reason, $engineerId, $revisedScopeDocuments) {
            if (! in_array($quotation->status, ['approved', 'sent'])) {
                throw new \InvalidArgumentException('Only approved or sent quotations can be reopened for editing.');
            }

            $wasSent = $quotation->status === 'sent';
            $oldNumber = $quotation->quote_number;

            if ($wasSent) {
                // Keep the sent quotation intact in history and create a new revision (..._R1, ..._R2)
                $rev = 1;
                if (preg_match('/^(.*?)[_-]R(\d+)$/i', $quotation->quote_number, $matches)) {
                    $rev = ((int) $matches[2]) + 1;
                    $base = $matches[1];
                } elseif (preg_match('/^R(\d+)-(.*)$/i', $quotation->quote_number, $matches)) {
                    $rev = ((int) $matches[1]) + 1;
                    $base = $matches[2];
                } else {
                    $base = $quotation->quote_number;
                }

                while (Quotation::where('quote_number', "{$base}_R{$rev}")->exists()) {
                    $rev++;
                }

                $target = $quotation->replicate([
                    'quote_number', 'status', 'approved_by_id', 'rejection_reason', 'sent_at', 'award_date', 'created_at', 'updated_at',
                ]);
                $target->quote_number = "{$base}_R{$rev}";
                $target->quote_date = now()->toDateString();
                $target->status = 'draft';
                $target->approved_by_id = null;
                $target->rejection_reason = null;
                $target->auto_saved_at = now();
                $target->save();

                foreach ($quotation->lineItems as $item) {
                    $target->lineItems()->create($item->replicate(['quotation_id', 'created_at', 'updated_at'])->toArray());
                }

                foreach ($quotation->attachments as $att) {
                    $target->attachments()->create($att->replicate(['quotation_id', 'created_at', 'updated_at'])->toArray());
                }

                QuotationHistory::create([
                    'quotation_id' => $quotation->id,
                    'user_id' => $user->id,
                    'action' => 'reopened',
                    'text' => "Created revision {$target->quote_number} for editing: {$reason}",
                ]);
            } else {
                $quotation->status = 'draft';
                $quotation->approved_by_id = null;
                $quotation->rejection_reason = null;
                $quotation->auto_saved_at = now();
                $quotation->save();
                $target = $quotation;
            }

            // Reassign lead engineer if specified
            if ($engineerId) {
                $engineer = User::findOrFail($engineerId);
                $target->lead?->update(['assigned_engineer_id' => $engineer->id]);
            }

            foreach ($revisedScopeDocuments as $document) {
                $extension = strtolower($document->getClientOriginalExtension());
                $safeExtension = in_array($extension, QuotationAttachment::SAFE_EXTENSIONS, true)
                    ? $extension
                    : 'bin';
                $path = $document->storeAs(
                    'quotation_attachments',
                    Str::random(40).'.'.$safeExtension,
                    'public'
                );

                $target->attachments()->create([
                    'file_name' => mb_substr($document->getClientOriginalName(), 0, 255),
                    'file_path' => $path,
                    'file_size' => $document->getSize(),
                ]);
            }

            // Sync lead stage and status back to draft / proposal
            if ($target->lead) {
                $target->lead->update([
                    'stage' => 'draft',
                    'status' => 'Proposal',
                ]);
            }

            $actionText = $wasSent
                ? "Created revision {$target->quote_number} from {$oldNumber} for editing: {$reason}"
                : "Quotation moved to draft for editing: {$reason}";

            QuotationHistory::create([
                'quotation_id' => $target->id,
                'user_id' => $user->id,
                'action' => 'reopened',
                'text' => $actionText,
            ]);

            $this->recordLeadActivity(
                $target,
                $user,
                'status',
                $wasSent
                    ? $actionText
                    : "{$this->quoteLabel($target)} moved to draft for editing: {$reason}"
            );

            AuditService::log('reopened', $target, $actionText);

            return $target;
        });

        $target->loadMissing(['lead.assignedEngineer', 'preparedBy']);
        $recipients = collect([
            $target->lead?->assignedEngineer,
            $target->preparedBy,
        ])
            ->filter()
            ->unique('id')
            ->filter(fn (User $u) => $u->isEngineer() && $u->id !== $user->id);

        foreach ($recipients as $recipient) {
            $recipient->notify(new QuotationRejectedNotification($target, $user, $reason));
        }

        return $target;
    }

    /**
     * Delete a draft (soft delete), keeping the reason on the lead's timeline. When it was the lead's only
     * quotation, the lead leaves the draft stage so a new quotation can be started from it.
     */
    public function deleteDraft(Quotation $quotation, string $reason, User $user): void
    {
        DB::transaction(function () use ($quotation, $reason, $user) {
            $text = "{$this->quoteLabel($quotation)} deleted by {$user->name}. Reason: {$reason}";

            QuotationHistory::create([
                'quotation_id' => $quotation->id,
                'user_id' => $user->id,
                'action' => 'deleted',
                'text' => $text,
            ]);

            $quotation->delete();

            $lead = $quotation->lead;
            if ($lead && $lead->stage === 'draft' && ! $lead->quotations()->exists()) {
                $lead->update([
                    'stage' => 'new',
                    'stage_date' => now(),
                    'status' => $lead->isClosed() ? $lead->status : 'Opened',
                ]);
            }

            $this->recordLeadActivity($quotation, $user, 'quote', $text);

            AuditService::log('deleted', $quotation, $text);
        });
    }

    protected function quoteLabel(Quotation $quotation): string
    {
        return $quotation->quote_number ? "Quotation {$quotation->quote_number}" : 'Draft quotation';
    }

    protected function recordLeadActivity(Quotation $quotation, ?User $actor, string $kind, string $text): void
    {
        $quotation->lead?->activities()->create([
            'user_id' => $actor?->id,
            'kind' => $kind,
            'text' => $text,
            'metadata' => ['quotation_id' => $quotation->id],
        ]);
    }

    /**
     * Normalized state of a quotation for detecting whether a save/autosave actually changed anything.
     *
     * @return array<string, mixed>
     */
    protected function quotationEditSnapshot(Quotation $quotation): array
    {
        $quotation->loadMissing(['lineItems', 'attachments']);

        return [
            'details' => [
                'quote_date' => $quotation->quote_date?->format('Y-m-d'),
                'validity_days' => (int) $quotation->validity_days,
                'output_type' => (string) $quotation->output_type,
                'client_company' => (string) ($quotation->client_company ?? ''),
                'client_address' => (string) ($quotation->client_address ?? ''),
                'pr_number' => (string) ($quotation->pr_number ?? ''),
                'site_visited_by' => (string) ($quotation->site_visited_by ?? ''),
                'project_title' => (string) ($quotation->project_title ?? ''),
                'poc_name' => (string) ($quotation->poc_name ?? ''),
                'poc_position' => (string) ($quotation->poc_position ?? ''),
                'poc_phone' => (string) ($quotation->poc_phone ?? ''),
            ],
            'pricing' => [
                'discount_type' => (string) $quotation->discount_type,
                'discount_value' => number_format((float) $quotation->discount_value, 2, '.', ''),
                'vat_rate' => number_format((float) $quotation->vat_rate, 4, '.', ''),
            ],
            'clauses' => [
                'technical_description' => (string) ($quotation->technical_description ?? ''),
                'terms_conditions' => (string) ($quotation->terms_conditions ?? ''),
                'payment_terms' => (string) ($quotation->payment_terms ?? ''),
                'internal_notes' => (string) ($quotation->internal_notes ?? ''),
            ],
            'items' => $quotation->lineItems->sortBy('sort_order')->values()->map(fn ($item) => [
                'type' => (string) $item->type,
                'pricing' => (string) ($item->pricing ?? 'priced'),
                'hide_pricing' => (bool) $item->hide_pricing,
                'description' => (string) $item->description,
                'quantity' => number_format((float) $item->quantity, 4, '.', ''),
                'unit' => (string) ($item->unit ?? ''),
                'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
                'manual_amount' => (bool) $item->manual_amount,
                'total_amount' => number_format((float) $item->total_amount, 2, '.', ''),
                'photos' => array_values($item->photos ?? []),
                'photo_captions' => array_values($item->photo_captions ?? []),
            ])->all(),
            'attachments' => $quotation->attachments->pluck('file_path')->sort()->values()->all(),
        ];
    }

    /**
     * Record a QuotationHistory (and LeadActivity) entry when an editor changes a quotation.
     * Collapses consecutive autosaves by the same user within 60 seconds so the history stays concise.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected function recordEditHistoryIfChanged(
        Quotation $quotation,
        User $editor,
        array $before,
        array $after,
        float $beforeGrandTotal
    ): void {
        $changedParts = array_values(array_filter([
            $before['items'] !== $after['items'] ? 'line items' : null,
            $before['pricing'] !== $after['pricing'] ? 'discount / VAT' : null,
            $before['details'] !== $after['details'] ? 'client & project details' : null,
            $before['clauses'] !== $after['clauses'] ? 'scope / terms / notes' : null,
            $before['attachments'] !== $after['attachments'] ? 'attachments' : null,
        ]));

        if ($changedParts === []) {
            return;
        }

        $latestHistory = $quotation->histories()->latest()->latest('id')->first();
        $isBurstAutosave = $latestHistory
            && $latestHistory->action === 'edited'
            && (int) $latestHistory->user_id === (int) $editor->id
            && $latestHistory->created_at?->gt(now()->subMinute());

        $baseTotal = $isBurstAutosave && is_array($latestHistory->metadata) && isset($latestHistory->metadata['before_total'])
            ? (float) $latestHistory->metadata['before_total']
            : $beforeGrandTotal;

        $beforeTotalFmt = number_format($baseTotal, 2);
        $afterTotalFmt = number_format((float) $quotation->grand_total, 2);
        $totalNote = $beforeTotalFmt !== $afterTotalFmt ? " (Total AED {$beforeTotalFmt} → AED {$afterTotalFmt})" : '';

        if ($isBurstAutosave && is_array($latestHistory->metadata) && is_array($latestHistory->metadata['parts'] ?? null)) {
            $changedParts = array_values(array_unique(array_merge($latestHistory->metadata['parts'], $changedParts)));
        }

        $partsText = implode(', ', $changedParts);
        $historyText = Str::limit("Quotation edited by {$editor->name} ({$editor->role_label}) — updated {$partsText}{$totalNote}", 250);
        $leadText = Str::limit("{$this->quoteLabel($quotation)} edited by {$editor->name} ({$editor->role_label}) — updated {$partsText}{$totalNote}", 250);

        if ($isBurstAutosave) {
            $leadActivityId = is_array($latestHistory->metadata) ? ($latestHistory->metadata['lead_activity_id'] ?? null) : null;

            $latestHistory->update([
                'text' => $historyText,
                'metadata' => array_filter([
                    'before_total' => $baseTotal,
                    'parts' => $changedParts,
                    'lead_activity_id' => $leadActivityId,
                ], fn ($v) => $v !== null),
            ]);

            if ($leadActivityId) {
                $quotation->lead?->activities()
                    ->whereKey($leadActivityId)
                    ->update(['text' => $leadText]);
            }

            return;
        }

        $leadActivity = $quotation->lead?->activities()->create([
            'user_id' => $editor->id,
            'kind' => 'quote',
            'text' => $leadText,
            'metadata' => ['quotation_id' => $quotation->id],
        ]);

        QuotationHistory::create([
            'quotation_id' => $quotation->id,
            'user_id' => $editor->id,
            'action' => 'edited',
            'text' => $historyText,
            'metadata' => array_filter([
                'before_total' => $baseTotal,
                'parts' => $changedParts,
                'lead_activity_id' => $leadActivity?->id,
            ], fn ($v) => $v !== null),
        ]);

        AuditService::log('updated', $quotation, "Edited quotation {$quotation->quote_number}: {$partsText}{$totalNote}");
    }
}
