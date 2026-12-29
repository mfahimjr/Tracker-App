<?php

namespace App\Jobs;

use App\Models\AssistantProposal;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Ai\AiManager;
use App\Support\Ai\AiProvider;
use App\Support\Ai\AiUnavailable;
use App\Support\Ai\Prompts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Summary, decisions and action point suggestions from a meeting transcript (tracker-2-phase4-ai,
 * requirements 8.5 to 8.7 and 8.10). Action points become Proposals for the person who asked; no action item
 * exists until they confirm one. The transcript is never changed, and a failure keeps it for a retry.
 */
class SummariseMeeting implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    /** Meeting suggestions stay open for a week, since people review notes later than a chat reply. */
    private const PROPOSAL_DAYS = 7;

    public function __construct(public readonly int $meetingId, public readonly int $userId) {}

    public function handle(AiManager $ai): void
    {
        $meeting = Meeting::query()->find($this->meetingId);
        $user = User::query()->find($this->userId);
        if ($meeting === null || $user === null || blank($meeting->transcript)) {
            return;
        }
        $meeting->forceFill(['summary_status' => 'running'])->save();

        try {
            $result = $ai->call($user, 'meeting_summary', fn (AiProvider $p) => $p->complete(
                Prompts::meetingSummary(),
                [['role' => 'user', 'content' => Prompts::data('transcript', (string) $meeting->transcript)]],
                [],
                ['feature' => 'meeting_summary', 'json_schema' => Prompts::meetingSchema(), 'max_tokens' => 4096],
            ));
        } catch (AiUnavailable $e) {
            $meeting->forceFill(['summary_status' => 'failed', 'summary_error' => mb_substr($e->getMessage(), 0, 200)])->save();

            return;
        }

        $data = json_decode($result->text, true);
        if (! is_array($data) || ! is_string($data['summary'] ?? null)) {
            $meeting->forceFill(['summary_status' => 'failed', 'summary_error' => 'The AI returned a summary that could not be read. Try again.'])->save();

            return;
        }

        $meeting->proposals()->where('user_id', $user->id)->where('status', 'open')->update(['status' => 'dismissed']);
        foreach (array_slice((array) ($data['action_points'] ?? []), 0, 10) as $point) {
            $text = is_array($point) ? trim((string) ($point['text'] ?? '')) : '';
            if ($text === '') {
                continue;
            }
            $due = is_array($point) && is_string($point['due'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $point['due']) ? $point['due'] : null;
            AssistantProposal::create([
                'user_id' => $user->id,
                'meeting_id' => $meeting->id,
                'type' => 'create_action_item',
                'params' => array_filter([
                    'project_id' => $meeting->project_id,
                    'text' => mb_substr($text, 0, 500),
                    'due' => $due,
                    'owner_hint' => is_array($point) && is_string($point['owner_hint'] ?? null) ? mb_substr($point['owner_hint'], 0, 100) : null,
                ], fn ($v) => $v !== null),
                'status' => 'open',
                'expires_at' => now()->addDays(self::PROPOSAL_DAYS),
            ]);
        }

        $meeting->forceFill([
            'summary' => mb_substr($data['summary'], 0, 20000),
            'decisions' => array_values(array_filter(array_map(fn ($d) => is_string($d) ? mb_substr($d, 0, 500) : null, (array) ($data['decisions'] ?? [])))),
            'summary_status' => 'done',
            'summary_error' => null,
            'summary_demo' => $result->demo,
            'status' => 'completed',
        ])->save();
    }

    public function failed(?Throwable $e): void
    {
        Meeting::query()->whereKey($this->meetingId)->update(['summary_status' => 'failed', 'summary_error' => 'Summarising failed. Try again.']);
    }
}
