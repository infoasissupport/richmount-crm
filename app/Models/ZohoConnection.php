<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZohoConnection extends Model
{
    protected $fillable = [
        'client_id',
        'client_secret',
        'access_token',
        'refresh_token',
        'api_domain',
        'accounts_server',
        'organization_id',
        'organization_name',
        'organizations',
        'token_expires_at',
        'connected_by_id',
    ];

    protected $hidden = [
        'client_secret',
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'organizations' => 'array',
        'token_expires_at' => 'datetime',
    ];

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_id');
    }

    public function hasTokens(): bool
    {
        return ! empty($this->access_token) || ! empty($this->refresh_token);
    }
}
