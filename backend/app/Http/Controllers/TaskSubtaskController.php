<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSubtaskRequest;
use App\Http\Resources\TaskSubtaskResource;
use App\Models\Task;
use App\Models\TaskSubtask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// tracker-2-phase2-extras, requirements 5.3, 5.4 and 5.6. Finishing every subtask never completes the item.
class TaskSubtaskController extends Controller
{
    public function index(Task $task): AnonymousResourceCollection
    {
        $this->authorize('viewDetails', $task);

        return TaskSubtaskResource::collection($task->subtasks()->get());
    }

    public function store(StoreSubtaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('manageSubtasks', $task);

        $subtask = DB::transaction(function () use ($request, $task) {
            // Lock the parent row so two requests cannot both pass the cap.
            Task::query()->whereKey($task->id)->lockForUpdate()->first();
            if ($task->subtasks()->count() >= TaskSubtask::MAX_PER_TASK) {
                throw ValidationException::withMessages(['text' => ['An action item can have at most '.TaskSubtask::MAX_PER_TASK.' subtasks.']]);
            }

            return $task->subtasks()->create([
                'text' => trim($request->validated('text')),
                'position' => ((int) $task->subtasks()->max('position')) + 1,
            ]);
        });

        return (new TaskSubtaskResource($subtask->refresh()))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreSubtaskRequest $request, Task $task, TaskSubtask $subtask): TaskSubtaskResource
    {
        $this->authorize('manageSubtasks', $task);
        $data = $request->validated();
        if (isset($data['text'])) {
            $data['text'] = trim($data['text']);
        }
        $subtask->update($data);

        return new TaskSubtaskResource($subtask->refresh());
    }

    public function destroy(Task $task, TaskSubtask $subtask): Response
    {
        $this->authorize('manageSubtasks', $task);
        $subtask->delete();

        return response()->noContent();
    }
}
