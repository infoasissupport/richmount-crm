<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    /**
     * The vehicle's type, chosen when it is added.
     *
     * @var array<string, string>
     */
    public const OWNERSHIPS = [
        'company' => 'Company Vehicles',
        'non_company' => 'Non Company Vehicles',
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

    /**
     * The vehicle number with its make / model (or its name when that is blank), e.g. "DD 58759 - NISSAN NAVARA".
     */
    protected function displayLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $description = trim(ltrim((string) ($this->make_model ?: $this->name), " \t-"));

            return $description && $description !== $this->registration_number
                ? "{$this->registration_number} - {$description}"
                : $this->registration_number;
        });
    }
}
