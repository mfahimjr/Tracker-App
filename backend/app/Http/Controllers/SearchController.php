<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// Spec 19: up to 5 visible matches per type, each ordered by title.
class SearchController extends Controller
{
    private const LIMIT = 5;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string']]);
        $term = trim((string) $request->input('q'));
        if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
            throw ValidationException::withMessages(['q' => 'Search for 2 to 100 characters.']);
        }

        $user = $request->user();
        // Spec 19.6: %, _ and ! are literal.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
        $match = fn (Builder $q, array $columns) => $q->where(function (Builder $w) use ($columns, $like) {
            foreach ($columns as $column) {
                $w->orWhereRaw("LOWER(COALESCE({$column}, '')) LIKE ? ESCAPE '!'", [$like]);
            }
        });

        $projects = $match(Project::query()->visibleTo($user), ['projects.name', 'projects.client_name', 'projects.code'])
            ->orderBy('projects.name')->orderBy('projects.id')->limit(self::LIMIT)
            ->get(['projects.id', 'projects.name', 'projects.client_name', 'projects.code'])
            ->map(fn (Project $p) => [
                'type' => 'project', 'id' => $p->id, 'title' => $p->name,
                'subtitle' => trim($p->code.' · '.$p->client_name, ' ·'), 'project_id' => $p->id,
            ]);

        $tasks = $match(Task::query()->with('project:id,name')
            ->whereIn('project_id', Project::query()->visibleTo($user)->select('projects.id')), ['text'])
            ->orderBy('text')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (Task $t) => [
                'type' => 'task', 'id' => $t->id, 'title' => $t->text,
                'subtitle' => $t->project->name, 'project_id' => $t->project_id,
            ]);

        $contacts = $match(Contact::query()->whereNull('archived_at'), ['name', 'organisation', 'email', 'designation'])
            ->orderBy('name')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (Contact $c) => [
                'type' => 'contact', 'id' => $c->id, 'title' => $c->name,
                'subtitle' => trim(($c->designation ?? '').' · '.($c->organisation ?? ''), ' ·'),
            ]);

        $reminders = $match(Reminder::query()->ownedBy($user), ['text'])
            ->orderBy('text')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (Reminder $r) => [
                'type' => 'reminder', 'id' => $r->id, 'title' => $r->text,
                'subtitle' => $r->remind_at->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A'),
            ]);

        // tracker-2-phase4-ai, requirement 8.3: meetings the user may read.
        $meetings = $match(Meeting::query()->readableBy($user), ['meetings.title', 'meetings.location'])
            ->orderBy('meetings.title')->orderBy('meetings.id')->limit(self::LIMIT)->get()
            ->map(fn (Meeting $m) => [
                'type' => 'meeting', 'id' => $m->id, 'title' => $m->title,
                'subtitle' => $m->starts_at?->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A') ?? '',
            ]);

        return response()->json(['data' => [
            'projects' => $projects->values(),
            'tasks' => $tasks->values(),
            'contacts' => $contacts->values(),
            'reminders' => $reminders->values(),
            'meetings' => $meetings->values(),
        ]]);
    }
}
