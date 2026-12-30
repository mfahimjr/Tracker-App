<?php

namespace App\Http\Resources;

use App\Models\AttendanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches AttendanceDto in frontend/src/api/attendance.ts. Timestamps are UTC ISO 8601;
 * the browser formats them in the display timezone.
 *
 * @mixin AttendanceRecord
 */
class AttendanceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'place' => $this->place->value,
            'site' => $this->workLocation?->name ?? $this->site_name,
            'work_location_id' => $this->work_location_id,
            'clock_in_at' => $this->clock_in_at->toIso8601ZuluString(),
            'clock_out_at' => $this->clock_out_at?->toIso8601ZuluString(),
            'duration_seconds' => $this->clock_out_at
                ? (int) $this->clock_in_at->diffInSeconds($this->clock_out_at)
                : null,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy_m' => $this->accuracy_m,
            'distance_m' => $this->distance_m,
            'radius_m' => $this->workLocation?->radius_m,
            'map_link' => $this->map_link,
            'verification' => $this->verification->value,
            // tracker-2-phase4-integrations 2.4, 2.5: informational only. The list already limits records to
            // their owner and Managers; state and district are for Managers.
            'address' => $this->address,
            'geocode_source' => $this->geocode_source,
            'state' => $this->when($request->user()?->hasAnyRole(['CEO', 'Admin']) ?? false, $this->state),
            'district' => $this->when($request->user()?->hasAnyRole(['CEO', 'Admin']) ?? false, $this->district),
            'review' => $this->reviewed_at ? [
                'by' => $this->reviewer?->name,
                'at' => $this->reviewed_at->toIso8601ZuluString(),
                'note' => $this->review_note,
            ] : null,
        ];
    }
}
