<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved, company-wide "Point of Contact" printed at the end of a quotation.
 */
class QuotationContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'position',
        'phone',
        'created_by_id',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
