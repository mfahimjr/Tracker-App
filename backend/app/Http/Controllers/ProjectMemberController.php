<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserOptionResource;
use App\Models\Project;
use App\Models\User;
use App\Support\DashboardCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

// tracker-2-phase2-extras, requirement 3.6: the owner and Managers add or remove members.
class ProjectMemberController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        $this->guard($request, $project);
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ]);

        $changes = $project->members()->syncWithoutDetaching([$data['user_id']]);
        if ($changes['attached'] !== []) {
            $this->record($request, $project, 'member_added', (int) $data['user_id']);
        }

        return response()->json(['data' => $this->members($project)], Response::HTTP_CREATED);
    }

    public function destroy(Request $request, Project $project, User $user): Response
    {
        $this->guard($request, $project);
        abort_unless($project->members()->whereKey($user->id)->exists(), 404);

        $project->members()->detach($user->id);
        $this->record($request, $project, 'member_removed', $user->id);

        return response()->noContent();
    }

    private function guard(Request $request, Project $project): void
    {
        abort_unless($request->user()->can('view', $project), 404);
        $this->authorize('manageMembers', $project);
    }

    private function record(Request $request, Project $project, string $event, int $userId): void
    {
        // Membership changes what Staff can see, and attach fires no model event.
        DashboardCache::flush();
        activity(Project::LOG_PREFIX.$project->id)
            ->causedBy($request->user())->performedOn($project)->event($event)
            ->withProperties(['user_id' => $userId])->log($event);
    }

    /**
     * @return array<int, mixed>
     */
    private function members(Project $project): array
    {
        return UserOptionResource::collection($project->members()->orderBy('name')->get(['users.id', 'users.name']))->resolve();
    }
}
