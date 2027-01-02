<?php

namespace App\Models;

use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Quotation types (the builder's selector), each with its own PDF layout in quotations.pdf.standard.
     *
     * @var array<string, string>
     */
    /** How a quotation was shared with the customer (Send Quotation popup's Mode of Share). */
    public const SHARE_MODES = ['Gmail', 'Domain Email (Info)', 'Client Portal', 'Tender Submission (Physical)', 'WhatsApp'];

    /** UAE Emirate choices offered for client_address in the Quotation Builder. */
    public const CLIENT_ADDRESSES = [
        'Dubai, UAE',
        'Abu Dhabi, UAE',
        'Sharjah, UAE',
        'Ajman, UAE',
        'Ras Al Khaimah, UAE',
        'Fujairah, UAE',
        'Umm Al Quwain, UAE',
    ];

    public const TYPES = [
        'simple' => 'Simple Quotation',
        'multiple' => 'Multiple Items Quotation',
        'section' => 'Section-Based Detailed Quotation',
    ];

    /**
     * New quotations start with the type matching their branch's format (Branches page): the company's
     * reference formats are 1 = section-based, 2 = multiple items, 3 = simple.
     */
    public static function defaultTypeForBranch(?Branch $branch): string
    {
        return match ($branch?->quote_format) {
            'format_2' => 'multiple',
            'format_3' => 'simple',
            default => 'section',
        };
    }

    /** Terms & Conditions a new quotation starts with (the company's standard clauses). */
    public const DEFAULT_TERMS = "1. All Permits & Approvals mentioned will be taken by Rich Mount & all others should be arranged by the Client.\n"
        ."2. Electricity, Storage & Water source to be provided by Client.\n"
        ."3. Quotation validity up to 30 days.\n"
        ."4. No Retention to be withheld. All items remain the property of Rich Mount until paid in full.\n"
        ."5. The price mentioned in the proposal is for the whole project. Price may vary in case of part work.\n"
        ."6. Commencement: Work starts immediately after getting the confirmation.\n"
        .'7. Project Completion Period: Immediately after all approvals and permits.';

    /** Payment Terms a new quotation starts with. */
    public const DEFAULT_PAYMENT_TERMS = "1. 50% Advance against security cheque and balance after completion of work.\n"
        ."2. All invoices will be charged 5% VAT as per UAE law.\n"
        .'3. Payment Cheque or Bank Payee to: RICH MOUNT CONTRACTING & INTERIORS L.L.C.';

    /**
     * Client details, quote details and point of contact a new quotation for $lead starts with:
     * the lead's company, PR number and subject, its branch's emirate, and its assigned engineer.
     *
     * @return array<string, string|null>
     */
    public static function defaultsForLead(Lead $lead): array
    {
        $engineer = $lead->assignedEngineer;

        return [
            'quote_type' => static::defaultTypeForBranch($lead->branch),
            'client_company' => $lead->company_name,
            'client_address' => 'Dubai, UAE',
            'pr_number' => $lead->rfq_number,
            'site_visited_by' => $engineer?->name,
            'project_title' => $lead->subject,
            'terms_conditions' => static::DEFAULT_TERMS,
            'payment_terms' => static::DEFAULT_PAYMENT_TERMS,
            'poc_name' => $engineer?->name,
            'poc_position' => $engineer ? 'Project Engineer' : null,
            'poc_phone' => $engineer?->phone,
        ];
    }

    /** The quotation's type, or the branch default for quotations saved before types existed. */
    public function resolvedType(): string
    {
        return array_key_exists((string) $this->quote_type, static::TYPES)
            ? $this->quote_type
            : static::defaultTypeForBranch($this->branch);
    }

    protected $fillable = [
        'quote_number',
        'lead_id',
        'branch_id',
        'prepared_by_id',
        'approved_by_id',
        'quote_date',
        'validity_days',
        'output_type',
        'quote_type',
        'client_company',
        'client_address',
        'pr_number',
        'site_visited_by',
        'project_title',
        'status',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'taxable_amount',
        'vat_rate',
        'vat_amount',
        'grand_total',
        'technical_description',
        'terms_conditions',
        'payment_terms',
        'poc_name',
        'poc_position',
        'poc_phone',
        'internal_notes',
        'rejection_reason',
        'auto_saved_at',
        'award_date',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date',
            'award_date' => 'date',
            'auto_saved_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'vat_rate' => 'decimal:4',
            'vat_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /**
     * Numbered clause lines ("1. …" / "1) …") count 1, 2, 3… in order, so a clause removed from the middle
     * never leaves a gap in the printed quotation. Unnumbered lines are left as they are.
     */
    public static function renumberClauses(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $next = 0;

        return preg_replace_callback('/^(\h*)\d+([.)])/m', function (array $match) use (&$next): string {
            $next++;

            return $match[1].$next.$match[2];
        }, $text);
    }

    protected function termsConditions(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::renumberClauses($value));
    }

    protected function paymentTerms(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::renumberClauses($value));
    }

    /**
     * Scope accessible quotations by user role.
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isAccountant()) {
            return $query->whereIn('status', ['approved', 'awarded']);
        }

        if ($user->isEstimation()) {
            return $user->all_branches
                ? $query
                : $query->where('branch_id', $user->branch_id);
        }

        if ($user->isEngineer()) {
            return $query->where(function ($q) use ($user) {
                $q->where('prepared_by_id', $user->id)
                    ->orWhereHas('lead', fn ($lq) => $lq->where('assigned_engineer_id', $user->id));
            });
        }

        if ($user->can('quotes.view')) {
            return $user->all_branches
                ? $query
                : $query->where('branch_id', $user->branch_id);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Only each lead's latest quotation: newest created_at, the higher id breaking ties (ids follow insert order).
     * The choice is made across all of the lead's (non-deleted) quotations before any other filter, so every
     * field shown — number, total, date, status — comes from that one record. Quote numbers are not used:
     * revisions keep their number (…_R1) and clones take the next free one.
     */
    public function scopeLatestPerLead(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('id'), function ($latest) {
            $latest->select('q2.id')
                ->from('quotations as q2')
                ->whereColumn('q2.lead_id', 'quotations.lead_id')
                ->whereNull('q2.deleted_at')
                ->orderByDesc('q2.created_at')
                ->orderByDesc('q2.id')
                ->limit(1);
        });
    }

    /**
     * Human-friendly identifier when the quotation hasn't been sent (and thus has no quote_number yet).
     */
    public function displayNumber(string $fallback = 'Draft'): string
    {
        return $this->quote_number ?: $fallback;
    }

    /**
     * Generate sequential quotation number (e.g. RMC-QTN-1001-27), collision-safe across drafts/revisions.
     */
    public static function nextQuoteNumber(?int $branchId = null): string
    {
        return DocumentNumber::next(static::class, 'quote_number', 'QTN', $branchId);
    }

    /**
     * Recalculate quotation subtotal, discount, tax, and total.
     */
    public function recalculateTotals(): void
    {
        $this->updateQuietly($this->totalsFor((float) $this->lineItems()->sum('total_amount')));
    }

    /**
     * Subtotal, discount, taxable amount, VAT and grand total for a line item subtotal, without saving
     * (also used by the builder's live PDF preview of an unsaved quotation).
     *
     * @return array{subtotal: float, discount_amount: float, taxable_amount: float, vat_amount: float, grand_total: float}
     */
    public function totalsFor(float $subtotal): array
    {
        $discountAmount = $this->discount_type === 'pct'
            ? round($subtotal * ((float) $this->discount_value / 100), 2)
            : min($subtotal, (float) $this->discount_value);

        $taxable = max(0, $subtotal - $discountAmount);
        $vat = round($taxable * (float) $this->vat_rate, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'taxable_amount' => $taxable,
            'vat_amount' => $vat,
            'grand_total' => round($taxable + $vat, 2),
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(QuotationLineItem::class)->orderBy('sort_order');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(QuotationAttachment::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(QuotationHistory::class)->latest()->latest('id');
    }

    public function project(): HasOne
    {
        return $this->hasOne(Project::class);
    }

    /**
     * Human readable quotation status label.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Pending Approval',
            'rejected' => 'Revision Req.',
            'draft' => 'Draft',
            'approved' => 'Approved',
            'sent' => 'Sent',
            'awarded' => 'Awarded',
            default => ucfirst((string) ($this->status ?: 'Draft')),
        };
    }

    /**
     * Pill color tone for the status, a different color for each; used everywhere a quotation status is shown.
     */
    public function statusTone(): string
    {
        return match ($this->status) {
            'draft' => 'amber',
            'pending' => 'purple',
            'approved' => 'blue',
            'rejected' => 'red',
            'sent' => 'teal',
            'awarded' => 'green',
            default => 'gray',
        };
    }

    /**
     * "UAE DIRHAMS ONE THOUSAND ... AND FIFTY FILS ONLY" for the quotation document
     * (same wording as the builder preview's amountWords()).
     */
    public static function amountInWords(float $amount): string
    {
        $cents = (int) round($amount * 100);
        $aed = intdiv($cents, 100);
        $fils = $cents % 100;

        return 'UAE DIRHAMS '.($aed ? self::numberWords($aed) : 'ZERO')
            .($fils ? ' AND '.self::numberWords($fils).' FILS' : '').' ONLY';
    }

    protected static function numberWords(int $n): string
    {
        $ones = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN', 'ELEVEN', 'TWELVE',
            'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
        $tens = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];

        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? ' '.$ones[$n % 10] : '');
        }
        if ($n < 1000) {
            return $ones[intdiv($n, 100)].' HUNDRED'.($n % 100 ? ' AND '.self::numberWords($n % 100) : '');
        }
        foreach ([[1_000_000_000, 'BILLION'], [1_000_000, 'MILLION'], [1_000, 'THOUSAND']] as [$value, $word]) {
            if ($n >= $value) {
                $rest = $n % $value;

                return self::numberWords(intdiv($n, $value)).' '.$word
                    .($rest ? ($rest < 100 ? ' AND ' : ' ').self::numberWords($rest) : '');
            }
        }

        return '';
    }
}
