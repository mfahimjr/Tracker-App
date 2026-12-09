<?php

namespace App\Http\Requests;

use App\Models\LeaveRequest;

/**
 * Availability uses the same date-range rules as the leave calendar (requirement 9.2).
 * Spec 9.8: the Manager-only check runs here, before validation, so Staff always get 403
 * instead of a 422 for a missing or bad range.
 */
class LeaveAvailabilityRequest extends LeaveCalendarRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAvailability', LeaveRequest::class);
    }
}
