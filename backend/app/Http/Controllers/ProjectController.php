<?php

namespace App\Http\Controllers;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Support\DashboardCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

// Spec 6.5, 6.6, 7.1 to 7.6, 7.9, 9.1. Authorisation goes through ProjectPolicy.
class ProjectController extends Controller
{
    /** Sort keys accepted by the list, mapped to columns. */
    private const SORTS = [
        'name' => 'projects.name',
        'client' => 'projects.client_name',
        'code' => 'projects.code',
        'start' => 'projects.start_date',
        'deadline' => 'projects.deadline',
        'created_at' => 'projects.created_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Project::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:20'],
            'stage' => ['nullable', 'integer', 'between:0,9'],
            'owner' => ['nullable', 'integer'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::SORTS))],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Project::query()
            ->visibleTo($request->user())
            ->search($data['search'] ?? null)
            ->with(['owner', 'stageStatuses'])
            ->withCount([
                'tasks',
                'tasks as done_tasks_count' => fn (Builder $t) => $t->whereNotNull('completed_at'),
            ]);

        if (! empty($data['status'])) {
            $this->applyStatus($query, $data['status']);
        }
        if (isset($data['stage'])) {
            $query->atStage(LifecycleStage::from((int) $data['stage']));
        }
        if (isset($data['owner'])) {
            $query->where('projects.owner_id', (int) $data['owner']);
        }

        $direction = $data['direction'] ?? 'asc';
        if (isset($data['sort'])) {
            $query->orderBy(self::SORTS[$data['sort']], $direction)->orderBy('projects.id');
        } else {
            $query->orderByDesc('projects.id');
        }

        return ProjectResource::collection(
            $query->paginate((int) ($data['per_page'] ?? 15))->withQueryString()
        );
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $this->authorize('create', Project::class);

        $data = $request->validated();
        $statuses = $data['stages'] ?? [];

        $project = DB::transaction(function () use ($data, $statuses, $request) {
            $project = Project::create([
                'name' => $data['name'],
                'client_name' => $data['client'],
                'description' => $data['description'] ?? null,
                // owner_id is NOT NULL; default to the creating user.
                'owner_id' => $data['owner_id'] ?? $request->user()->id,
                'start_date' => $data['start'] ?? null,
                'deadline' => $data['deadline'] ?? null,
            ]);

            // Ten rows, one per stage, Not set unless supplied (spec 6.2, 6.5).
            foreach (LifecycleStage::ordered() as $stage) {
                $project->stageStatuses()->create([
                    'stage' => $stage->value,
                    'status' => $statuses[$stage->value] ?? StageStatus::NotSet->value,
                ]);
            }

            if (! empty($data['member_ids'])) {
                $project->members()->sync($data['member_ids']);
                DashboardCache::flush();
            }

            return $project;
        });

        return (new ProjectResource($this->loadDetail($project)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Project $project): ProjectResource
    {
        $this->authorize('view', $project);

        return new ProjectResource($this->loadDetail($project));
    }

    public function update(UpdateProjectRequest $request, Project $project): ProjectResource
    {
        $this->authorize('update', $project);

        $data = $request->validated();

        DB::transaction(function () use ($data, $project) {
            $map = ['name' => 'name', 'client' => 'client_name', 'description' => 'description',
                'start' => 'start_date', 'deadline' => 'deadline'];
            $attrs = [];
            foreach ($map as $input => $column) {
                if (array_key_exists($input, $data)) {
                    $attrs[$column] = $data[$input];
                }
            }
            // owner_id is NOT NULL, so a null owner is ignored.
            if (! empty($data['owner_id'])) {
                $attrs['owner_id'] = $data['owner_id'];
            }
            if ($attrs) {
                $project->update($attrs);
            }

            if (array_key_exists('member_ids', $data)) {
                $project->members()->sync($data['member_ids']);
                // Membership changes what Staff can see, and sync fires no model event.
                DashboardCache::flush();
            }

            if (array_key_exists('stages', $data)) {
                foreach (LifecycleStage::ordered() as $stage) {
                    $project->stageStatuses()->updateOrCreate(
                        ['stage' => $stage->value],
                        ['status' => $data['stages'][$stage->value]],
                    );
                }
            }
        });

        return new ProjectResource($this->loadDetail($project));
    }

    public function destroy(Project $project): Response
    {
        $this->authorize('delete', $project);

        // Stages, tasks and memberships go with it through cascading foreign keys (spec 6.6).
        DB::transaction(fn () => $project->delete());

        return response()->noContent();
    }

    private function loadDetail(Project $project): Project
    {
        return $project->refresh()->load(['owner', 'members', 'stageStatuses', 'tasks.owner']);
    }

    /**
     * Same precedence as ProjectResource::derivedStatus():
     * Completed, On hold, Overdue, Upcoming, Ongoing.
     */
    private function applyStatus(Builder $query, string $status): void
    {
        $today = now()->toDateString();
        $notPast = fn (Builder $q) => $q->whereNull('projects.deadline')
            ->orWhereDate('projects.deadline', '>=', $today);

        switch (strtolower(str_replace(['_', '-'], ' ', trim($status)))) {
            case 'completed':
                $query->completed();
                break;
            case 'on hold':
            case 'onhold':
                $query->onHold();
                break;
            case 'overdue':
                $query->overdue()->whereDoesntHave(
                    'stageStatuses',
                    fn (Builder $s) => $s->where('status', StageStatus::OnHold->value),
                );
                break;
            case 'upcoming':
                $query->upcoming()->where($notPast);
                break;
            case 'ongoing':
            case 'active':
                $query->ongoing()->where($notPast);
                break;
            default:
                // Unknown status matches nothing.
                $query->whereRaw('1 = 0');
        }
    }
}
