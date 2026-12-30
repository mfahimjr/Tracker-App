<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssistantMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['conversation_id', 'role', 'content', 'citations', 'demo'];

    protected function casts(): array
    {
        return ['citations' => 'array', 'demo' => 'boolean'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'conversation_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(AssistantProposal::class, 'message_id');
    }
}
