<?php

namespace App\Http\Controllers;

use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Spec 12.1, 12.9, 12.10. Counts cover only the projects the user may view.
class DashboardController extends Controller
{
    private const UPCOMING_LIMIT = 5;

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = Cache::remember(
            DashboardCache::key($user),
            DashboardCache::TTL_SECONDS,
            fn () => $this->build($user),
        );

        return response()->json(['data' => $data]);
    }

    /** @return array<string, mixed> */
    private function build(User $user): array
    {
        $today = Carbon::today();

        $projects = Project::query()
            ->visibleTo($user)
            ->select('projects.id', 'projects.name', 'projects.deadline')
            ->with('stageStatuses:id,project_id,stage,status')
            ->orderBy('projects.id')
            ->get();

        $counts = ['active' => 0, 'completed' => 0, 'on_hold' => 0, 'upcoming' => 0];
        $overdue = 0;
        $deadlines = [];
        $matrix = [];

        foreach ($projects as $project) {
            $statuses = $project->stageStatuses->pluck('status');
            $has = fn (StageStatus ...$set) => $statuses->contains(fn ($s) => in_array($s, $set, true));

            $completed = $statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === StageStatus::Complete);
            // Same precedence as ProjectResource: Completed, On hold, Upcoming, otherwise active.
            $bucket = match (true) {
                $completed => 'completed',
                $has(StageStatus::OnHold) => 'on_hold',
                ! $has(StageStatus::Complete, StageStatus::InProgress) => 'upcoming',
                default => 'active',
            };
            $counts[$bucket]++;

            $deadline = $project->deadline?->copy()->startOfDay();
            if (! $completed && $deadline) {
                if ($deadline->lt($today) && $bucket !== 'upcoming') {
                    $overdue++;
                }
                if ($deadline->gte($today)) {
                    $deadlines[] = [
                        'project_id' => $project->id,
                        'name' => $project->name,
                        'deadline' => $deadline->toDateString(),
                        'days_left' => (int) $today->diffInDays($deadline),
                    ];
                }
            }

            $stages = array_fill(0, 10, StageStatus::NotSet->index());
            foreach ($project->stageStatuses as $row) {
                $stages[$row->stage->value] = $row->status->index();
            }
            $matrix[] = ['project_id' => $project->id, 'name' => $project->name, 'stages' => $stages];
        }

        usort($deadlines, fn ($a, $b) => [$a['deadline'], $a['project_id']] <=> [$b['deadline'], $b['project_id']]);

        $tasks = Task::query()
            ->whereIn('project_id', Project::query()->visibleTo($user)->select('projects.id'))
            ->selectRaw('COALESCE(SUM(CASE WHEN completed_at IS NULL THEN 1 ELSE 0 END), 0) as pending')
            ->selectRaw('COALESCE(SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END), 0) as completed')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN completed_at IS NULL AND due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END), 0) as overdue',
                [$today->toDateString()],
            )
            ->toBase()
            ->first();

        return [
            'projects' => [
                'total' => $projects->count(),
                'active' => $counts['active'],
                'completed' => $counts['completed'],
                'overdue' => $overdue,
                'on_hold' => $counts['on_hold'],
                'upcoming' => $counts['upcoming'],
            ],
            'tasks' => [
                'pending' => (int) $tasks->pending,
                'completed' => (int) $tasks->completed,
                'overdue' => (int) $tasks->overdue,
            ],
            'upcoming_deadlines' => array_slice($deadlines, 0, self::UPCOMING_LIMIT),
            'status_distribution' => [
                ['status' => 'Active', 'count' => $counts['active']],
                ['status' => 'Completed', 'count' => $counts['completed']],
                ['status' => 'On hold', 'count' => $counts['on_hold']],
                ['status' => 'Upcoming', 'count' => $counts['upcoming']],
            ],
            'matrix' => $matrix,
            'generated_at' => now('UTC')->toIso8601ZuluString(),
        ];
    }
}
