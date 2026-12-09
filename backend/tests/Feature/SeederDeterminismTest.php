<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SeederDeterminismTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Feature: tracker-2-foundation, Property 21: Seeder determinism
     *
     * Running the seeder twice on a fresh database at a fixed date yields the same
     * user names, project names, memberships, stage statuses, and task texts,
     * owners and relative date offsets.
     *
     * Validates: Requirements 13.7
     */
    public function test_seeder_produces_identical_data_on_two_fresh_runs(): void
    {
        $fixedNow = CarbonImmutable::parse('2026-06-15 10:00:00', 'UTC');
        Carbon::setTestNow($fixedNow);
        CarbonImmutable::setTestNow($fixedNow);

        $first = $this->seedAndSnapshot($fixedNow);

        Artisan::call('migrate:fresh', ['--force' => true]);

        $second = $this->seedAndSnapshot($fixedNow);

        $this->assertNotEmpty($first['users']);
        $this->assertNotEmpty($first['projects']);
        $this->assertNotEmpty($first['tasks']);
        $this->assertSame($first, $second);
    }

    /** @return array{users: list<string>, projects: list<array<string, mixed>>, tasks: list<array<string, mixed>>} */
    private function seedAndSnapshot(CarbonImmutable $today): array
    {
        $this->seed(RoleSeeder::class);
        $this->seed(DemoSeeder::class);

        $offset = fn (?string $date): ?int => $date === null
            ? null
            : (int) $today->startOfDay()->diffInDays(CarbonImmutable::parse($date, 'UTC')->startOfDay(), false);

        $users = User::orderBy('id')->get();
        $userNames = $users->pluck('name', 'id');

        $projects = Project::with(['members', 'stageStatuses'])->orderBy('id')->get()
            ->map(fn (Project $p): array => [
                'name' => $p->name,
                'owner' => $userNames[$p->owner_id],
                'start' => $offset($p->start_date?->toDateString()),
                'deadline' => $offset($p->deadline?->toDateString()),
                'members' => $p->members->map(fn ($m) => $m->name)->sort()->values()->all(),
                'stages' => $p->stageStatuses->sortBy(fn ($s) => $s->stage->value)
                    ->map(fn ($s) => $s->status->value)->values()->all(),
            ])->all();

        $projectNames = Project::pluck('name', 'id');
        $tasks = Task::orderBy('id')->get()
            ->map(fn (Task $t): array => [
                'project' => $projectNames[$t->project_id],
                'text' => $t->text,
                'owner' => $userNames[$t->owner_id],
                'due' => $offset($t->due_date?->toDateString()),
                'priority' => $t->priority->value,
                'completed' => $t->completed_at === null
                    ? null
                    : $t->completed_at->format('Y-m-d H:i:s'),
            ])->all();

        return [
            'users' => $users->map(fn (User $u) => $u->name.'|'.$u->email)->all(),
            'projects' => $projects,
            'tasks' => $tasks,
        ];
    }
}
