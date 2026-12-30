<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeetingRequest;
use App\Http\Resources\MeetingResource;
use App\Jobs\SummariseMeeting;
use App\Models\Meeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * tracker-2-phase4-ai, requirement 8. Meetings with attendees, an optional project, a pasted transcript and an
 * AI summary. Summarising is queued; the page polls the meeting for summary_status.
 */
class MeetingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'scope' => ['nullable', 'in:upcoming,past'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $meetings = Meeting::query()->readableBy($request->user())->with(['project:id,name', 'creator:id,name', 'attendees.user:id,name', 'attendees.contact:id,name'])
            ->when($data['project_id'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->when(($data['scope'] ?? null) === 'upcoming', fn ($q) => $q->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at'))
            ->when(($data['scope'] ?? null) === 'past', fn ($q) => $q->where('starts_at', '<', now()->startOfDay())->orderByDesc('starts_at'))
            ->when(empty($data['scope']), fn ($q) => $q->orderByDesc('starts_at'))
            ->paginate(25)->withQueryString();

        return MeetingResource::collection($meetings);
    }

    public function store(StoreMeetingRequest $request): JsonResponse
    {
        $this->authorize('create', Meeting::class);
        $meeting = DB::transaction(function () use ($request) {
            $meeting = Meeting::create($this->attributes($request) + ['created_by' => $request->user()->id]);
            $this->syncAttendees($meeting, $request);

            return $meeting;
        });

        return (new MeetingResource($this->loaded($meeting)))->withDetail()->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Meeting $meeting): MeetingResource
    {
        $this->authorize('view', $meeting);

        return (new MeetingResource($this->loaded($meeting)))->withDetail();
    }

    public function update(StoreMeetingRequest $request, Meeting $meeting): MeetingResource
    {
        $this->authorize('update', $meeting);
        DB::transaction(function () use ($request, $meeting) {
            $meeting->update($this->attributes($request));
            $this->syncAttendees($meeting, $request);
        });

        return (new MeetingResource($this->loaded($meeting->refresh())))->withDetail();
    }

    public function destroy(Meeting $meeting): Response
    {
        $this->authorize('delete', $meeting);
        $meeting->delete();

        return response()->noContent();
    }

    /** Requirement 8.5: queues the summary. Fails fast when there is nothing to summarise. */
    public function summarise(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('update', $meeting);
        if (blank($meeting->transcript)) {
            return response()->json(['message' => 'Paste the transcript first.', 'errors' => ['transcript' => ['Paste the transcript first.']]], 422);
        }
        if (in_array($meeting->summary_status, ['queued', 'running'], true)) {
            return response()->json(['message' => 'A summary is already being prepared.'], 409);
        }
        $meeting->forceFill(['summary_status' => 'queued', 'summary_error' => null])->save();
        SummariseMeeting::dispatch($meeting->id, $request->user()->id);

        return (new MeetingResource($this->loaded($meeting->refresh())))->withDetail()->response()->setStatusCode(Response::HTTP_ACCEPTED);
    }

    /** @return array<string, mixed> */
    private function attributes(StoreMeetingRequest $request): array
    {
        $data = collect($request->validated())->except(['attendee_user_ids', 'attendee_contact_ids', 'starts_at', 'ends_at'])->all();
        if ($request->has('starts_at')) {
            $data['starts_at'] = $request->localToUtc('starts_at');
        }
        if ($request->has('ends_at')) {
            $data['ends_at'] = $request->localToUtc('ends_at');
        }

        return $data;
    }

    private function syncAttendees(Meeting $meeting, StoreMeetingRequest $request): void
    {
        if ($request->has('attendee_user_ids')) {
            $meeting->attendees()->whereNotNull('user_id')->delete();
            foreach (array_unique((array) $request->validated('attendee_user_ids')) as $id) {
                $meeting->attendees()->create(['user_id' => (int) $id]);
            }
        }
        if ($request->has('attendee_contact_ids')) {
            $meeting->attendees()->whereNotNull('contact_id')->delete();
            foreach (array_unique((array) $request->validated('attendee_contact_ids')) as $id) {
                $meeting->attendees()->create(['contact_id' => (int) $id]);
            }
        }
    }

    private function loaded(Meeting $meeting): Meeting
    {
        return $meeting->load(['project:id,name', 'creator:id,name', 'attendees.user:id,name', 'attendees.contact:id,name']);
    }
}
