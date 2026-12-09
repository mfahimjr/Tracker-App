<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An offer of an account to one email address (spec 23). Only the SHA-256 hash
 * of the token is stored; the plain token goes in the email alone.
 */
class Invitation extends Model
{
    protected $fillable = ['email', 'name', 'role', 'token_hash', 'invited_by', 'sent_at', 'expires_at', 'accepted_at', 'revoked_at', 'user_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function status(): InvitationStatus
    {
        return match (true) {
            $this->accepted_at !== null => InvitationStatus::Accepted,
            $this->revoked_at !== null => InvitationStatus::Revoked,
            $this->expires_at->isPast() => InvitationStatus::Expired,
            default => InvitationStatus::Pending,
        };
    }

    /** Not accepted and not revoked: Pending or Expired. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Give the invitation a fresh token and expiry. Returns the plain token, which the caller emails.
     */
    public function issueToken(): string
    {
        $token = Str::random(64); // 64 chars from random_bytes, well over 32 bytes of entropy (spec 23.9)
        $this->forceFill([
            'token_hash' => self::hashToken($token),
            'sent_at' => now(),
            'expires_at' => now()->addHours((int) config('auth.invitation_expire_hours')),
        ]);

        return $token;
    }

    /** The Pending invitation with this plain token, if any. */
    public static function findPending(string $token): ?self
    {
        $invitation = self::query()->open()->where('token_hash', self::hashToken($token))->first();

        return $invitation?->status() === InvitationStatus::Pending ? $invitation : null;
    }
}
