<?php

namespace Tests\Feature\Properties;

use App\Models\LeaveRequest;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;
use Throwable;

class LeaveReliefPersonPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const ITERATIONS = 100;

    /**
     * Feature: tracker-2-leave, Property 6: Relief_Person validity
     *
     * For a random candidate Relief_Person (another active user, an inactive user, the applicant,
     * or a non-existent user), the request is accepted only if the candidate is an active user and
     * not the applicant. Otherwise it is rejected with a 422 on relief_user_id and nothing is stored.
     *
     * Validates: Requirements 2.10
     */
    public function test_relief_person_must_be_active_and_not_the_applicant(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        $rng = new Randomizer(new Mt19937($seed));

        // Spec 12.6 allows 30 writes a minute; the property needs more than that.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->seed(RoleSeeder::class);
        $activeOther = User::factory()->create(['is_active' => true]);
        $inactiveOther = User::factory()->create(['is_active' => false]);
        $i = 0;

        try {
            for ($i = 0; $i < self::ITERATIONS; $i++) {
                $applicant = User::factory()->create(['is_active' => true]);
                $applicant->assignRole('Staff');

                $kind = $rng->getInt(0, 3);
                [$reliefId, $valid] = match ($kind) {
                    0 => [$activeOther->id, true],
                    1 => [$inactiveOther->id, false],
                    2 => [$applicant->id, false],
                    default => [User::query()->max('id') + $rng->getInt(1, 1000), false],
                };

                // A single weekday, distinct per applicant, so balance and overlap checks never interfere.
                $day = '2030-03-'.sprintf('%02d', [4, 5, 6, 7, 8][$rng->getInt(0, 4)]);
                $countBefore = LeaveRequest::query()->where('user_id', $applicant->id)->count();

                $response = $this->actingAs($applicant)->postJson('/api/v1/leaves', [
                    'type' => 'Annual',
                    'period' => 'Full',
                    'from' => $day,
                    'to' => $day,
                    'relief_user_id' => $reliefId,
                ]);

                if ($valid) {
                    $response->assertSuccessful();
                    $this->assertSame($countBefore + 1, LeaveRequest::query()->where('user_id', $applicant->id)->count(), 'request stored');

                    continue;
                }

                $response->assertStatus(422)->assertJsonValidationErrors('relief_user_id');
                $this->assertSame($countBefore, LeaveRequest::query()->where('user_id', $applicant->id)->count(), 'rejected request not stored');
            }
        } catch (Throwable $e) {
            $this->fail("Property 6 failed at iteration $i with seed $seed: ".$e->getMessage());
        }
    }
}
