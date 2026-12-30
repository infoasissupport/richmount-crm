<?php

namespace App\Models;

use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier in the Accounts vendor list. An expense linked to a vendor takes its name, TRN and address from here.
 */
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    protected $fillable = [
        'zoho_contact_id',
        'name',
        'trn',
        'address',
        'created_by_id',
    ];

    /**
     * Format vendor name with optional TRN: "Al Futtaim L.L C (TRN: xxxxx)".
     */
    public function displayLabel(): string
    {
        $trn = trim((string) $this->trn);

        return $trn !== '' ? "{$this->name} (TRN: {$trn})" : $this->name;
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
