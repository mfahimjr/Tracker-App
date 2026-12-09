<?php

namespace Tests\Feature\Properties;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveRestrictedDataPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    private const RESTRICTED_KEYS = ['reason', 'notes', 'attachment_name'];

    /**
     * Feature: tracker-2-leave, Property 17: Restricted_Data visibility is exactly Applicant-or-Manager
     *
     * For a random Leave_Request (applicant, type, status, with or without notes and attachment) and a
     * random viewer, the resource includes reason, notes and attachment_name iff the viewer is the
     * Applicant or a Manager. GET /leaves/{id}/attachment returns 403 for everyone else, and the file
     * (or 404 when there is none) for the Applicant and Managers.
     *
     * Validates: Requirements 11.4, 11.5, 11.6
     */
    public function test_restricted_data_is_visible_exactly_to_applicant_or_manager(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $users = [
            $this->userWithRole('Staff'),
            $this->userWithRole('Staff'),
            $this->userWithRole('Staff'),
            $this->userWithRole('Admin'),
            $this->userWithRole('CEO'),
        ];
        $statuses = LeaveStatus::cases();
        $types = LeaveType::cases();
        $base = CarbonImmutable::parse('2030-01-07');
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = $users[$rng->getInt(0, count($users) - 1)];
                $viewer = $users[$rng->getInt(0, count($users) - 1)];
                $start = $base->addDays($rng->getInt(0, 60));
                $hasAttachment = $rng->getInt(0, 1) === 1;

                $leave = LeaveRequest::factory()->create([
                    'user_id' => $applicant->id,
                    'type' => $types[$rng->getInt(0, count($types) - 1)],
                    'status' => $statuses[$rng->getInt(0, count($statuses) - 1)],
                    'period' => LeavePeriod::Full,
                    'start_date' => $start->toDateString(),
                    'end_date' => $start->toDateString(),
                    'days' => 1,
                    'reason' => 'Reason '.bin2hex($rng->getBytes(4)),
                    'notes' => $rng->getInt(0, 1) === 1 ? 'Notes '.bin2hex($rng->getBytes(4)) : null,
                ]);
                if ($hasAttachment) {
                    $path = 'leave-attachments/'.$leave->id.'/doc.pdf';
                    Storage::disk('local')->put($path, '%PDF-1.4 '.$i);
                    $leave->update(['attachment_path' => $path, 'attachment_name' => 'doc.pdf']);
                }
                $leave->refresh()->load(['user', 'relief', 'decider']);

                $allowed = $viewer->id === $applicant->id || $viewer->hasAnyRole(['CEO', 'Admin']);

                // Resource rendered for this viewer, independent of the view policy on GET /leaves/{id}.
                $request = Request::create('/api/v1/leaves/'.$leave->id);
                $request->setUserResolver(fn () => $viewer);
                $data = (new LeaveRequestResource($leave))->resolve($request);
                $this->assertRestricted($data, $leave, $allowed, 'resource');

                // Endpoints: the detail is reachable exactly when allowed, and then carries the fields.
                if ($allowed) {
                    $shown = $this->actingAs($viewer)->getJson('/api/v1/leaves/'.$leave->id)->assertOk()->json('data');
                    $this->assertRestricted($shown, $leave, true, 'show');

                    $listed = collect($this->actingAs($viewer)->getJson('/api/v1/leaves?per_page=100')->assertOk()->json('data'))
                        ->firstWhere('id', $leave->id);
                    $this->assertNotNull($listed, 'allowed viewer lists the leave');
                    $this->assertRestricted($listed, $leave, true, 'index');
                }

                $attachment = $this->actingAs($viewer)->get('/api/v1/leaves/'.$leave->id.'/attachment');
                if (! $allowed) {
                    $attachment->assertForbidden();
                } elseif ($hasAttachment) {
                    $attachment->assertOk();
                } else {
                    $attachment->assertNotFound();
                }
            }
        } catch (Throwable $e) {
            $this->fail("Property 17 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertRestricted(array $data, LeaveRequest $leave, bool $allowed, string $where): void
    {
        foreach (self::RESTRICTED_KEYS as $key) {
            if ($allowed) {
                $this->assertArrayHasKey($key, $data, "$where includes $key");
                $this->assertSame($leave->{$key}, $data[$key], "$where $key value");
            } else {
                $this->assertArrayNotHasKey($key, $data, "$where omits $key");
            }
        }
        $this->assertArrayNotHasKey('attachment_path', $data, "$where never exposes attachment_path");
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
