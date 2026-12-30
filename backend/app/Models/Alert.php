<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A weather warning or flood notice (tracker-2-phase4-integrations, requirement 3.2). Text is plain. */
class Alert extends Model
{
    public const SEVERITIES = ['info', 'watch', 'warning', 'danger'];

    protected $fillable = ['source', 'external_id', 'type', 'severity', 'title', 'body', 'areas', 'issued_at', 'expires_at', 'source_url', 'demo', 'expired_at'];

    protected function casts(): array
    {
        return ['areas' => 'array', 'issued_at' => 'datetime', 'expires_at' => 'datetime', 'expired_at' => 'datetime', 'demo' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('expired_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Alerts whose areas include any of the given states.
     *
     * @param  list<string>  $states
     */
    public function scopeForStates(Builder $query, array $states): Builder
    {
        return $query->where(function (Builder $q) use ($states) {
            foreach ($states as $state) {
                $q->orWhereJsonContains('areas', $state);
            }
            if ($states === []) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public function isActive(): bool
    {
        return $this->expired_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
