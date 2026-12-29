<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'short_name',
        'code',
        'number_prefix',
        'country',
        'quote_format',
        'trn_number',
        'address',
        'phone',
        'email',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to only active branches.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Users belonging to this branch.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Prefix used for sequential document numbers (e.g. RMC, RMW, RMA).
     */
    public function documentPrefix(): string
    {
        $raw = trim((string) ($this->number_prefix ?: $this->code));
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $raw));

        return $clean !== '' ? $clean : 'RMC';
    }

    /**
     * Engineers assigned to this branch.
     */
    public function engineers(): HasMany
    {
        return $this->hasMany(User::class)->where('role_name', 'engineer');
    }
}
