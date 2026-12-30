<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A configured office or client site with a geofence radius in metres. */
class WorkLocation extends Model
{
    public const DEFAULT_RADIUS_M = 200;

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'radius_m', 'is_office', 'is_active', 'state', 'district'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_m' => 'integer',
            'is_office' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
