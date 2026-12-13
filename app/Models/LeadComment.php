<?php

namespace App\Models;

use Database\Factories\LeadCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note or comment added to a lead by its project engineer, shown to everyone who can open the lead.
 */
class LeadComment extends Model
{
    /** @use HasFactory<LeadCommentFactory> */
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'user_id',
        'body',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
