<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    /**
     * Who owns the vehicle, chosen when it is added.
     *
     * @var array<string, string>
     */
    public const OWNERSHIPS = [
        'company' => 'Company Vehicle',
        'non_company' => 'Non-Company Vehicle',
    ];

    protected $fillable = [
        'name',
        'registration_number',
        'ownership',
        'make_model',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['display_label'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function ownershipLabel(): string
    {
        return self::OWNERSHIPS[$this->ownership] ?? self::OWNERSHIPS['company'];
    }

    /**
     * The vehicle number with its ownership, e.g. "DXB AA 87910 (Non-Company Vehicle)".
     */
    protected function displayLabel(): Attribute
    {
        return Attribute::get(fn (): string => "{$this->registration_number} ({$this->ownershipLabel()})");
    }
}
