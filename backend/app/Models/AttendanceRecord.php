<?php

namespace App\Models;

use App\Enums\LocationVerification;
use App\Enums\WorkPlace;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'place', 'work_location_id', 'site_name', 'clock_in_at', 'clock_out_at',
        'latitude', 'longitude', 'accuracy_m', 'distance_m', 'map_link', 'verification',
        'review_note', 'reviewed_by', 'reviewed_at',
        'address', 'state', 'district', 'geocoded_at', 'geocode_source',
    ];

    protected function casts(): array
    {
        return [
            'place' => WorkPlace::class,
            'verification' => LocationVerification::class,
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'geocoded_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** CEO and Admin see the team. Staff see their own history. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasAnyRole(['CEO', 'Admin']) ? $query : $query->where('user_id', $user->id);
    }

    /** Anything other than Verified that nobody has reviewed yet. */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('verification', '!=', LocationVerification::Verified->value)->whereNull('reviewed_at');
    }
}
