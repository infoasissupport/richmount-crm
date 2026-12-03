<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkCompletionCertificate extends Model
{
    use HasFactory;

    /** Job type boxes printed on the report (key => label). */
    public const JOB_TYPES = [
        'electrical' => 'Electrical',
        'mechanical' => 'Mechanical',
        'plumbing' => 'Plumbing',
        'civil' => 'Civil',
    ];

    /** Standard inspection check points (key => question), answered yes / no / na with a comment. */
    public const CHECKLIST = [
        'as_per_quotation' => 'Job has been executed as per the approved quotation.',
        'on_time' => 'The job has been completed in the time promised.',
        'workmanship' => 'Quality of workmanship is satisfactory.',
        'materials' => 'Materials used are as per approved quotation.',
        'site_clean' => 'The work area has been left tidy and clean.',
        'third_party_cert' => 'Third Party Certificate attached.',
        'warranty_cert' => 'Warranty Certificate attached.',
    ];

    /** Document control printed in the report header (company form RMC-WCR). */
    public const FORM_VERSION = '2.1';
    public const FORM_EFFECTIVE = 'January 2026';

    protected $fillable = [
        'certificate_number',
        'project_id',
        'certificate_date',
        'completion_date',
        'work_description',
        'property',
        'location',
        'work_summary',
        'job_types',
        'job_type_other',
        'checklist',
        'scope_items',
        'inspector_comments',
        'photo_layout',
        'retention_pct',
        'retention_amount',
        'engineer_id',
        'rm_representative_name',
        'rm_manager_name',
        'client_representative_name',
        'client_representative_title',
        'client_manager_name',
        'client_signed_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'certificate_date' => 'date',
        'completion_date' => 'date',
        'client_signed_at' => 'datetime',
        'retention_pct' => 'decimal:2',
        'retention_amount' => 'decimal:2',
        'job_types' => 'array',
        'checklist' => 'array',
        'scope_items' => 'array',
    ];

    public static function nextCertificateNumber(): string
    {
        $year = date('Y');
        $prefix = "WCC-{$year}-";

        $latest = static::where('certificate_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('certificate_number');

        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $seq = intval($matches[1]) + 1;
        } else {
            $seq = 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(WorkCompletionPhoto::class)->orderBy('sort_order');
    }

    /**
     * Check points for the report, in the standard order. Older certificates without answers
     * show every point unticked.
     *
     * @return array<int, array{question: string, answer: ?string, comment: ?string}>
     */
    public function checklistRows(): array
    {
        $answers = $this->checklist ?? [];

        return collect(self::CHECKLIST)->map(fn ($question, $key) => [
            'question' => $question,
            'answer' => $answers[$key]['answer'] ?? null,
            'comment' => $answers[$key]['comment'] ?? null,
        ])->values()->all();
    }

    /**
     * Scope lines for the report; falls back to the completion notes for older certificates.
     *
     * @return array<int, string>
     */
    public function scopeLines(): array
    {
        $lines = array_values(array_filter($this->scope_items ?? [], fn ($line) => filled($line)));

        return $lines ?: array_values(array_filter([$this->work_summary ?: $this->work_description]));
    }

    /**
     * Before / after rows for the report: [['before' => photo|null, 'after' => photo|null], ...].
     */
    public function photoPairs(): array
    {
        return $this->photos
            ->whereIn('position', ['before', 'after'])
            ->groupBy('pair_index')
            ->sortKeys()
            ->map(fn ($group) => [
                'before' => $group->firstWhere('position', 'before'),
                'after' => $group->firstWhere('position', 'after'),
            ])
            ->values()
            ->all();
    }
}
