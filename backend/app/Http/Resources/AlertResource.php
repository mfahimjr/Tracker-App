<?php

namespace App\Http\Resources;

use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * tracker-2-phase4-integrations, requirement 5.3. Text is plain; `demo` alerts are labelled by the Frontend.
 *
 * @mixin Alert
 */
class AlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $utc = fn ($t) => $t?->utc()->format('Y-m-d\TH:i:s\Z');

        return [
            'id' => $this->id,
            'type' => $this->type,
            'severity' => $this->severity,
            'title' => $this->title,
            'body' => $this->body,
            'areas' => $this->areas ?? [],
            'source' => $this->source,
            'source_url' => $this->source_url,
            'demo' => $this->demo,
            'issued_at' => $utc($this->issued_at),
            'expires_at' => $utc($this->expires_at),
            'active' => $this->resource->isActive(),
        ];
    }
}
