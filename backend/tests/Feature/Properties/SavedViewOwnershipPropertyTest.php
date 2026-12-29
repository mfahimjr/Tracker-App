<?php

namespace Tests\Feature\Properties;

use App\Models\ProjectView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SavedViewOwnershipPropertyTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    /**
     * Feature: tracker-2-phase2-extras, Property 2: Saved view ownership and limits
     *
     * A view is readable and writable only by its owner, names are unique per user ignoring case,
     * and no user exceeds 20.
     *
     * Validates: Requirements 2.4, 2.5, 2.6
     */
    public function test_ownership_uniqueness_and_limit_hold_for_random_users_and_names(): void
    {
        // 60+ writes in one test would hit the per-minute throttle, which is not under test here.
        $this->withoutMiddleware(ThrottleRequests::class);
        mt_srand(20261211);
        $users = [$this->userWithRole('Staff'), $this->userWithRole('Staff'), $this->userWithRole('Admin')];
        $names = ['Alpha', 'beta', 'GAMMA', 'delta', 'Epsilon'];

        for ($i = 0; $i < 60; $i++) {
            $actor = $users[mt_rand(0, 2)];
            $name = $names[mt_rand(0, 4)];
            $name = mt_rand(0, 1) ? strtoupper($name) : strtolower($name);
            $this->actingAs($actor)->postJson('/api/v1/project-views', ['name' => $name, 'filters' => ['search' => (string) $i]]);
        }
        // Fill one user to the cap with distinct names, then confirm they cannot go beyond.
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($users[0])->postJson('/api/v1/project-views', ['name' => "Fill $i", 'filters' => []]);
        }

        foreach ($users as $user) {
            $mine = ProjectView::where('user_id', $user->id)->get();
            $this->assertLessThanOrEqual(20, $mine->count());
            $this->assertSame($mine->count(), $mine->pluck('name')->map(fn ($n) => mb_strtolower($n))->unique()->count());
            $this->actingAs($user)->getJson('/api/v1/project-views')->assertJsonCount($mine->count(), 'data');
            foreach (ProjectView::where('user_id', '!=', $user->id)->get() as $foreign) {
                $this->actingAs($user)->patchJson("/api/v1/project-views/{$foreign->id}", ['name' => 'Taken'])->assertForbidden();
                $this->actingAs($user)->deleteJson("/api/v1/project-views/{$foreign->id}")->assertForbidden();
            }
        }
        $this->assertSame(20, ProjectView::where('user_id', $users[0]->id)->count());
    }
}
