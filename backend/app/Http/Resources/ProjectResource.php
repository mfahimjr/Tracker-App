<?php

namespace App\Http\Resources;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches ProjectDto in frontend/src/api/projects.ts (spec 7.3, 7.11).
 * Load `owner`, `members`, `stageStatuses` and optionally `tasks` (show only)
 * beforehand. `tasks_count` and `done_tasks_count` (withCount) avoid extra queries.
 *
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stages = $this->stages();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'client' => $this->client_name,
            'description' => $this->description,
            'owner' => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
            'members' => UserOptionResource::collection($this->whenLoaded('members')),
            'start' => $this->start_date?->toDateString(),
            'deadline' => $this->deadline?->toDateString(),
            'stages' => array_map(
                fn (array $s) => ['index' => $s['index'], 'name' => $s['name'], 'status' => $s['status']->value],
                $stages,
            ),
            'derived_status' => $this->derivedStatus(array_column($stages, 'status')),
            'task_counts' => $this->taskCounts(),
            'tasks' => TaskResource::collection($this->whenLoaded('tasks')),
        ];
    }

    /**
     * Always ten ordered stages. A missing row reads as Not set.
     *
     * @return array<int, array{index: int, name: string, status: StageStatus}>
     */
    private function stages(): array
    {
        $byStage = $this->stageStatuses->mapWithKeys(
            fn ($row) => [$row->stage->value => $row->status],
        );

        return array_map(fn (LifecycleStage $stage) => [
            'index' => $stage->value,
            'name' => $stage->label(),
            'status' => $byStage[$stage->value] ?? StageStatus::NotSet,
        ], LifecycleStage::ordered());
    }

    /**
     * Same precedence as the scopes on Project. Derived, never stored (spec 11.4).
     *
     * @param  array<int, StageStatus>  $statuses
     */
    private function derivedStatus(array $statuses): string
    {
        $all = fn (array $set) => collect($statuses)->every(fn (StageStatus $s) => in_array($s, $set, true));

        if ($all([StageStatus::Complete])) {
            return 'Completed';
        }
        if (in_array(StageStatus::OnHold, $statuses, true)) {
            return 'On hold';
        }
        if ($this->deadline !== null && $this->deadline->toDateString() < now()->toDateString()) {
            return 'Overdue';
        }
        if ($all([StageStatus::NotStarted, StageStatus::NotSet])) {
            return 'Upcoming';
        }

        return 'Ongoing';
    }

    /**
     * @return array{total: int, done: int}
     */
    private function taskCounts(): array
    {
        if (isset($this->tasks_count)) {
            return ['total' => (int) $this->tasks_count, 'done' => (int) ($this->done_tasks_count ?? 0)];
        }
        if ($this->relationLoaded('tasks')) {
            return [
                'total' => $this->tasks->count(),
                'done' => $this->tasks->whereNotNull('completed_at')->count(),
            ];
        }

        return [
            'total' => $this->tasks()->count(),
            'done' => $this->tasks()->whereNotNull('completed_at')->count(),
        ];
    }
}
