<?php

namespace App\Http\Controllers;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Events\LeaveDecided;
use App\Events\LeaveSubmitted;
use App\Http\Requests\LeaveAvailabilityRequest;
use App\Http\Requests\LeaveCalendarRequest;
use App\Http\Requests\LeaveRosterRequest;
use App\Http\Requests\ListLeaveRequest;
use App\Http\Requests\StoreLeaveRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveApproval;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveBalances;
use App\Support\LeaveConflicts;
use App\Support\LeaveDays;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Master prompt section 9: submit, edit, cancel, approve, reject, request clarification, history,
// balances and the daily roster. Authorisation goes through LeaveRequestPolicy.
class LeaveRequestController extends Controller
{
    public function index(ListLeaveRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LeaveRequest::class);

        $data = $request->validated();

        $user = $request->user();
        $query = LeaveRequest::query()->visibleTo($user)->with(['user', 'relief', 'decider']);

        if ($request->boolean('mine')) {
            $query->where('user_id', $user->id);
        }
        foreach (['status' => 'status', 'type' => 'type', 'period' => 'period', 'user_id' => 'user_id'] as $input => $column) {
            if (! empty($data[$input])) {
                $query->where($column, $data[$input]);
            }
        }
        if (! empty($data['search'])) {
            $term = '%'.addcslashes($data['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('reason', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)));
        }
        if (! empty($data['from']) || ! empty($data['to'])) {
            $query->overlapping($data['from'] ?? '1900-01-01', $data['to'] ?? '2999-12-31');
        }

        return LeaveRequestResource::collection(
            $query->orderByDesc('start_date')->orderByDesc('id')
                ->paginate((int) ($data['per_page'] ?? 25))->withQueryString()
        );
    }

    public function show(Request $request, LeaveRequest $leave): JsonResponse
    {
        $this->authorize('view', $leave);

        $resource = new LeaveRequestResource($leave->load(['user', 'relief', 'decider', 'history.actor']));

        return response()->json(['data' => $resource->resolve($request) + $this->decisionConflicts($request->user(), $leave)]);
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        $this->authorize('create', LeaveRequest::class);

        $data = $request->validated();
        $employee = isset($data['user_id']) ? User::findOrFail($data['user_id']) : $request->user();
        $this->authorize('createFor', [LeaveRequest::class, $employee]);

        $file = $request->file('attachment');
        $storedPath = null;

        try {
            $leave = DB::transaction(function () use ($data, $employee, $request, $file, &$storedPath) {
                $attrs = $this->attributes($data, $employee);
                $this->assertBookable($employee, $attrs);

                $leave = LeaveRequest::create($attrs + ['user_id' => $employee->id, 'status' => LeaveStatus::Pending]);
                // The path needs the id, so the file is written after the row exists.
                if ($file) {
                    $storedPath = $this->storeAttachment($leave, $file);
                    $leave->update(['attachment_path' => $storedPath, 'attachment_name' => $this->attachmentName($file)]);
                }
                $entry = $this->log($leave, $request->user(), LeaveAction::Submitted);
                // Spec 13.1: notify only once the submission has committed.
                DB::afterCommit(fn () => event(new LeaveSubmitted($leave, $entry)));

                return $leave;
            });
        } catch (\Throwable $e) {
            // Do not leave an orphaned private file behind when the row was rolled back.
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        return (new LeaveRequestResource($this->loadDetail($leave)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreLeaveRequest $request, LeaveRequest $leave): LeaveRequestResource
    {
        $this->authorize('update', $leave);
        $this->assertStatus($leave, [LeaveStatus::Pending], 'Only pending applications can be edited.');

        $file = $request->file('attachment');
        $previousPath = $leave->attachment_path;
        $storedPath = null;

        try {
            DB::transaction(function () use ($request, $leave, $file, &$storedPath) {
                $attrs = $this->attributes($request->safe()->except(['user_id', 'attachment']), $leave->user);
                $this->assertBookable($leave->user, $attrs, $leave->id);
                // Without a new file the stored attachment is kept as-is.
                if ($file) {
                    $storedPath = $this->storeAttachment($leave, $file);
                    $attrs += ['attachment_path' => $storedPath, 'attachment_name' => $this->attachmentName($file)];
                }
                // Decided 8 December 2026: an edit that answers a clarification request notifies the Managers.
                $answersClarification = $leave->history()->reorder('id', 'desc')->first()?->action === LeaveAction::ClarificationRequested;
                $leave->update($attrs);
                $entry = $this->log($leave, $request->user(), LeaveAction::Updated);
                if ($answersClarification) {
                    DB::afterCommit(fn () => event(new LeaveSubmitted($leave, $entry)));
                }
            });
        } catch (\Throwable $e) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        // Spec 3.6: a replaced Attachment is removed from private storage once the new one is saved.
        if ($storedPath !== null && $previousPath !== null && $previousPath !== $storedPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return new LeaveRequestResource($this->loadDetail($leave));
    }

    /**
     * Streams the private Attachment as a download (spec 11.3, 11.10). There is no public URL:
     * the file is only reachable through this authorised endpoint.
     */
    public function attachment(LeaveRequest $leave): StreamedResponse
    {
        $this->authorize('viewAttachment', $leave);

        $disk = Storage::disk('local');
        // Spec 11.7: no Attachment, or the file has gone missing from storage.
        if ($leave->attachment_path === null || ! $disk->exists($leave->attachment_path)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $disk->download($leave->attachment_path, $this->downloadName($leave));
    }

    /** Spec 5.11: approval goes ahead on a Staffing_Conflict, and the response names the dates. */
    public function approve(Request $request, LeaveRequest $leave): JsonResponse
    {
        $resource = $this->decide($request, $leave, LeaveStatus::Approved, LeaveAction::Approved);

        $approved = LeaveRequest::query()
            ->where('status', LeaveStatus::Approved->value)
            ->overlapping($leave->start_date->toDateString(), $leave->end_date->toDateString())
            ->get(['id', 'user_id', 'status', 'period', 'start_date', 'end_date']);

        return response()->json([
            'data' => $resource->resolve($request) + ['staffing_conflicts' => $this->staffingConflicts($leave, $approved)],
        ]);
    }

    public function reject(Request $request, LeaveRequest $leave): LeaveRequestResource
    {
        return $this->decide($request, $leave, LeaveStatus::Rejected, LeaveAction::Rejected);
    }

    /** Keeps the request Pending and records the question in the history. */
    public function requestClarification(Request $request, LeaveRequest $leave): LeaveRequestResource
    {
        $this->authorize('decide', $leave);
        $this->assertStatus($leave, [LeaveStatus::Pending], 'Only pending applications can be queried.');
        $note = $request->validate(['note' => ['required', 'string', 'max:1000']])['note'];

        DB::transaction(function () use ($leave, $request, $note) {
            $entry = $this->log($leave, $request->user(), LeaveAction::ClarificationRequested, $note);
            // Spec 13.2: notify only once the history entry has committed.
            DB::afterCommit(fn () => event(new LeaveDecided($leave, $entry)));
        });

        return new LeaveRequestResource($this->loadDetail($leave));
    }

    public function cancel(Request $request, LeaveRequest $leave): LeaveRequestResource
    {
        $this->authorize('cancel', $leave);
        $this->assertStatus($leave, [LeaveStatus::Pending, LeaveStatus::Approved], 'This application is already closed.');

        // Spec 4.2, 4.3, 4.6: approved leave is cancellable by the applicant or a manager until its end date has passed.
        $user = $request->user();
        if ($leave->status === LeaveStatus::Approved && $leave->end_date->toDateString() < $this->today()) {
            abort(Response::HTTP_CONFLICT, 'Approved leave that has already ended cannot be cancelled.');
        }
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        DB::transaction(function () use ($leave, $user, $note) {
            $leave->update(['status' => LeaveStatus::Cancelled]);
            $entry = $this->log($leave, $user, LeaveAction::Cancelled, $note);
            // Spec 13.2: notify only once the cancellation has committed.
            DB::afterCommit(fn () => event(new LeaveDecided($leave, $entry)));
        });

        return new LeaveRequestResource($this->loadDetail($leave));
    }

    public function balances(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $employee = isset($data['user_id']) ? User::findOrFail($data['user_id']) : $request->user();
        $this->authorize('viewBalancesOf', [LeaveRequest::class, $employee]);
        $year = (int) ($data['year'] ?? CarbonImmutable::now(config('app.display_timezone'))->year);

        return response()->json(['data' => LeaveBalances::for($employee, $year), 'year' => $year]);
    }

    /**
     * Who is on leave on a day. Everyone may see Approved leave (the original roster was shared);
     * CEO and Admin also see Pending requests. Reasons and attachments are never included.
     * Each row carries the Leave_Period and Relief_Person name (spec 10.3, 10.4).
     */
    public function roster(LeaveRosterRequest $request): JsonResponse
    {
        $date = $request->validated('date');

        return response()->json(['data' => $this->rosterRows($request->user(), $date)]);
    }

    /**
     * Dashboard overview (spec 10.1, 10.2, 10.5): today's roster, Approved leave starting in the
     * next 14 days, the viewer's own balances and, for Managers, the Pending queue. Every figure
     * comes from the database, and no item carries reason, notes or attachment.
     */
    public function summary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', LeaveRequest::class);
        $viewer = $request->user();
        $now = CarbonImmutable::now(config('app.display_timezone'));
        $today = $now->toDateString();

        // Leave starting today is already in the roster, so "upcoming" begins tomorrow.
        $upcoming = LeaveRequest::query()
            ->with(['user', 'relief'])
            ->where('status', LeaveStatus::Approved->value)
            ->whereDate('start_date', '>', $today)
            ->whereDate('start_date', '<=', $now->addDays(14)->toDateString())
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->map(fn (LeaveRequest $l) => $this->rosterItem($l, $viewer))
            ->values();

        $data = [
            'date' => $today,
            'roster' => $this->rosterRows($viewer, $today),
            'upcoming' => $upcoming,
            'balances' => ['year' => $now->year, 'items' => LeaveBalances::for($viewer, $now->year)],
        ];

        if ($viewer->hasAnyRole(['CEO', 'Admin'])) {
            $pending = LeaveRequest::query()->visibleTo($viewer)->where('status', LeaveStatus::Pending->value);

            $data['pending'] = [
                'count' => (clone $pending)->count(),
                'oldest' => $pending->with(['user', 'relief'])
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->limit(5)
                    ->get()
                    ->map(fn (LeaveRequest $l) => $this->rosterItem($l, $viewer) + [
                        'days' => (float) $l->days,
                        'submitted_at' => $l->created_at?->toIso8601String(),
                    ])
                    ->values(),
            ];
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Who is on leave on a day, shared by roster() and summary(). Everyone sees Approved leave;
     * Managers also see Pending.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rosterRows(User $viewer, string $date): Collection
    {
        $manager = $viewer->hasAnyRole(['CEO', 'Admin']);

        return LeaveRequest::query()
            ->with(['user', 'relief'])
            ->overlapping($date, $date)
            ->whereIn('status', $manager
                ? [LeaveStatus::Approved->value, LeaveStatus::Pending->value]
                : [LeaveStatus::Approved->value])
            ->orderBy('start_date')
            ->get()
            ->map(fn (LeaveRequest $l) => $this->rosterItem($l, $viewer))
            ->values();
    }

    /**
     * One leave entry without Restricted_Data. Medical reads "Away" unless the viewer passes
     * LeaveRequestPolicy::canSeeDetails (spec 11.8).
     *
     * @return array{id: int, employee: array{id: int, name: string}, type: string, period: string, from: string, to: string, relief: string|null, status: string}
     */
    private function rosterItem(LeaveRequest $l, User $viewer): array
    {
        return [
            'id' => $l->id,
            'employee' => ['id' => $l->user->id, 'name' => $l->user->name],
            'type' => $l->typeLabelFor($viewer),
            'period' => $l->period->value,
            'from' => $l->start_date->toDateString(),
            'to' => $l->end_date->toDateString(),
            'relief' => $l->relief?->name,
            'status' => $l->status->value,
        ];
    }

    /**
     * Manager-only staffing view for a date range: per-day active/approved/pending counts,
     * the Staffing_Conflict flag and overlap groups (spec 9.4, 9.5, 9.8, 9.10).
     */
    public function availability(LeaveAvailabilityRequest $request): JsonResponse
    {
        $this->authorize('viewAvailability', LeaveRequest::class);

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('from'));
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('to'));
        $threshold = (int) config('leave.staffing_threshold');

        $holding = LeaveRequest::query()
            ->active()
            ->overlapping($from->toDateString(), $to->toDateString())
            ->get(['id', 'user_id', 'status', 'start_date', 'end_date']);
        $activeStaff = User::query()->where('is_active', true)->count();

        return response()->json([
            'data' => [
                'threshold' => $threshold,
                'days' => LeaveConflicts::availability($holding, $from, $to, $activeStaff, $threshold),
                'overlap_groups' => LeaveConflicts::overlapGroups($holding, $from, $to),
            ],
        ]);
    }

    /**
     * Leave over a date range (spec 9.1, 9.3, 11.8). Everyone sees Approved leave; Managers also see
     * Pending, flagged by `pending`. One item per request, never reason, notes or attachment.
     * Medical shows as "Away" unless the viewer is the Applicant or a Manager.
     */
    public function calendar(LeaveCalendarRequest $request): JsonResponse
    {
        $this->authorize('viewAny', LeaveRequest::class);

        $data = $request->validated();
        $viewer = $request->user();
        $manager = $viewer->hasAnyRole(['CEO', 'Admin']);

        $rows = LeaveRequest::query()
            ->with('user:id,name')
            ->overlapping($data['from'], $data['to'])
            ->whereIn('status', $manager
                ? [LeaveStatus::Approved->value, LeaveStatus::Pending->value]
                : [LeaveStatus::Approved->value])
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->map(fn (LeaveRequest $l) => [
                'id' => $l->id,
                'employee' => ['id' => $l->user->id, 'name' => $l->user->name],
                'type' => $l->typeLabelFor($viewer),
                'period' => $l->period->value,
                'from' => $l->start_date->toDateString(),
                'to' => $l->end_date->toDateString(),
                'status' => $l->status->value,
                'pending' => $l->status === LeaveStatus::Pending,
            ]);

        return response()->json(['data' => $rows]);
    }

    private function decide(Request $request, LeaveRequest $leave, LeaveStatus $status, LeaveAction $action): LeaveRequestResource
    {
        $this->authorize('decide', $leave);
        $this->assertStatus($leave, [LeaveStatus::Pending], 'Only pending applications can be decided.');
        // Spec 5.5: a rejection must explain itself; approval notes are optional.
        $noteRule = $status === LeaveStatus::Rejected ? 'required' : 'nullable';
        $note = $request->validate(['note' => [$noteRule, 'string', 'max:1000']])['note'] ?? null;

        DB::transaction(function () use ($leave, $request, $status, $action, $note) {
            // Re-read under a row lock so two managers cannot both decide the same request.
            $locked = LeaveRequest::query()->whereKey($leave->getKey())->lockForUpdate()->firstOrFail();
            $this->assertStatus($locked, [LeaveStatus::Pending], 'Only pending applications can be decided.');
            $leave->setRawAttributes($locked->getAttributes(), true);
            $leave->update(['status' => $status, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            $entry = $this->log($leave, $request->user(), $action, $note);
            // Spec 13.2: notify only once the decision has committed.
            DB::afterCommit(fn () => event(new LeaveDecided($leave, $entry)));
        });

        return new LeaveRequestResource($this->loadDetail($leave));
    }

    /**
     * Writes the upload to the private `local` disk (storage/app/private, spec 11.1) under a
     * random name, so the stored path never carries the user's filename.
     */
    private function storeAttachment(LeaveRequest $leave, UploadedFile $file): string
    {
        // extension() is guessed from the content, which the FormRequest already limited to pdf/jpg/png.
        $name = Str::uuid()->toString().'.'.($file->extension() ?: 'bin');

        $path = Storage::disk('local')->putFileAs('leave-attachments/'.$leave->id, $file, $name);
        if ($path === false) {
            throw new \RuntimeException('The attachment could not be stored.');
        }

        return $path;
    }

    /**
     * The original filename shown to users, trimmed to the column length.
     */
    private function attachmentName(UploadedFile $file): string
    {
        return Str::limit(basename($file->getClientOriginalName()), 255, '');
    }

    /**
     * A header-safe download name: the slugged basename of the original filename with its
     * extension kept, falling back to the stored file's extension when the original has none.
     */
    private function downloadName(LeaveRequest $leave): string
    {
        $original = basename((string) $leave->attachment_name);
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'attachment';
        $extension = strtolower(preg_replace('/[^A-Za-z0-9]/', '', pathinfo($original, PATHINFO_EXTENSION)) ?? '');
        if ($extension === '') {
            $extension = strtolower(pathinfo($leave->attachment_path, PATHINFO_EXTENSION));
        }

        return $extension === '' ? $base : $base.'.'.$extension;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $employee): array
    {
        $period = LeavePeriod::from($data['period']);

        return [
            'type' => $data['type'],
            'period' => $period,
            'start_date' => $data['from'],
            'end_date' => $data['to'],
            'days' => LeaveDays::count($data['from'], $data['to'], $period),
            'reason' => $data['reason'] ?? null,
            'relief_user_id' => $data['relief_user_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * No weekend-only requests, no overlap with the applicant's own open leave, and no more
     * days than the remaining balance for capped types.
     *
     * @param  array<string, mixed>  $attrs
     */
    private function assertBookable(User $employee, array $attrs, ?int $exceptId = null): void
    {
        if ($attrs['days'] <= 0) {
            throw ValidationException::withMessages(['from' => 'The selected dates fall on a weekend.']);
        }

        $overlap = LeaveRequest::query()
            ->where('user_id', $employee->id)
            ->active()
            ->overlapping($attrs['start_date'], $attrs['end_date'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['period', 'start_date', 'end_date']);
        // A morning and an afternoon on the same single day do not clash.
        $clashes = $overlap->filter(fn (LeaveRequest $l) => ! (
            $attrs['period'] !== LeavePeriod::Full && $l->period !== LeavePeriod::Full && $l->period !== $attrs['period']
        ));
        if ($clashes->isNotEmpty()) {
            $dates = $clashes->map(function (LeaveRequest $l) {
                $start = $l->start_date->format('j M Y');
                $end = $l->end_date->format('j M Y');

                return $start === $end ? $start : "{$start} to {$end}";
            })->unique()->implode(', ');

            throw ValidationException::withMessages(['from' => "You already have leave booked on {$dates}."]);
        }

        $year = CarbonImmutable::parse($attrs['start_date'])->year;
        $balance = collect(LeaveBalances::for($employee, $year, $exceptId))->firstWhere('type', $attrs['type']);
        if ($balance['remaining'] !== null && $attrs['days'] > $balance['remaining']) {
            throw ValidationException::withMessages([
                'type' => sprintf('Only %s %s leave day(s) remain for %d.', $balance['remaining'], $attrs['type'], $year),
            ]);
        }
    }

    /** @param  list<LeaveStatus>  $allowed */
    private function assertStatus(LeaveRequest $leave, array $allowed, string $message): void
    {
        if (! in_array($leave->status, $allowed, true)) {
            abort(Response::HTTP_CONFLICT, $message);
        }
    }

    private function log(LeaveRequest $leave, User $actor, LeaveAction $action, ?string $note = null): LeaveApproval
    {
        return $leave->history()->create(['actor_id' => $actor->id, 'action' => $action, 'note' => $note]);
    }

    /**
     * Decision aids for a manager viewing a pending request (spec 9.6, 9.7); empty for everyone else.
     *
     * @return array{overlaps: list<array{leave_id: int, employee: string, from: string, to: string}>, staffing_conflicts: list<string>, relief_conflict: bool}
     */
    private function decisionConflicts(User $viewer, LeaveRequest $leave): array
    {
        $none = ['overlaps' => [], 'staffing_conflicts' => [], 'relief_conflict' => false];

        if (! $viewer->hasAnyRole(['CEO', 'Admin']) || $leave->status !== LeaveStatus::Pending) {
            return $none;
        }

        $from = $leave->start_date->toDateString();
        $to = $leave->end_date->toDateString();
        $holding = LeaveRequest::query()->with('user')->active()->overlapping($from, $to)->get();

        $overlapIds = LeaveConflicts::overlapsFor($leave, $holding);
        $overlaps = $holding->whereIn('id', $overlapIds)->sortBy('start_date')->map(fn (LeaveRequest $o) => [
            'leave_id' => $o->id,
            'employee' => $o->user->name,
            'from' => $o->start_date->toDateString(),
            'to' => $o->end_date->toDateString(),
        ])->values()->all();

        $approved = $holding->filter(fn (LeaveRequest $r) => $r->status === LeaveStatus::Approved);

        return [
            'overlaps' => $overlaps,
            'staffing_conflicts' => $this->staffingConflicts($leave, $approved),
            'relief_conflict' => LeaveConflicts::reliefConflict($leave, $approved),
        ];
    }

    /**
     * Staffing_Conflict days in the request's range once it counts as Approved (spec 5.11, 9.6).
     * Used before a decision (show) and after one (approve), so the request is always counted once.
     *
     * @param  Collection<int, LeaveRequest>  $approved  Approved requests overlapping the range.
     * @return list<string> Y-m-d dates.
     */
    private function staffingConflicts(LeaveRequest $leave, Collection $approved): array
    {
        $ifApproved = $approved->reject(fn (LeaveRequest $r) => $r->id === $leave->id)->push($leave);
        $availability = LeaveConflicts::availability(
            $ifApproved,
            CarbonImmutable::parse($leave->start_date->toDateString()),
            CarbonImmutable::parse($leave->end_date->toDateString()),
            User::query()->where('is_active', true)->count(),
            (int) config('leave.staffing_threshold'),
        );

        return array_keys(array_filter($availability, fn (array $day) => $day['conflict']));
    }

    private function loadDetail(LeaveRequest $leave): LeaveRequest
    {
        return $leave->refresh()->load(['user', 'relief', 'decider', 'history.actor']);
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('app.display_timezone'))->toDateString();
    }
}
