<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved, company-wide set of quotation clauses: Terms & Conditions or Payment Terms (one clause per line).
 */
class QuotationTemplate extends Model
{
    use HasFactory;

    public const KINDS = ['terms', 'payment'];

    protected $fillable = [
        'kind',
        'name',
        'body',
        'created_by_id',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
