<?php

namespace App\Support\Ai\Tools;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;

class GetProject implements AiTool
{
    public function name(): string
    {
        return 'get_project';
    }

    public function description(): string
    {
        return 'Details of one project: owner, dates, stages and its action items. Use an id from list_projects.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'project_id' => ['type' => 'integer'],
        ], 'required' => ['project_id'], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $project = Project::query()->find((int) $input['project_id']);
        // A project the user cannot see reads as missing, as in the API.
        if ($project === null || ! $user->can('view', $project)) {
            return ['summary' => 'That project was not found.', 'items' => []];
        }
        $p = (new ProjectResource($project->load(['owner', 'stageStatuses', 'tasks.owner'])))->resolve();
        $stages = array_map(fn (array $s) => $s['name'].': '.$s['status'], $p['stages']);
        $tasks = array_slice($p['tasks'], 0, 15);

        return [
            'summary' => sprintf('%s (%s), owner %s, %s, start %s, deadline %s. Stages: %s.', $p['name'], $p['client'] ?? 'no client',
                $p['owner']['name'] ?? 'none', $p['derived_status'], $p['start'] ?? '-', $p['deadline'] ?? '-', implode('; ', $stages)),
            'items' => array_map(fn (array $t) => [
                'id' => $t['id'], 'text' => $t['text'], 'owner' => $t['owner']['name'] ?? null, 'due' => $t['due'] ?? null, 'done' => $t['done'] ?? false,
                'label' => ($t['done'] ?? false ? '[done] ' : '').$t['text'].(empty($t['due']) ? '' : ' · due '.$t['due']).(empty($t['owner']['name']) ? '' : ' · '.$t['owner']['name']),
            ], $tasks),
        ];
    }
}
