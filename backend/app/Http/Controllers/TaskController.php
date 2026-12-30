<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

// Spec 8.1 to 8.6. Authorisation goes through TaskPolicy.
class TaskController extends Controller
{
    public function index(Project $project): AnonymousResourceCollection
    {
        $this->authorize('view', $project);

        return TaskResource::collection($project->tasks()->with('owner')->orderBy('id')->get());
    }

    public function store(StoreTaskRequest $request, Project $project): JsonResponse
    {
        $this->authorize('create', [Task::class, $project]);

        $data = $request->validated();

        $task = $project->tasks()->create([
            'text' => $data['text'],
            'description' => $data['description'] ?? null,
            'owner_id' => $data['owner_id'] ?? null,
            'due_date' => $data['due'] ?? null,
            'priority' => $data['priority'] ?? 'Medium',
            'completed_at' => ! empty($data['done']) ? now('UTC') : null,
        ]);

        return (new TaskResource($task->load('owner')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $data = $request->validated();

        // A description-only edit is open to the project owner too (requirement 5.2).
        if (array_keys($data) !== ['description']) {
            $this->authorize('update', $task);
        }
        if (array_key_exists('description', $data)) {
            $this->authorize('editDescription', $task);
        }
        $attrs = [];

        foreach (['text', 'owner_id', 'priority', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $attrs[$field] = $data[$field];
            }
        }
        if (array_key_exists('due', $data)) {
            $attrs['due_date'] = $data['due'];
        }
        // Spec 8.4, 8.5: stamp completion in UTC when done becomes true, clear it when false.
        if (array_key_exists('done', $data)) {
            if ($data['done']) {
                if ($task->completed_at === null) {
                    $attrs['completed_at'] = now('UTC');
                }
            } else {
                $attrs['completed_at'] = null;
            }
        }

        $task->update($attrs);

        return new TaskResource($task->refresh()->load('owner'));
    }

    public function destroy(Task $task): Response
    {
        $this->authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }
}
