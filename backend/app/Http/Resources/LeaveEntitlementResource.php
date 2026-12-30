<?php

namespace App\Http\Resources;

use App\Enums\LeaveType;
use App\Models\LeaveEntitlement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entitlement row for the Manager index view. Wraps either a persisted LeaveEntitlement or a plain
 * array for a default-filled row (not persisted), so values are read with data_get. The caller may
 * attach `used`, `pending` and `user_name` (model attributes or array keys); `remaining` is then derived.
 *
 * @property LeaveEntitlement|array{user_id: int, year: int, type: LeaveType|string, days: float|string, used?: float, pending?: float, user_name?: string} $resource
 */
class LeaveEntitlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = data_get($this->resource, 'type');
        $days = (float) data_get($this->resource, 'days');
        $used = data_get($this->resource, 'used');
        $pending = data_get($this->resource, 'pending');
        $hasUsage = $used !== null && $pending !== null;

        return [
            'user_id' => (int) data_get($this->resource, 'user_id'),
            'user_name' => data_get($this->resource, 'user_name'),
            'year' => (int) data_get($this->resource, 'year'),
            'type' => $type instanceof LeaveType ? $type->value : $type,
            'days' => $days,
            'used' => $hasUsage ? (float) $used : null,
            'pending' => $hasUsage ? (float) $pending : null,
            'remaining' => $hasUsage ? round($days - (float) $used - (float) $pending, 1) : null,
            // True when no row is stored and the Default_Entitlement is shown.
            'is_default' => ! ($this->resource instanceof LeaveEntitlement),
        ];
    }
}
