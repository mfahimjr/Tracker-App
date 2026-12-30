<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An integration call outcome (tracker-2-phase4-integrations, requirement 8.2). The error is short and has no secrets. */
class IntegrationRun extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['name', 'outcome', 'error'];
}
