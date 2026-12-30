<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectViewRequest;
use App\Http\Resources\ProjectViewResource;
use App\Models\ProjectView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// tracker-2-phase2-extras, requirements 2.4 to 2.7. Every query is scoped to the signed-in user.
class ProjectViewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ProjectView::class);

        return ProjectViewResource::collection(
            ProjectView::query()->where('user_id', $request->user()->id)->orderBy('name_key')->get()
        );
    }

    public function store(StoreProjectViewRequest $request): JsonResponse
    {
        $this->authorize('create', ProjectView::class);
        $user = $request->user();

        $view = DB::transaction(function () use ($request, $user) {
            // Locking the user row serialises concurrent saves, so the cap cannot be exceeded.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->first();
            if (ProjectView::query()->where('user_id', $user->id)->count() >= ProjectView::MAX_PER_USER) {
                throw ValidationException::withMessages(['name' => ['You can save at most '.ProjectView::MAX_PER_USER.' views.']]);
            }
            $name = trim($request->validated('name'));

            return ProjectView::create([
                'user_id' => $user->id,
                'name' => $name,
                'name_key' => ProjectView::keyFor($name),
                'filters' => $this->clean($request->validated('filters') ?? []),
            ]);
        });

        return (new ProjectViewResource($view->refresh()))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreProjectViewRequest $request, ProjectView $view): ProjectViewResource
    {
        $this->authorize('update', $view);
        $attrs = [];
        if ($request->has('name')) {
            $name = trim($request->validated('name'));
            $attrs = ['name' => $name, 'name_key' => ProjectView::keyFor($name)];
        }
        if ($request->has('filters')) {
            $attrs['filters'] = $this->clean($request->validated('filters'));
        }
        $view->update($attrs);

        return new ProjectViewResource($view->refresh());
    }

    public function destroy(ProjectView $view): Response
    {
        $this->authorize('delete', $view);
        $view->delete();

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function clean(array $filters): array
    {
        return array_filter($filters, fn ($v) => $v !== null && $v !== '');
    }
}
