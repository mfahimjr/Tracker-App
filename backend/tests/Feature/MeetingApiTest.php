<?php

namespace Tests\Feature;

use App\Models\AssistantProposal;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Ai\AiManager;
use App\Support\Ai\AiResult;
use App\Support\Ai\AiUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\ScriptedAiProvider;
use Tests\TestCase;

// tracker-2-phase4-ai, requirement 8.
class MeetingApiTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private const TRANSCRIPT = 'Aina opened the kickoff. We agreed to launch the beta in March. Ravi will draft the onboarding guide by Friday. The budget was approved by the board. Everyone thanked the team.';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function accepted(string $role): User
    {
        $user = $this->userWithRole($role);
        $user->forceFill(['ai_notice_accepted_at' => now()])->save();

        return $user;
    }

    private function create(User $user, array $extra = [])
    {
        return $this->actingAs($user)->postJson('/api/v1/meetings', $extra + ['title' => 'Kickoff', 'starts_at' => '2027-01-10T10:00']);
    }

    public function test_creator_attendees_and_managers_read_others_do_not(): void
    {
        $creator = $this->userWithRole('Staff');
        $attendee = $this->userWithRole('Staff');
        $outsider = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');

        $id = $this->create($creator, ['attendee_user_ids' => [$attendee->id], 'ends_at' => '2027-01-10T11:00'])->assertCreated()
            ->assertJsonPath('data.starts_at', '2027-01-10T02:00:00Z')->assertJsonPath('data.attendees.0.id', $attendee->id)->json('data.id');

        $this->actingAs($attendee)->getJson("/api/v1/meetings/{$id}")->assertOk()->assertJsonPath('data.can.update', false);
        $this->actingAs($admin)->getJson("/api/v1/meetings/{$id}")->assertOk()->assertJsonPath('data.can.update', true);
        $this->actingAs($outsider)->getJson("/api/v1/meetings/{$id}")->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/meetings')->assertJsonCount(0, 'data');
        $this->actingAs($attendee)->patchJson("/api/v1/meetings/{$id}", ['title' => 'Changed'])->assertForbidden();
        $this->actingAs($creator)->patchJson("/api/v1/meetings/{$id}", ['title' => 'Changed'])->assertOk()->assertJsonPath('data.title', 'Changed');
    }

    public function test_validation_of_times_and_projects(): void
    {
        $staff = $this->userWithRole('Staff');
        $hidden = Project::factory()->create();

        $this->create($staff, ['ends_at' => '2027-01-10T09:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->create($staff, ['starts_at' => 'tomorrow'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->create($staff, ['project_id' => $hidden->id])->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }

    public function test_meetings_appear_on_the_calendar_and_in_search_for_readers_only(): void
    {
        $creator = $this->userWithRole('Staff');
        $outsider = $this->userWithRole('Staff');
        $this->create($creator, ['title' => 'Budget review'])->assertCreated();

        $range = '/api/v1/calendar?from=2027-01-01&to=2027-01-31';
        $this->assertContains('meeting', array_column($this->actingAs($creator)->getJson($range)->json('data'), 'type'));
        $this->assertNotContains('meeting', array_column($this->actingAs($outsider)->getJson($range)->json('data'), 'type'));
        $this->actingAs($creator)->getJson('/api/v1/search?q=budget')->assertJsonPath('data.meetings.0.title', 'Budget review');
        $this->actingAs($outsider)->getJson('/api/v1/search?q=budget')->assertJsonCount(0, 'data.meetings');
    }

    public function test_demo_summary_gives_decisions_and_action_point_suggestions(): void
    {
        $owner = $this->accepted('Admin');
        $project = Project::factory()->create(['owner_id' => $owner->id]);
        $id = $this->create($owner, ['project_id' => $project->id, 'transcript' => self::TRANSCRIPT])->json('data.id');

        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertAccepted();

        $meeting = $this->actingAs($owner)->getJson("/api/v1/meetings/{$id}")->assertOk()
            ->assertJsonPath('data.summary_status', 'done')->assertJsonPath('data.summary_demo', true)->assertJsonPath('data.status', 'completed');
        $this->assertContains('We agreed to launch the beta in March.', $meeting->json('data.decisions'));
        $this->assertStringNotContainsString('<data', json_encode($meeting->json('data.decisions')).$meeting->json('data.summary'));
        $this->assertStringStartsWith('Aina opened the kickoff.', $meeting->json('data.summary'));
        $this->assertSame(self::TRANSCRIPT, $meeting->json('data.transcript'));
        $proposal = collect($meeting->json('data.proposals'))->firstWhere('params.text', 'Ravi will draft the onboarding guide by Friday.');
        $this->assertNotNull($proposal);
        $this->assertSame(0, Task::count());

        $this->actingAs($owner)->postJson("/api/v1/assistant/proposals/{$proposal['id']}/confirm")->assertOk()->assertJsonPath('result.kind', 'task');
        $this->assertSame($project->id, Task::sole()->project_id);
    }

    public function test_summarise_needs_a_transcript_rights_and_ai(): void
    {
        $owner = $this->accepted('Staff');
        $attendee = $this->accepted('Staff');
        $id = $this->create($owner, ['attendee_user_ids' => [$attendee->id]])->json('data.id');

        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertUnprocessable()->assertJsonValidationErrors('transcript');
        $this->actingAs($owner)->patchJson("/api/v1/meetings/{$id}", ['transcript' => self::TRANSCRIPT])->assertOk();
        $this->actingAs($attendee)->postJson("/api/v1/meetings/{$id}/summarise")->assertForbidden();

        $this->actingAs($this->accepted('Admin'))->putJson('/api/v1/ai/settings', ['enabled' => false])->assertOk();
        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertForbidden()->assertJsonPath('code', 'ai_disabled');
        // Meetings themselves still work with AI off.
        $this->actingAs($owner)->getJson("/api/v1/meetings/{$id}")->assertOk();
    }

    public function test_a_failed_summary_keeps_the_transcript_and_can_be_retried(): void
    {
        $owner = $this->accepted('Staff');
        $id = $this->create($owner, ['transcript' => self::TRANSCRIPT])->json('data.id');
        app(AiManager::class)->use(new ScriptedAiProvider([
            new AiUnavailable('The AI service is busy. Try again in a minute.', 503, 60),
            new AiResult('not json'),
            new AiResult((string) json_encode(['summary' => 'Kickoff held.', 'decisions' => [], 'action_points' => []])),
        ]));

        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertAccepted();
        $this->assertSame('failed', Meeting::find($id)->summary_status);
        $this->assertSame('The AI service is busy. Try again in a minute.', Meeting::find($id)->summary_error);

        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertAccepted();
        $this->assertSame('failed', Meeting::find($id)->summary_status);

        $this->actingAs($owner)->postJson("/api/v1/meetings/{$id}/summarise")->assertAccepted();
        $meeting = Meeting::find($id);
        $this->assertSame('done', $meeting->summary_status);
        $this->assertSame('Kickoff held.', $meeting->summary);
        $this->assertSame(self::TRANSCRIPT, $meeting->transcript);
        $this->assertSame(0, AssistantProposal::count());
    }

    public function test_creator_edits_the_summary_and_deletes_the_meeting(): void
    {
        $owner = $this->userWithRole('Staff');
        $id = $this->create($owner)->json('data.id');

        $this->actingAs($owner)->patchJson("/api/v1/meetings/{$id}", ['summary' => 'Edited notes.', 'decisions' => ['Go ahead']])->assertOk()
            ->assertJsonPath('data.summary', 'Edited notes.')->assertJsonPath('data.decisions.0', 'Go ahead');
        $this->actingAs($owner)->deleteJson("/api/v1/meetings/{$id}")->assertNoContent();
        $this->assertSame(0, Meeting::count());
    }
}
