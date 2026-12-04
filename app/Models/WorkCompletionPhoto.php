<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One site photo on a Work Completion Report. position: photo (plain grid) | before | after;
 * before/after photos sharing a pair_index are printed side by side.
 */
class WorkCompletionPhoto extends Model
{
    protected $fillable = [
        'work_completion_certificate_id',
        'file_path',
        'position',
        'pair_index',
        'caption',
        'sort_order',
    ];

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(WorkCompletionCertificate::class, 'work_completion_certificate_id');
    }
}
