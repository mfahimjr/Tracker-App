<?php

namespace Tests\Feature\Properties;

use App\Enums\LeaveAction;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveDecisionStateMachinePropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 9: Decisions follow the Pending-only, non-self-decision state machine
     *
     * approve, reject and request-clarification succeed only for a Pending request decided by a
     * Manager who is not the Applicant. Otherwise 403 (non-Manager or self) or 409 (not Pending).
     * Reject and clarification need a note (422). Success appends one matching history entry.
     *
     * Validates: Requirements 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9
     */
    public function test_decisions_follow_pending_only_non_self_state_machine(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);

        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = $this->userWithRole($rng->getInt(0, 2) === 0 ? ['CEO', 'Admin'][$rng->getInt(0, 1)] : 'Staff');

                $status = LeaveStatus::cases()[$rng->getInt(0, 3)];
                $leave = LeaveRequest::factory()->create(['user_id' => $applicant->id, 'status' => $status]);
                $leave->history()->create(['actor_id' => $applicant->id, 'action' => LeaveAction::Submitted]);

                // Actor: the applicant, another Staff, or another Manager.
                $actor = match ($rng->getInt(0, 2)) {
                    0 => $applicant,
                    1 => $this->userWithRole('Staff'),
                    default => $this->userWithRole(['CEO', 'Admin'][$rng->getInt(0, 1)]),
                };
                $isManager = $actor->hasAnyRole(['CEO', 'Admin']);

                [$endpoint, $action, $newStatus, $needsNote] = [
                    ['approve', LeaveAction::Approved, LeaveStatus::Approved, false],
                    ['reject', LeaveAction::Rejected, LeaveStatus::Rejected, true],
                    ['request-clarification', LeaveAction::ClarificationRequested, LeaveStatus::Pending, true],
                ][$rng->getInt(0, 2)];

                $note = $rng->getInt(0, 1) === 1 ? 'note '.$rng->getInt(1, 100000) : null;
                $payload = $note === null ? [] : ['note' => $note];

                $before = $leave->fresh();
                $historyBefore = $leave->history()->count();

                $response = $this->actingAs($actor)->postJson("/api/v1/leaves/{$leave->id}/{$endpoint}", $payload);

                $allowed = $isManager && $actor->id !== $applicant->id;
                $pending = $status === LeaveStatus::Pending;

                if (! $allowed) {
                    $response->assertForbidden();
                } elseif (! $pending) {
                    $response->assertStatus(409);
                } elseif ($needsNote && $note === null) {
                    $response->assertStatus(422);
                } else {
                    $response->assertOk();
                    $fresh = $leave->fresh();
                    $this->assertSame($newStatus, $fresh->status);
                    if ($newStatus !== LeaveStatus::Pending) {
                        $this->assertSame($actor->id, $fresh->decided_by);
                        $this->assertNotNull($fresh->decided_at);
                    }
                    $this->assertSame($historyBefore + 1, $leave->history()->count());
                    // history() is ordered by id asc, so reorder to read the newest entry.
                    $last = $leave->history()->reorder('id', 'desc')->first();
                    $this->assertSame($action, $last->action);
                    $this->assertSame($actor->id, $last->actor_id);

                    continue;
                }

                // Every rejected attempt leaves the request and its history untouched.
                $fresh = $leave->fresh();
                $this->assertSame($before->status, $fresh->status);
                $this->assertSame($before->decided_by, $fresh->decided_by);
                $this->assertSame($historyBefore, $leave->history()->count());
            }
        } catch (Throwable $e) {
            $this->fail("Property 9 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
