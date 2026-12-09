<?php

namespace App\Http\Controllers;

use App\Enums\LifecycleStage;
use App\Http\Requests\UpdateStageRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;

// Spec 7.7, 7.9. Changes one stage status and leaves the other nine untouched.
class ProjectStageController extends Controller
{
    public function update(UpdateStageRequest $request, Project $project, int $stage): ProjectResource
    {
        $this->authorize('updateStage', $project);

        // The route limits {stage} to 0-9; this keeps the controller safe on its own.
        $lifecycleStage = LifecycleStage::tryFrom($stage);
        abort_if($lifecycleStage === null, 404);

        $project->stageStatuses()->updateOrCreate(
            ['stage' => $lifecycleStage->value],
            ['status' => $request->validated('status')],
        );

        return new ProjectResource(
            $project->refresh()->load(['owner', 'members', 'stageStatuses', 'tasks.owner'])
        );
    }
}
