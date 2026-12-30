<?php

namespace App\Support\Ai\Tools;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;

class ListProjects implements AiTool
{
    public function name(): string
    {
        return 'list_projects';
    }

    public function description(): string
    {
        return 'List projects the user can see, with client, deadline and status. Optionally filter by a search term.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'search' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Words in the project name, code or client.'],
        ], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $projects = Project::query()->visibleTo($user)->search($input['search'] ?? null)
            ->with(['owner', 'stageStatuses'])->orderBy('deadline')->limit(20)->get();
        $rows = ProjectResource::collection($projects)->resolve();

        return [
            'summary' => count($rows) === 0 ? 'No projects found.' : 'Projects you can see ('.count($rows).'):',
            'items' => array_map(fn (array $p) => [
                'id' => $p['id'], 'name' => $p['name'], 'client' => $p['client'] ?? null, 'deadline' => $p['deadline'] ?? null,
                'status' => $p['derived_status'] ?? null,
                'label' => $p['name'].(empty($p['client']) ? '' : ' ('.$p['client'].')').' · '.($p['derived_status'] ?? '').(empty($p['deadline']) ? '' : ' · due '.$p['deadline']),
            ], $rows),
        ];
    }
}
