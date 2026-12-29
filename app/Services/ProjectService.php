<?php

namespace App\Services;

use App\Jobs\SyncProjectToZohoJob;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Models\WorkCompletionCertificate;
use App\Models\WorkCompletionPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ProjectService
{
    /**
     * Create a project manually or from a lead.
     */
    public function createProject(array $data, User $author): Project
    {
        $project = DB::transaction(function () use ($data, $author) {
            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : $author->branch_id;
            $data['project_number'] = Project::nextProjectNumber($branchId);
            $data['created_by_id'] = $author->id;
            $data['status'] = ! empty($data['client_po_number']) ? 'open' : 'popending';

            $project = Project::create($data);

            $project->activities()->create([
                'user_id' => $author->id,
                'kind' => 'created',
                'text' => "Project created by {$author->name}",
            ]);

            if ($project->lead_id) {
                $project->lead?->activities()->create([
                    'user_id' => $author->id,
                    'kind' => 'project',
                    'text' => "Project {$project->project_number} created by {$author->name}",
                    'metadata' => ['project_id' => $project->id],
                ]);
            }

            AuditService::log('created', $project, "Created project {$project->project_number} for {$project->client_name}");

            return $project;
        });

        ZohoService::dispatchEntitySync(SyncProjectToZohoJob::class, $project);

        return $project;
    }

    /**
     * Create project directly from an Awarded Quotation.
     */
    public function createFromAwardedQuotation(Quotation $quotation, User $author): Project
    {
        $project = DB::transaction(function () use ($quotation, $author) {
            $lead = $quotation->lead;

            $project = Project::create([
                'project_number' => Project::nextProjectNumber($quotation->branch_id),
                'name' => $lead ? $lead->subject : "Project for {$quotation->quote_number}",
                'lead_id' => $lead?->id,
                'quotation_id' => $quotation->id,
                'branch_id' => $quotation->branch_id,
                'engineer_id' => $lead?->assigned_engineer_id ?? $quotation->prepared_by_id,
                'created_by_id' => $author->id,
                'client_name' => $lead ? $lead->company_name : 'Customer',
                'contract_value' => $quotation->grand_total,
                'start_date' => now()->toDateString(),
                'status' => 'popending', // Awaiting PO
                'description' => $quotation->technical_description,
            ]);

            $project->activities()->create([
                'user_id' => $author->id,
                'kind' => 'created',
                'text' => "Project initiated from awarded quotation {$quotation->quote_number}",
            ]);

            if ($lead) {
                $lead->activities()->create([
                    'user_id' => $author->id,
                    'kind' => 'project',
                    'text' => "Project {$project->project_number} created from awarded quotation {$quotation->quote_number}",
                    'metadata' => [
                        'quotation_id' => $quotation->id,
                        'project_id' => $project->id,
                    ],
                ]);
            }

            AuditService::log('created', $project, "Created project {$project->project_number} from quote {$quotation->quote_number}");

            return $project;
        });

        ZohoService::dispatchEntitySync(SyncProjectToZohoJob::class, $project);

        return $project;
    }

    /**
     * Record client PO and transition project to 'open'.
     */
    public function recordClientPo(Project $project, array $data, User $user): Project
    {
        $project = DB::transaction(function () use ($project, $data, $user) {
            $update = [
                'client_po_number' => $data['client_po_number'],
                'client_po_date' => $data['client_po_date'] ?? now()->toDateString(),
                'client_po_amount' => $data['client_po_amount'] ?? $project->contract_value,
            ];

            if (! empty($data['client_po_file'])) {
                $update['client_po_file'] = $data['client_po_file'];
            }

            // Transition status to open if it was popending
            if ($project->status === 'popending') {
                $update['status'] = 'open';
            }

            $project->update($update);

            $project->activities()->create([
                'user_id' => $user->id,
                'kind' => 'po_recorded',
                'text' => "Client PO #{$data['client_po_number']} recorded. Project is now Open.",
            ]);

            AuditService::log('po_recorded', $project, "Recorded Client PO {$data['client_po_number']} on project {$project->project_number}");

            return $project;
        });

        ZohoService::dispatchEntitySync(SyncProjectToZohoJob::class, $project);

        return $project;
    }

    /**
     * Change project status (start work, put on hold, resume, close).
     */
    public function updateStatus(Project $project, string $status, ?string $reason, User $user): Project
    {
        return DB::transaction(function () use ($project, $status, $reason, $user) {
            $oldStatus = $project->status;
            $update = ['status' => $status];

            if ($status === 'onhold') {
                $update['hold_reason'] = $reason;
            } elseif ($status === 'closed') {
                $update['closed_at'] = now();
            }

            $project->update($update);

            $actionText = match ($status) {
                'inprogress' => $oldStatus === 'onhold' ? "Work resumed by {$user->name}" : "Work started by {$user->name}. Site mobilized.",
                'onhold' => "Project put on hold: {$reason}",
                'completed' => "Work completed report submitted by {$user->name}",
                'invoicepending' => 'Final invoice raised. Awaiting review to close.',
                'closed' => 'Project officially closed on final invoice settlement.',
                default => "Status changed from {$oldStatus} to {$status}",
            };

            $project->activities()->create([
                'user_id' => $user->id,
                'kind' => 'status',
                'text' => $actionText,
            ]);

            AuditService::log('status_changed', $project, "Updated project {$project->project_number} status to {$status}");

            return $project;
        });
    }

    /**
     * Record work completion report and certificate.
     */
    public function completeWork(Project $project, array $data, User $user): Project
    {
        return DB::transaction(function () use ($project, $data, $user) {
            $wcc = $project->workCompletionCertificates()->create([
                ...$this->workCompletionAttributes($project, $data, $user),
                'certificate_number' => WorkCompletionCertificate::nextCertificateNumber(),
                'engineer_id' => $user->id,
                'client_signed_at' => ! empty($data['client_representative_name']) ? now() : null,
                'status' => 'signed',
            ]);

            $this->storeCompletionPhotos($wcc, $data);

            $project->update([
                'status' => 'completed',
                'actual_end_date' => $data['completion_date'] ?? now()->toDateString(),
                'progress_pct' => 100,
                'completion_report' => $data['work_description'] ?? null,
            ]);

            $project->activities()->create([
                'user_id' => $user->id,
                'kind' => 'completed',
                'text' => "Work Completion Certificate {$wcc->certificate_number} issued. Ready for final billing.",
            ]);

            AuditService::log('completed', $project, "Issued WCC {$wcc->certificate_number} for project {$project->project_number}");

            return $project;
        });
    }

    /**
     * Edit an issued work completion report. Existing photos are kept; uploaded photos are added after them.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateWorkCompletion(WorkCompletionCertificate $wcc, array $data, User $user): WorkCompletionCertificate
    {
        return DB::transaction(function () use ($wcc, $data, $user) {
            $project = $wcc->project;
            $clientName = $data['client_representative_name'] ?? null;

            $wcc->update([
                ...$this->workCompletionAttributes($project, $data, $user),
                'client_signed_at' => empty($clientName) ? null : ($wcc->client_signed_at ?? now()),
            ]);

            $this->storeCompletionPhotos($wcc, $data);

            $project->update([
                'actual_end_date' => $wcc->completion_date,
                'completion_report' => $wcc->work_description,
            ]);

            $project->activities()->create([
                'user_id' => $user->id,
                'kind' => 'completed',
                'text' => "Work Completion Report {$wcc->certificate_number} updated.",
            ]);

            AuditService::log('updated', $project, "Updated WCC {$wcc->certificate_number} for project {$project->project_number}");

            return $wcc;
        });
    }

    /**
     * Report fields shared by issuing and editing a work completion report.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function workCompletionAttributes(Project $project, array $data, User $user): array
    {
        $checklist = collect($data['checklist'] ?? [])
            ->only(array_keys(WorkCompletionCertificate::CHECKLIST))
            ->map(fn ($row) => ['answer' => $row['answer'] ?? null, 'comment' => $row['comment'] ?? null])
            ->all();
        $scopeItems = array_values(array_filter(array_map('trim', $data['scope_items'] ?? []), 'strlen'));

        return [
            'certificate_date' => $data['certificate_date'] ?? now()->toDateString(),
            'completion_date' => $data['completion_date'] ?? now()->toDateString(),
            'work_description' => $data['work_description'] ?? ($project->name.' - All scope of works executed in accordance with approved specifications.'),
            'property' => $data['property'] ?? null,
            'location' => $data['location'] ?? null,
            'work_summary' => $data['work_summary'] ?? null,
            'job_types' => array_values($data['job_types'] ?? []),
            'job_type_other' => $data['job_type_other'] ?? null,
            'checklist' => $checklist ?: null,
            'scope_items' => $scopeItems ?: null,
            'inspector_comments' => $data['inspector_comments'] ?? null,
            'photo_layout' => $data['photo_layout'] ?? 'grid',
            'retention_pct' => $data['retention_pct'] ?? 10.00,
            'retention_amount' => $data['retention_amount'] ?? round($project->contract_value * 0.10, 2),
            'rm_representative_name' => $data['rm_representative_name'] ?? $user->name,
            'rm_manager_name' => $data['rm_manager_name'] ?? null,
            'client_representative_name' => $data['client_representative_name'] ?? null,
            'client_representative_title' => $data['client_representative_title'] ?? null,
            'client_manager_name' => $data['client_manager_name'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * Saves the report's site photos. "grid" layout: photos[] printed two per row.
     * "before_after" layout: photo_pairs[n][before|after] printed side by side (Before left, After right).
     * New photos are numbered after any the report already has.
     */
    protected function storeCompletionPhotos(WorkCompletionCertificate $wcc, array $data): void
    {
        $hasPhotos = $wcc->exists && $wcc->photos()->exists();
        $sortStart = $hasPhotos ? (int) $wcc->photos()->max('sort_order') + 1 : 0;
        $pairStart = $hasPhotos ? (int) $wcc->photos()->max('pair_index') + 1 : 0;

        foreach ($this->uploadedCompletionPhotos($data, $sortStart, $pairStart) as $photo) {
            $wcc->photos()->create([
                ...$photo['attributes'],
                'file_path' => $photo['file']->store('completion_photos', 'public'),
            ]);
        }
    }

    /**
     * Builds an unsaved report from the form, for the PDF preview: an issued report's own number and
     * photos are kept, and the uploaded photos are shown after them from their temporary files.
     *
     * @param  array<string, mixed>  $data
     */
    public function previewWorkCompletion(Project $project, array $data, User $user, ?WorkCompletionCertificate $existing = null): WorkCompletionCertificate
    {
        $wcc = new WorkCompletionCertificate([
            ...$this->workCompletionAttributes($project, $data, $user),
            'certificate_number' => $existing?->certificate_number ?? WorkCompletionCertificate::nextCertificateNumber(),
        ]);
        $wcc->setRelation('project', $project->loadMissing(['branch', 'lead', 'quotation']));
        $wcc->setRelation('engineer', $existing?->engineer ?? $user);

        $photos = $existing ? $existing->photos()->get() : collect();
        $sortStart = $photos->isEmpty() ? 0 : (int) $photos->max('sort_order') + 1;
        $pairStart = $photos->isEmpty() ? 0 : (int) $photos->max('pair_index') + 1;

        foreach ($this->uploadedCompletionPhotos($data, $sortStart, $pairStart) as $upload) {
            $photo = new WorkCompletionPhoto($upload['attributes']);
            $photo->preview_path = $upload['file']->getRealPath();
            $photos->push($photo);
        }
        $wcc->setRelation('photos', $photos->sortBy('sort_order')->values());

        return $wcc;
    }

    /**
     * The uploaded photos of the chosen layout, numbered from the given sort order and pair index.
     * "grid" layout: photos[] printed two per row.
     * "before_after" layout: photo_pairs[n][before|after] printed side by side (Before left, After right).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{file: UploadedFile, attributes: array{position: string, pair_index: int, caption: ?string, sort_order: int}}>
     */
    protected function uploadedCompletionPhotos(array $data, int $sortStart, int $pairStart): array
    {
        $photos = [];
        $add = function ($file, string $position, int $pair = 0, ?string $caption = null) use (&$photos, &$sortStart) {
            if (! $file instanceof UploadedFile) {
                return;
            }
            $photos[] = ['file' => $file, 'attributes' => [
                'position' => $position,
                'pair_index' => $pair,
                'caption' => $caption,
                'sort_order' => $sortStart++,
            ]];
        };

        if (($data['photo_layout'] ?? 'grid') === 'before_after') {
            $pair = $pairStart;
            foreach ($data['photo_pairs'] ?? [] as $row) {
                if (empty($row['before']) && empty($row['after'])) {
                    continue;
                }
                $caption = filled($row['caption'] ?? null) ? trim($row['caption']) : null;
                $add($row['before'] ?? null, 'before', $pair, $caption);
                $add($row['after'] ?? null, 'after', $pair, $caption);
                $pair++;
            }

            return $photos;
        }

        foreach ($data['photos'] ?? [] as $file) {
            $add($file, 'photo');
        }

        return $photos;
    }
}
