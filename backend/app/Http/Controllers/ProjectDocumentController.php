<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchDocumentsRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Project;
use App\Support\DocumentQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * tracker-2-phase4-directories, requirement 6.3: the Files tab of a project lists linked documents to users who
 * may view both the project and the folder.
 */
class ProjectDocumentController extends Controller
{
    public function index(SearchDocumentsRequest $request, Project $project, DocumentQuery $documents): AnonymousResourceCollection
    {
        $this->authorize('view', $project);
        $filters = ['project_id' => $project->id] + $request->validated();

        return DocumentResource::collection(
            $documents->build($request->user(), $filters)->paginate((int) $request->query('per_page', 25))->withQueryString()
        );
    }
}
