<?php

namespace App\Http\Controllers;

use App\Enums\AnnouncementStatus;
use App\Enums\NotificationCategory;
use App\Http\Resources\AnnouncementResource;
use App\Jobs\SendTrackerNotification;
use App\Models\Announcement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Master prompt section 7: create, submit, approve, reject, publish, pin, search and filter.
// Posts by CEO or Admin skip approval, as in the original Tracker.
class AnnouncementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Announcement::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(AnnouncementStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Announcement::query()->visibleTo($request->user())->with('author');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        $term = trim((string) ($data['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn (Builder $q) => $q->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(body) LIKE ? ESCAPE '!'", [$like]));
        }

        return AnnouncementResource::collection(
            $query->orderByDesc('pinned')->orderByDesc('created_at')->orderByDesc('id')
                ->paginate((int) ($data['per_page'] ?? 10))->withQueryString()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Announcement::class);
        $data = $request->validate($this->rules());
        $user = $request->user();
        $manager = $user->can('moderate', Announcement::class);

        $announcement = Announcement::create([
            'title' => $data['title'],
            'body' => $data['body'],
            'publish_at' => $data['publish_at'] ?? null,
            'pinned' => $manager && ($data['pinned'] ?? false),
            'author_id' => $user->id,
            'status' => $manager ? AnnouncementStatus::Approved : AnnouncementStatus::Pending,
            'decided_by' => $manager ? $user->id : null,
            'decided_at' => $manager ? now() : null,
        ]);

        // Spec 13.3: a submission awaiting approval notifies the Managers.
        if (! $manager) {
            SendTrackerNotification::dispatch(
                SendTrackerNotification::managerIds(), NotificationCategory::Announcements,
                'announcement_submitted', 'announcement:'.$announcement->id.':submitted', ['announcement_id' => $announcement->id],
            );
        }

        return (new AnnouncementResource($announcement->load('author')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(Request $request, Announcement $announcement): AnnouncementResource
    {
        $this->authorize('update', $announcement);
        $data = $request->validate($this->rules(partial: true));

        // Only CEO and Admin pin.
        if (array_key_exists('pinned', $data) && ! $request->user()->can('moderate', Announcement::class)) {
            unset($data['pinned']);
        }
        $announcement->update($data);

        return new AnnouncementResource($announcement->load('author'));
    }

    public function approve(Request $request, Announcement $announcement): AnnouncementResource
    {
        return $this->decide($request, $announcement, AnnouncementStatus::Approved);
    }

    public function reject(Request $request, Announcement $announcement): AnnouncementResource
    {
        return $this->decide($request, $announcement, AnnouncementStatus::Rejected);
    }

    public function destroy(Announcement $announcement): Response
    {
        $this->authorize('delete', $announcement);
        $announcement->delete();

        return response()->noContent();
    }

    private function decide(Request $request, Announcement $announcement, AnnouncementStatus $status): AnnouncementResource
    {
        $this->authorize('moderate', Announcement::class);
        if ($announcement->status !== AnnouncementStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'This announcement has already been decided.']);
        }
        $announcement->update(['status' => $status, 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        // Spec 13.4: tell the author, unless they decided it themselves.
        if ($announcement->author_id !== null && $announcement->author_id !== $request->user()->id) {
            SendTrackerNotification::dispatch(
                [$announcement->author_id], NotificationCategory::Announcements, 'announcement_decided',
                'announcement:'.$announcement->id.':'.strtolower($status->value),
                ['announcement_id' => $announcement->id, 'decision' => $status->value],
            );
        }

        return new AnnouncementResource($announcement->load('author'));
    }

    /** @return array<string, mixed> */
    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:200'],
            'body' => [$required, 'string', 'max:5000'],
            'publish_at' => ['nullable', 'date'],
            'pinned' => ['sometimes', 'boolean'],
        ];
    }
}
