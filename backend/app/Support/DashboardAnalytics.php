<?php

namespace App\Support;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * tracker-2-phase2-extras, requirement 6. Series for the Dashboard analytics section, computed from
 * the projects the viewer may see. Dates are counted in the display timezone. A project counts as
 * completed when every stage is Complete, on the day its last stage row changed (no completion date is stored).
 */
class DashboardAnalytics
{
    public const RANGES = ['30d', '90d', '12m'];

    public function __construct(private readonly User $viewer, private readonly string $range = '90d') {}

    /**
     * @return array<string, mixed>
     */
    public function build(?CarbonImmutable $now = null): array
    {
        $tz = config('app.display_timezone');
        $today = ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfDay();
        $from = match ($this->range) {
            '30d' => $today->subDays(29),
            '12m' => $today->startOfMonth()->subMonths(11),
            default => $today->subDays(89),
        };

        $projects = Project::query()->visibleTo($this->viewer)
            ->select('projects.id', 'projects.deadline')
            ->with('stageStatuses:id,project_id,stage,status,updated_at')
            ->get();

        $completedPerMonth = [];
        $onTime = 0;
        $completedCount = 0;
        $bottlenecks = array_fill(0, 10, 0);

        foreach ($projects as $project) {
            $rows = $project->stageStatuses;
            $isCompleted = $rows->isNotEmpty() && $rows->every(fn ($r) => $r->status === StageStatus::Complete);
            if (! $isCompleted) {
                $bottlenecks[$this->nowAt($rows)->value]++;

                continue;
            }
            $done = CarbonImmutable::instance($rows->max('updated_at'))->setTimezone($tz)->startOfDay();
            if ($done->lt($from) || $done->gt($today)) {
                continue;
            }
            $completedPerMonth[$done->format('Y-m')] = ($completedPerMonth[$done->format('Y-m')] ?? 0) + 1;
            $completedCount++;
            if ($project->deadline !== null && $done->toDateString() <= $project->deadline->toDateString()) {
                $onTime++;
            }
        }

        $tasks = Task::query()
            ->whereIn('project_id', Project::query()->visibleTo($this->viewer)->select('projects.id'))
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $from->utc())
            ->get(['id', 'completed_at']);
        $completedPerWeek = [];
        foreach ($tasks as $task) {
            $week = CarbonImmutable::instance($task->completed_at)->setTimezone($tz)->startOfWeek()->toDateString();
            $completedPerWeek[$week] = ($completedPerWeek[$week] ?? 0) + 1;
        }

        return [
            'range' => $this->range,
            'projects_completed' => $this->months($from, $today, $completedPerMonth),
            'tasks_completed' => $this->weeks($from, $today, $completedPerWeek),
            'stage_bottlenecks' => array_map(
                fn (LifecycleStage $s) => ['stage' => $s->label(), 'count' => $bottlenecks[$s->value]],
                LifecycleStage::ordered(),
            ),
            'workload' => $this->workload($today->toDateString()),
            'on_time_rate' => $completedCount === 0 ? null : round($onTime / $completedCount * 100, 1),
        ];
    }

    /** First In progress or On hold stage, else the first Not started stage, else the last (matches Project::scopeAtStage). */
    private function nowAt($rows): LifecycleStage
    {
        $byStage = $rows->mapWithKeys(fn ($r) => [$r->stage->value => $r->status]);
        foreach ([[StageStatus::InProgress, StageStatus::OnHold], [StageStatus::NotStarted]] as $set) {
            foreach (LifecycleStage::ordered() as $stage) {
                if (in_array($byStage[$stage->value] ?? null, $set, true)) {
                    return $stage;
                }
            }
        }

        return LifecycleStage::PocAgreement;
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{month: string, count: int}>
     */
    private function months(CarbonImmutable $from, CarbonImmutable $to, array $counts): array
    {
        $rows = [];
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $rows[] = ['month' => $m->format('Y-m'), 'count' => $counts[$m->format('Y-m')] ?? 0];
        }

        return $rows;
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{week_start: string, count: int}>
     */
    private function weeks(CarbonImmutable $from, CarbonImmutable $to, array $counts): array
    {
        $rows = [];
        for ($w = $from->startOfWeek(); $w->lte($to); $w = $w->addWeek()) {
            $rows[] = ['week_start' => $w->toDateString(), 'count' => $counts[$w->toDateString()] ?? 0];
        }

        return $rows;
    }

    /**
     * Managers see every owner with open work. Staff see only themselves.
     *
     * @return list<array{user_id: int, name: string, open: int, overdue: int}>
     */
    private function workload(string $today): array
    {
        $isManager = $this->viewer->hasAnyRole(['CEO', 'Admin']);
        $rows = Task::query()
            ->whereIn('project_id', Project::query()->visibleTo($this->viewer)->select('projects.id'))
            ->whereNull('completed_at')->whereNotNull('owner_id')
            ->when(! $isManager, fn ($q) => $q->where('owner_id', $this->viewer->id))
            ->get(['id', 'owner_id', 'due_date']);

        $names = User::query()->whereKey($rows->pluck('owner_id')->unique()->all())->pluck('name', 'id');

        return $rows->groupBy('owner_id')->map(fn ($group, $id) => [
            'user_id' => (int) $id,
            'name' => $names[$id] ?? 'Unavailable',
            'open' => $group->count(),
            'overdue' => $group->filter(fn ($t) => $t->due_date !== null && $t->due_date->toDateString() < $today)->count(),
        ])->sortBy([['open', 'desc'], ['name', 'asc']])->values()->all();
    }
}
