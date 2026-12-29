<?php

namespace Tests\Feature\Properties;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ProjectFilterPropertyTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    /**
     * Feature: tracker-2-phase2-extras, Property 1: Project filters return exactly the matching, visible projects
     *
     * Validates: Requirements 2.1, 2.2
     */
    public function test_list_equals_visible_projects_satisfying_every_filter(): void
    {
        mt_srand(20261211);
        $admin = $this->userWithRole('Admin');
        $staff = [$this->userWithRole('Staff'), $this->userWithRole('Staff')];
        $clients = ['Acme', 'acme labs', 'Zed_Co', 'Zed%Co', 'Other'];
        $words = ['Portal', 'portal 2', 'Mobile', '100%', 'a_b'];

        $made = [];
        for ($i = 0; $i < 25; $i++) {
            $made[] = Project::factory()->create([
                'name' => $words[mt_rand(0, 4)].' '.$i,
                'client_name' => $clients[mt_rand(0, 4)],
                'owner_id' => $staff[mt_rand(0, 1)]->id,
                'deadline' => date('Y-m-d', strtotime('2026-01-01 +'.mt_rand(0, 300).' days')),
            ]);
        }

        for ($round = 0; $round < 25; $round++) {
            $search = [null, 'portal', '%', '_', 'ACME', 'zed_'][mt_rand(0, 5)];
            $client = [null, 'acme', 'zed%'][mt_rand(0, 2)];
            $from = mt_rand(0, 1) ? date('Y-m-d', strtotime('2026-01-01 +'.mt_rand(0, 150).' days')) : null;
            $to = $from && mt_rand(0, 1) ? date('Y-m-d', strtotime($from.' +'.mt_rand(0, 150).' days')) : null;
            $viewer = [$admin, $staff[0], $staff[1]][mt_rand(0, 2)];
            $query = array_filter(['search' => $search, 'client' => $client, 'deadline_from' => $from, 'deadline_to' => $to, 'per_page' => 100], fn ($v) => $v !== null);

            $expected = collect($made)->filter(function (Project $p) use ($viewer, $admin, $search, $client, $from, $to) {
                $d = $p->deadline->toDateString();

                return ($viewer->id === $admin->id || $p->owner_id === $viewer->id)
                    && (! $search || str_contains(mb_strtolower($p->name), mb_strtolower($search)) || str_contains(mb_strtolower($p->client_name), mb_strtolower($search)))
                    && (! $client || str_contains(mb_strtolower($p->client_name), mb_strtolower($client)))
                    && (! $from || $d >= $from) && (! $to || $d <= $to);
            })->pluck('id')->sort()->values()->all();

            $actual = collect($this->actingAs($viewer)->getJson('/api/v1/projects?'.http_build_query($query))->assertOk()->json('data'))
                ->pluck('id')->sort()->values()->all();

            $this->assertSame($expected, $actual, 'Filters '.json_encode($query));
        }
    }
}
