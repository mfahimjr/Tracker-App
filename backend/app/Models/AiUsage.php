<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One AI request: who, which feature, tokens, time and outcome. Never content (requirement 9.3). */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_usage';

    protected $fillable = ['user_id', 'feature', 'mode', 'tokens_in', 'tokens_out', 'duration_ms', 'outcome'];

    protected function casts(): array
    {
        return ['tokens_in' => 'integer', 'tokens_out' => 'integer', 'duration_ms' => 'integer'];
    }
}
