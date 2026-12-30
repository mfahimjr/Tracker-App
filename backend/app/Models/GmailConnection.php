<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's grant to send mail through Gmail (tracker-2-phase4-integrations, requirement 6.5). Tokens are
 * encrypted at rest and hidden from serialisation; they never leave the server.
 */
class GmailConnection extends Model
{
    protected $fillable = ['user_id', 'google_email', 'access_token', 'refresh_token', 'expires_at', 'scopes', 'status', 'simulated'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'simulated' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
