<?php

namespace App\Models;

use App\Services\AuditService;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'lead_number',
        'lead_date',
        'customer_name',
        'company_name',
        'rfq_number',
        'subject',
        'department',
        'branch_id',
        'assigned_engineer_id',
        'created_by_id',
        'source',
        'estimated_value',
        'status',
        'stage',
        'stage_date',
        'contact_person',
        'phone',
        'email',
        'notes',
        'lost_reason',
        'close_reason',
        'closed_by_id',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'lead_date' => 'date',
            'stage_date' => 'datetime',
            'closed_at' => 'datetime',
            'estimated_value' => 'decimal:2',
        ];
    }

    /**
     * Leads offered in the "Create Quotation" lead picker: open leads that do not already have an in-flight/sent quote, newest first (50).
     */
    public function scopeQuotable(Builder $query): Builder
    {
        return $query
            ->whereNotIn('stage', ['sent', 'awarded', 'project', 'lost', 'closed'])
            ->where(fn (Builder $q) => $q->whereNull('status')->orWhereNotIn('status', ['Closed', 'closed']))
            ->where(function (Builder $q) {
                $q->whereDoesntHave('quotations', fn (Builder $qq) => $qq->whereIn('status', ['pending', 'approved', 'sent', 'awarded']))
                    ->orWhereHas('quotations', fn (Builder $qq) => $qq->whereIn('status', ['draft', 'rejected']));
            })
            ->latest()
            ->take(50);
    }

    /**
     * Orders by the date shown in the lead tables: the lead date, or the day it was recorded when there is none.
     */
    public function scopeOrderByLeadDate(Builder $query, string $direction): Builder
    {
        return $query->orderByRaw('DATE(COALESCE(lead_date, created_at)) '.($direction === 'asc' ? 'asc' : 'desc'));
    }

    /**
     * Free-text search used by the dashboard's Recent Leads and Lead Management: matches the lead number, customer,
     * company, contact (name, phone, email), subject, RFQ number, source and assigned engineer's name.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($like) {
            foreach (['lead_number', 'customer_name', 'company_name', 'contact_person', 'phone', 'email', 'subject', 'rfq_number', 'source'] as $column) {
                $q->orWhere($column, 'like', $like);
            }
            $q->orWhereHas('assignedEngineer', fn (Builder $engineer) => $engineer->where('name', 'like', $like));
        });
    }

    /**
     * Scope to enforce role visibility rules.
     * The engineer sees only assigned leads. When marked Sent/Closed, it disappears from engineer view.
     * The accountant sees only awarded leads.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isAccountant()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isEstimation()) {
            return $user->all_branches
                ? $query
                : $query->where('branch_id', $user->branch_id);
        }

        if ($user->isEngineer()) {
            return $query->where('assigned_engineer_id', $user->id)
                ->where('status', '!=', 'Closed')
                ->whereNotIn('stage', ['sent', 'awarded']);
        }

        if ($user->can('leads.view')) {
            return $user->all_branches
                ? $query
                : $query->where('branch_id', $user->branch_id);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Generate the next sequential lead number (e.g. RMC-LD-1001-27).
     */
    public static function nextLeadNumber(?int $branchId = null): string
    {
        return DocumentNumber::next(static::class, 'lead_number', 'LD', $branchId);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignedEngineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_engineer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Who closed the lead by hand (Close Lead, with close_reason).
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    /**
     * The lead's current quotation — same rule as Quotation::scopeLatestPerLead (newest created_at, then id).
     */
    public function latestQuotation(): HasOne
    {
        return $this->hasOne(Quotation::class)->latestOfMany(['created_at', 'id']);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LeadAttachment::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest()->latest('id');
    }

    /**
     * Notes and comments added by the project engineer, newest first.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(LeadComment::class)->latest()->latest('id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Display label for the lead status.
     */
    public function statusLabel(): string
    {
        return match (strtolower(trim((string) $this->status))) {
            'rejected', 'revision req.', 'revision req', 'revision required' => 'Revision Req.',
            'pending', 'pending approval' => 'Pending Approval',
            'draft' => 'Draft',
            'proposal' => 'Proposal',
            'new' => 'New',
            'opened' => 'Opened',
            'contacted' => 'Contacted',
            'negotiation' => 'Negotiation',
            'won', 'awarded' => 'Won',
            'closed', 'sent' => 'Closed',
            'lost' => 'Lost',
            default => ucwords($this->status),
        };
    }

    /**
     * Pill tone for the lead status (matches the .pill-* classes).
     */
    public function statusTone(): string
    {
        return match (strtolower(trim((string) $this->status))) {
            'new' => 'green',
            'opened' => 'blue',
            'contacted' => 'blue',
            'draft', 'proposal' => 'amber',
            'pending', 'pending approval' => 'purple',
            'approved' => 'green',
            'rejected', 'revision req.', 'revision req', 'revision required' => 'red',
            'negotiation' => 'purple',
            'sent', 'closed' => 'gray',
            'won', 'awarded' => 'primary',
            'lost' => 'red',
            default => 'gray',
        };
    }

    /**
     * Mark the lead as Opened if opened by an engineer and created by an estimation user while in New status.
     */
    public function markOpenedByEngineer(User $user): bool
    {
        if ($user->isEngineer() && strtolower((string) $this->status) === 'new') {
            $creator = $this->createdBy;
            if ($creator && $creator->isEstimation()) {
                $this->update(['status' => 'Opened']);

                $this->activities()->create([
                    'user_id' => $user->id,
                    'kind' => 'status',
                    'text' => "Lead opened by assigned engineer {$user->name}",
                ]);

                AuditService::log(
                    'status_change',
                    $this,
                    "Lead {$this->lead_number} status changed from New to Opened upon view by engineer {$user->name}"
                );

                return true;
            }
        }

        return false;
    }

    /**
     * Whether this lead is in a Closed state.
     */
    public function isClosed(): bool
    {
        return in_array(strtolower(trim((string) $this->status)), ['closed', 'sent'], true)
            || strtolower(trim((string) $this->stage)) === 'closed';
    }

    /**
     * Whether a brand-new quotation can still be started directly from this lead
     * (false once any quotation exists on the lead or the lead is sent/awarded/closed/lost).
     */
    public function canCreateQuotation(): bool
    {
        if (in_array($this->stage, ['sent', 'awarded', 'project', 'lost', 'closed'], true) || $this->isClosed()) {
            return false;
        }

        if ($this->relationLoaded('quotations')) {
            return $this->quotations->isEmpty();
        }

        if ($this->relationLoaded('latestQuotation') && $this->latestQuotation !== null) {
            return false;
        }

        if (array_key_exists('has_existing_quotation', $this->attributes)) {
            return ! (bool) $this->attributes['has_existing_quotation'];
        }

        return ! $this->quotations()->exists();
    }

    /**
     * Display name for the department slug.
     */
    public function departmentLabel(): string
    {
        return match ($this->department) {
            'construction' => 'Construction',
            'interior' => 'Interior & Fit-Out',
            'renovation' => 'Renovation',
            'mep' => 'MEP Works',
            default => ucfirst((string) $this->department) ?: '—',
        };
    }

    /**
     * Icon and pill tone for the lead source.
     *
     * @return array{0: string, 1: string}
     */
    public function sourceStyle(): array
    {
        return match ($this->source) {
            'Gmail', 'Email' => ['mail', 'red'],
            'Domain Email (Info)' => ['mail', 'pink'],
            'Client Portal' => ['briefcase', 'green'],
            'Phone Call', 'Phone' => ['phone', 'amber'],
            'Direct Person', 'Referral' => ['user', 'green'],
            'Social Media' => ['share', 'purple'],
            'Website' => ['globe', 'blue'],
            'Exhibition' => ['award', 'pink'],
            default => ['info', 'gray'],
        };
    }
}
