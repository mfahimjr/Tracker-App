<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class CostingScenario extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'project_id', 'lines', 'contingency_pct', 'target_margin_pct', 'quoted_price_sen', 'total_cost_sen', 'recommended_price_sen', 'notes', 'created_by'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'project_id', 'total_cost_sen', 'quoted_price_sen'])->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'contingency_pct' => 'decimal:2',
            'target_margin_pct' => 'decimal:2',
            'quoted_price_sen' => 'integer',
            'total_cost_sen' => 'integer',
            'recommended_price_sen' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
