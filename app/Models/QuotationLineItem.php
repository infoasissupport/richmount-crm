<?php

namespace App\Models;

use App\Support\RichText;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLineItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'quotation_id',
        'sort_order',
        // null/'item' (row with qty / unit / rate), 'section' (heading row, e.g. PRELIMINARIES),
        // 'subdesc' (extra description under an item), 'note' (description-only row across the whole table)
        'type',
        'pricing', // item rows: 'priced' (counts in the total), 'included' or 'excluded' (shown as text, no amount)
        'hide_pricing', // included / excluded rows: print one "Included" / "Excluded" cell instead of qty, unit, rate
        'description',
        'quantity',
        'unit',
        'unit_price',
        'total_amount',
        'manual_amount', // total_amount was typed by an approver instead of qty × rate
        'photo_path',
        'photos',
        'photo_captions',
    ];

    /** Unit suggestions in the builder's unit dropdown (any other unit can still be typed). */
    /** Units offered in the builder's Unit dropdown (M² / M³ use real superscript characters, so they print as such). */
    public const UNITS = ['Nos', 'Sqm', 'M²', 'Lsm', 'M³'];

    /** Pricing modes of an item row. */
    public const PRICING = ['priced', 'included', 'excluded'];

    protected function casts(): array
    {
        return [
            'photos' => 'array', // up to 3 paths on the public disk (quotation_photos/...)
            'photo_captions' => 'array', // optional caption per photo, same order as photos
            'hide_pricing' => 'boolean',
            'manual_amount' => 'boolean',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function isNote(): bool
    {
        return $this->type === 'note';
    }

    /** An item row that is listed as Included / Excluded rather than priced. */
    public function isUnpriced(): bool
    {
        return in_array($this->pricing, ['included', 'excluded'], true);
    }

    /** Caption for the photo at $index, or null. */
    public function photoCaption(int $index): ?string
    {
        $caption = trim((string) ($this->photo_captions[$index] ?? ''));

        return $caption !== '' ? $caption : null;
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function isSection(): bool
    {
        return $this->type === 'section';
    }

    public function isSubDesc(): bool
    {
        return $this->type === 'subdesc';
    }

    /**
     * The builder's rich text editor sends HTML; only bold / italic / underline / colours are kept
     * (App\Support\RichText), on every save path (create, update, autosave, clone).
     */
    protected function description(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => RichText::clean($value));
    }
}
