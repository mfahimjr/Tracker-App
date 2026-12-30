<?php

namespace App\Support\Ai\Tools;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class ListMyActionItems implements AiTool
{
    public function name(): string
    {
        return 'list_my_action_items';
    }

    public function description(): string
    {
        return "The user's own action items across projects they can see, open ones first, with due dates.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'include_done' => ['type' => 'boolean'],
        ], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $tasks = Task::query()->with('project:id,name')
            ->where('owner_id', $user->id)
            ->whereIn('project_id', Project::query()->visibleTo($user)->select('projects.id'))
            ->when(empty($input['include_done']), fn ($q) => $q->whereNull('completed_at'))
            ->orderByRaw('completed_at is not null')->orderByRaw('due_date is null')->orderBy('due_date')
            ->limit(30)->get();

        return [
            'summary' => $tasks->isEmpty() ? 'You have no open action items.' : 'Your action items ('.$tasks->count().'):',
            'items' => $tasks->map(fn (Task $t) => [
                'id' => $t->id, 'text' => $t->text, 'project' => $t->project?->name, 'project_id' => $t->project_id,
                'due' => $t->due_date?->toDateString(), 'done' => $t->completed_at !== null,
                'label' => $t->text.' · '.$t->project?->name.($t->due_date ? ' · due '.$t->due_date->toDateString() : ''),
            ])->all(),
        ];
    }
}
