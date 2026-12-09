<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReminderRequest;
use App\Http\Resources\ReminderResource;
use App\Models\Reminder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

// Master prompt section 18. A user sees only the reminders they created or receive.
class ReminderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Reminder::class);

        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['created', 'received'])],
            'status' => ['nullable', Rule::in(['Scheduled', 'Sent'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();
        $tz = config('app.display_timezone');

        $query = Reminder::query()->with(['creator', 'recipient'])->ownedBy($user)
            ->when(($data['scope'] ?? null) === 'created', fn ($q) => $q->where('creator_id', $user->id))
            ->when(($data['scope'] ?? null) === 'received', fn ($q) => $q->where('recipient_id', $user->id))
            ->when(($data['status'] ?? null) === 'Scheduled', fn ($q) => $q->whereNull('sent_at'))
            ->when(($data['status'] ?? null) === 'Sent', fn ($q) => $q->whereNotNull('sent_at'))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('remind_at', '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('remind_at', '<=', CarbonImmutable::parse($to, $tz)->endOfDay()->utc()));

        // Spec 9.15: Scheduled first by time ascending, then Sent by time descending.
        $query->orderByRaw('CASE WHEN sent_at IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN sent_at IS NULL THEN remind_at END ASC')
            ->orderByRaw('CASE WHEN sent_at IS NOT NULL THEN remind_at END DESC')
            ->orderBy('id');

        return ReminderResource::collection($query->paginate((int) ($data['per_page'] ?? 25))->withQueryString());
    }

    public function show(Request $request, Reminder $reminder): ReminderResource
    {
        $this->authorize('view', $reminder);

        return new ReminderResource($reminder->load(['creator', 'recipient']));
    }

    public function store(StoreReminderRequest $request): JsonResponse
    {
        $this->authorize('create', Reminder::class);
        $user = $request->user();
        $this->authorizeRecipient($request, (int) $request->validated('recipient_id'));

        $reminder = Reminder::create([
            'creator_id' => $user->id,
            'recipient_id' => $request->validated('recipient_id'),
            'text' => $request->validated('text'),
            'remind_at' => $request->remindAtUtc(),
            'send_email' => (bool) $request->validated('send_email', false),
        ]);

        return (new ReminderResource($reminder->load(['creator', 'recipient'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreReminderRequest $request, Reminder $reminder): ReminderResource
    {
        $this->authorize('update', $reminder);
        // Spec 9.10: a sent reminder cannot change.
        abort_if($reminder->isSent(), Response::HTTP_CONFLICT, 'This reminder has already been sent.');

        $data = $request->safe()->only(['text', 'recipient_id', 'send_email']);
        if (array_key_exists('recipient_id', $data)) {
            $this->authorizeRecipient($request, (int) $data['recipient_id']);
        }
        if ($request->has('remind_at')) {
            $data['remind_at'] = $request->remindAtUtc();
        }
        $reminder->update($data);

        return new ReminderResource($reminder->load(['creator', 'recipient']));
    }

    public function destroy(Reminder $reminder): Response
    {
        $this->authorize('delete', $reminder);
        $reminder->delete();

        return response()->noContent();
    }

    /** Spec 9.4, 9.5: Staff may only remind themselves. */
    private function authorizeRecipient(Request $request, int $recipientId): void
    {
        if ($recipientId !== $request->user()->id) {
            $this->authorize('remindOthers', Reminder::class);
        }
    }
}
