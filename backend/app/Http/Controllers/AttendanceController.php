<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Enums\LocationVerification;
use App\Enums\NotificationCategory;
use App\Enums\WorkPlace;
use App\Http\Requests\ClockInRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Jobs\GeocodeAttendance;
use App\Jobs\SendTrackerNotification;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Csv;
use App\Support\LocationVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Master prompt section 10. Location is captured once per clock-in, never tracked continuously.
class AttendanceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AttendanceRecord::class);

        return AttendanceRecordResource::collection(
            $this->filtered($request)->with(['user', 'workLocation', 'reviewer'])
                ->orderByDesc('clock_in_at')->orderByDesc('id')
                ->paginate((int) $request->input('per_page', 20))->withQueryString()
        );
    }

    public function clockIn(ClockInRequest $request, LocationVerifier $verifier): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $place = WorkPlace::from($data['place']);
        $site = isset($data['work_location_id']) ? WorkLocation::find($data['work_location_id']) : null;

        $record = DB::transaction(function () use ($data, $user, $place, $site, $verifier) {
            // Lock the user's open rows so a double tap cannot create two open records.
            $open = AttendanceRecord::query()->where('user_id', $user->id)->whereNull('clock_out_at')->lockForUpdate()->exists();
            if ($open) {
                throw ValidationException::withMessages(['place' => 'You are already clocked in.']);
            }

            $lat = isset($data['latitude']) ? (float) $data['latitude'] : null;
            $lng = isset($data['longitude']) ? (float) $data['longitude'] : null;
            $accuracy = isset($data['accuracy']) ? (int) round($data['accuracy']) : null;
            $check = $verifier->verify($place, $lat, $lng, $accuracy, $data['map_link'] ?? null, $site);

            return AttendanceRecord::create([
                'user_id' => $user->id,
                'place' => $place,
                'work_location_id' => $check['work_location_id'],
                'site_name' => $data['site_name'] ?? null,
                'clock_in_at' => now(),
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy_m' => $accuracy,
                'distance_m' => $check['distance_m'],
                'map_link' => $data['map_link'] ?? null,
                'verification' => $check['verification'],
            ]);
        });

        // tracker-2-phase4-integrations 2.1: the address is looked up in the background, after the commit.
        if ($record->latitude !== null || $record->map_link !== null) {
            GeocodeAttendance::dispatch($record->id)->afterCommit();
        }

        // Spec 13.5: a clock-in that needs review notifies the Managers. Identifiers only, no coordinates.
        if ($record->verification !== LocationVerification::Verified) {
            SendTrackerNotification::dispatch(
                SendTrackerNotification::managerIds(except: $user->id), NotificationCategory::Attendance,
                'attendance_flagged', 'attendance:'.$record->id, ['attendance_id' => $record->id],
            );
        }

        return (new AttendanceRecordResource($record->load(['user', 'workLocation'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function clockOut(Request $request): AttendanceRecordResource
    {
        $record = DB::transaction(function () use ($request) {
            $record = AttendanceRecord::query()->where('user_id', $request->user()->id)
                ->whereNull('clock_out_at')->lockForUpdate()->latest('clock_in_at')->first();
            if (! $record) {
                throw ValidationException::withMessages(['clock_out' => 'You are not clocked in.']);
            }
            $record->update(['clock_out_at' => now()]);

            return $record;
        });

        return new AttendanceRecordResource($record->load(['user', 'workLocation', 'reviewer']));
    }

    /** Today's status for the signed-in user; CEO and Admin also get the team figures. */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        [$start, $end] = $this->dayBounds(CarbonImmutable::now(config('app.display_timezone'))->toDateString());

        $active = AttendanceRecord::query()->where('user_id', $user->id)->whereNull('clock_out_at')
            ->with('workLocation')->latest('clock_in_at')->first();
        $todaySeconds = AttendanceRecord::query()->where('user_id', $user->id)
            ->whereBetween('clock_in_at', [$start, $end])->get()
            ->sum(fn (AttendanceRecord $r) => $r->clock_in_at->diffInSeconds($r->clock_out_at ?? now()));

        $payload = [
            'active' => $active ? (new AttendanceRecordResource($active->setRelation('user', $user)))->resolve($request) : null,
            'today_seconds' => (int) $todaySeconds,
            'team' => null,
        ];

        if ($user->hasAnyRole(['CEO', 'Admin'])) {
            $today = $start->setTimezone(config('app.display_timezone'))->toDateString();
            $staff = User::query()->where('is_active', true)->count();
            $onLeave = LeaveRequest::query()->where('status', LeaveStatus::Approved->value)
                ->overlapping($today, $today)->distinct()->count('user_id');
            $present = AttendanceRecord::query()->whereBetween('clock_in_at', [$start, $end])->distinct()->count('user_id');
            $expected = max(0, $staff - $onLeave);

            $payload['team'] = [
                'active_staff' => $staff,
                'on_leave' => $onLeave,
                'present' => $present,
                'clocked_in_now' => AttendanceRecord::query()->whereNull('clock_out_at')->count(),
                'attendance_rate' => $expected > 0 ? round(min(100, $present / $expected * 100), 1) : null,
                'needs_review' => AttendanceRecord::query()->needsReview()->count(),
            ];
        }

        return response()->json(['data' => $payload]);
    }

    /** CEO or Admin marks a flagged record as reviewed, with a note. */
    public function review(Request $request, AttendanceRecord $record): AttendanceRecordResource
    {
        $this->authorize('review', $record);
        $note = $request->validate(['note' => ['required', 'string', 'max:1000']])['note'];

        $record->update(['review_note' => $note, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return new AttendanceRecordResource($record->load(['user', 'workLocation', 'reviewer']));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', AttendanceRecord::class);
        $tz = config('app.display_timezone');

        $rows = $this->filtered($request)->with(['user', 'workLocation'])->orderBy('clock_in_at')->lazy()
            ->map(fn (AttendanceRecord $r) => [
                $r->user?->name,
                $r->clock_in_at->setTimezone($tz)->toDateString(),
                $r->clock_in_at->setTimezone($tz)->format('H:i'),
                $r->clock_out_at?->setTimezone($tz)->format('H:i'),
                $r->clock_out_at ? round($r->clock_in_at->diffInMinutes($r->clock_out_at) / 60, 2) : null,
                $r->place->value,
                $r->workLocation?->name ?? $r->site_name,
                $r->accuracy_m,
                $r->distance_m,
                $r->verification->value,
                $r->reviewed_at ? 'Reviewed' : ($r->verification === LocationVerification::Verified ? '' : 'Open'),
                $r->map_link,
                $r->address,
                $r->state,
                $r->district,
            ]);

        return Csv::download('attendance.csv', [
            'Employee', 'Date', 'Clock in', 'Clock out', 'Hours', 'Place', 'Site',
            'GPS accuracy (m)', 'Distance (m)', 'Verification', 'Exception', 'Map link', 'Address', 'State', 'District',
        ], $rows);
    }

    /** tracker-2-phase4-integrations 2.6: a Manager asks for the address again. */
    public function geocode(AttendanceRecord $record): JsonResponse
    {
        $this->authorize('review', $record);
        GeocodeAttendance::dispatch($record->id);

        return response()->json(['data' => (new AttendanceRecordResource($record->refresh()->load(['user', 'workLocation', 'reviewer'])))->resolve()], Response::HTTP_ACCEPTED);
    }

    public function locations(): JsonResponse
    {
        $rows = WorkLocation::query()->where('is_active', true)->orderByDesc('is_office')->orderBy('name')
            ->get(['id', 'name', 'address', 'latitude', 'longitude', 'radius_m', 'is_office', 'state', 'district']);

        return response()->json(['data' => $rows]);
    }

    /** Shared filters for the list and the CSV. Dates are display-timezone days. */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer'],
            'verification' => ['nullable', Rule::enum(LocationVerification::class)],
            'needs_review' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = AttendanceRecord::query()->visibleTo($request->user());
        if (! empty($data['from'])) {
            $query->where('clock_in_at', '>=', $this->dayBounds($data['from'])[0]);
        }
        if (! empty($data['to'])) {
            $query->where('clock_in_at', '<=', $this->dayBounds($data['to'])[1]);
        }
        if (! empty($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        }
        if (! empty($data['verification'])) {
            $query->where('verification', $data['verification']);
        }
        if ($request->boolean('needs_review')) {
            $query->needsReview();
        }

        return $query;
    }

    /**
     * UTC start and end of a calendar day in the display timezone.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dayBounds(string $date): array
    {
        $day = CarbonImmutable::parse($date, config('app.display_timezone'));

        return [$day->startOfDay()->utc(), $day->endOfDay()->utc()];
    }
}
