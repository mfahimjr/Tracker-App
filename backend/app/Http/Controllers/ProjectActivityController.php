<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProjectActivityResource;
use App\Models\Project;
use App\Models\Task;
use App\Support\ActivityPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Spatie\Activitylog\Models\Activity;

// tracker-2-phase2-extras, requirements 3.7, 4.3 and 5.9. One query on the log name serves the whole project.
class ProjectActivityController extends Controller
{
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        // 404 for a project the user may not see, so its existence is not leaked (design, error handling).
        abort_unless($request->user()->can('view', $project), 404);
        $data = $request->validate([
            'task_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Activity::query()
            ->where('log_name', Project::LOG_PREFIX.$project->id)
            ->when($data['task_id'] ?? null, fn ($q, $id) => $q->where('subject_type', Task::class)->where('subject_id', $id))
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 25))->withQueryString();

        $presenter = new ActivityPresenter($page->items());
        $page->setCollection($page->getCollection()->map(fn (Activity $a) => $presenter->present($a)));

        return ProjectActivityResource::collection($page);
    }
}
