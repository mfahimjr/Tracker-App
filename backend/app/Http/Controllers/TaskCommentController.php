<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Http\Requests\StoreCommentRequest;
use App\Http\Resources\TaskCommentResource;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TrackerNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

// tracker-2-phase2-extras, requirements 5.5 to 5.8. Comments are plain text, oldest first.
class TaskCommentController extends Controller
{
    public function index(Task $task): AnonymousResourceCollection
    {
        $this->authorize('viewDetails', $task);

        return TaskCommentResource::collection($task->comments()->with('user:id,name')->get());
    }

    public function store(StoreCommentRequest $request, Task $task): JsonResponse
    {
        $this->authorize('comment', $task);
        $author = $request->user();

        $comment = DB::transaction(function () use ($request, $task, $author) {
            $comment = $task->comments()->create(['user_id' => $author->id, 'body' => $request->validated('body')]);
            // After commit, so a rolled back comment never notifies anyone.
            DB::afterCommit(fn () => $this->notify($task, $comment, $author));

            return $comment;
        });

        return (new TaskCommentResource($comment->refresh()->load('user:id,name')))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreCommentRequest $request, Task $task, TaskComment $comment): TaskCommentResource
    {
        $this->authorize('comment', $task);
        $this->authorize('update', $comment);
        $comment->update(['body' => $request->validated('body')]);

        return new TaskCommentResource($comment->refresh()->load('user:id,name'));
    }

    public function destroy(Task $task, TaskComment $comment): Response
    {
        $this->authorize('comment', $task);
        $this->authorize('delete', $comment);
        $comment->delete();

        return response()->noContent();
    }

    /** The item owner and the project owner, except the author, once each (the key is unique per recipient). */
    private function notify(Task $task, TaskComment $comment, User $author): void
    {
        $ids = collect([$task->owner_id, $task->project->owner_id])->filter()->unique()->reject(fn ($id) => $id === $author->id);
        User::query()->whereKey($ids->all())->where('is_active', true)->get()->each(
            fn (User $user) => $user->notifyNow(new TrackerNotification(
                NotificationCategory::ActionItems,
                'task_comment',
                'task_comment:'.$comment->id,
                ['task_id' => $task->id, 'comment_id' => $comment->id],
            ))
        );
    }
}
