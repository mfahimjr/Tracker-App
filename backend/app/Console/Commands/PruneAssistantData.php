<?php

namespace App\Console\Commands;

use App\Models\AssistantConversation;
use App\Models\AssistantProposal;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:prune')]
#[Description('Delete Assistant conversations older than the retention period and expired suggestions')]
class PruneAssistantData extends Command
{
    /** tracker-2-phase4-ai, requirement 5.5: conversations are kept 90 days from their last message. */
    public function handle(): int
    {
        $cutoff = now()->subDays((int) config('ai.assistant.retention_days'));
        $conversations = AssistantConversation::query()->where('updated_at', '<', $cutoff)->delete();
        // Unused suggestions past expiry, and any suggestion older than the retention period.
        $proposals = AssistantProposal::query()
            ->where(fn ($q) => $q->where('status', 'open')->where('expires_at', '<', now()->subDay()))
            ->orWhere('created_at', '<', $cutoff)
            ->delete();
        $this->info("Deleted {$conversations} conversation(s) and {$proposals} suggestion(s).");

        return self::SUCCESS;
    }
}
