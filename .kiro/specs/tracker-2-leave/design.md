# Design Document

## Overview

This design completes the Leave module described in `requirements.md`. Enums, models, the migration, `LeaveBalances` and `LeaveDays` already exist and are reused as-is. The remaining work is: finish the controller/request/resource/policy set already partly scaffolded (`LeaveRequestController`, `StoreLeaveRequest`, `LeaveRequestResource`, `LeaveRequestPolicy`), add the endpoints the requirements call for but that do not yet exist (`request-clarification`, `leave-entitlements`, `calendar`, `availability`, `summary`, attachment up/download), add notification hooks, extend `CalendarController` where needed, extend the seeder, and wire the Frontend `LeavePage` to the API in place of `store/demo.ts`.

The design keeps the existing architecture: thin controllers, validation in FormRequests, output through API Resources, authorisation through a single Policy, and `App\Support` helpers for pure calculation logic that is easy to unit- and property-test.

## Architecture

```mermaid
flowchart LR
    subgraph Frontend
        LP[LeavePage.tsx] --> LApi[api/leaves.ts]
        LApi --> Client[api/client.ts]
    end
    Client -->|fetch /api/v1/leaves...| Routes[routes/api.php]
    Routes --> LRC[LeaveRequestController]
    Routes --> LEC[LeaveEntitlementController]
    Routes --> CC[CalendarController]
    LRC --> Policy[LeaveRequestPolicy]
    LRC --> SLR[StoreLeaveRequest]
    LRC --> LDays[Support/LeaveDays]
    LRC --> LBal[Support/LeaveBalances]
    LRC --> LConf[Support/LeaveConflicts]
    LRC --> Model[(LeaveRequest / LeaveApproval)]
    LEC --> Model2[(LeaveEntitlement)]
    LRC -->|dispatch after commit| Events[LeaveSubmitted / LeaveDecided]
    Events --> Listeners[Queued notification listeners]
    Listeners --> DBNotif[(notifications table)]
    Model -->|LogsActivity| ActivityLog[(activity_log)]
```

Notable additions to the existing shape:

- **`App\Support\LeaveConflicts`**: a new pure-logic class that computes, for a set of `LeaveRequest` rows and a date range, the per-day staff count, the per-day `Staffing_Conflict` flag, the overlap groups, and relief-person conflicts. `LeaveBalances` and `LeaveDays` already follow this "pure calculation class" pattern; this keeps the same pattern so the logic is unit- and property-testable without hitting the database inside the test (the class takes collections, controllers do the querying).
- **`App\Http\Controllers\LeaveEntitlementController`**: new controller for `GET/PUT /api/v1/leave-entitlements`.
- **`App\Http\Requests\StoreLeaveEntitlementRequest`**, **`LeaveEntitlementResource`**.
- **`App\Http\Requests\LeaveCalendarRequest`, `LeaveAvailabilityRequest`, `LeaveRosterRequest`**: validate the date-range/date query params for the new read endpoints (mirrors the existing `CalendarRequest` pattern).
- **`App\Events\LeaveSubmitted`, `App\Events\LeaveDecided`**: dispatched after commit from the controller.
- **`App\Listeners\NotifyManagersOfSubmission`, `App\Listeners\NotifyApplicantOfDecision`**: `ShouldQueue` listeners that create `Illuminate\Notifications\DatabaseNotification` rows (via a `LeaveNotification extends Notification` class) with a deterministic idempotency key.
- **`App\Notifications\LeaveNotification`**: a `Notification` with `via() = ['database']`, carrying only `leave_id`, `action`, `history_id` — never reason/notes/attachment.
- Medical masking and Restricted_Data hiding move into `LeaveRequestResource` and the roster/calendar/summary response builders, driven by a new `Gate`-backed helper `LeaveRequestPolicy::canSeeDetails`.

### Request flow for a decision (approve/reject/clarify/cancel)

```mermaid
sequenceDiagram
    participant FE as LeavePage
    participant API as LeaveRequestController
    participant Pol as LeaveRequestPolicy
    participant DB as Database
    participant Ev as Event bus
    FE->>API: POST /v1/leaves/{id}/approve
    API->>Pol: authorize('decide', leave)
    Pol-->>API: allow (manager, not self)
    API->>DB: SELECT ... FOR UPDATE (lockForUpdate) in transaction
    API->>DB: assert status == Pending, else 409
    API->>DB: UPDATE status, decided_by, decided_at
    API->>DB: INSERT leave_approvals (Approved)
    API->>DB: COMMIT
    API->>Ev: dispatch(LeaveDecided) after commit
    Ev->>Ev: queue NotifyApplicantOfDecision
    API-->>FE: 200 + LeaveRequestResource (with conflict info)
```

The existing `decide()` already wraps the update in `DB::transaction`; this design adds `lockForUpdate()` on the fetch inside that transaction so that two concurrent decisions on the same row serialize, giving requirement 5.10 (second request sees non-Pending status and gets 409) rather than a race.

## Components and Interfaces

### Backend

**Routes** (`routes/api.php`, inside the existing `v1` group, `auth:web` + `web`):

```
GET    /v1/leaves
POST   /v1/leaves
GET    /v1/leaves/{leave}
PATCH  /v1/leaves/{leave}
POST   /v1/leaves/{leave}/approve
POST   /v1/leaves/{leave}/reject
POST   /v1/leaves/{leave}/request-clarification   (renamed from /clarify; keep /clarify? no — replace)
POST   /v1/leaves/{leave}/cancel
GET    /v1/leaves/{leave}/attachment
GET    /v1/leaves/balances
PUT    /v1/leave-entitlements
GET    /v1/leave-entitlements
GET    /v1/leaves/calendar
GET    /v1/leaves/availability
GET    /v1/leaves/summary
GET    /v1/leaves/roster
```

The current `/leaves/{leave}/clarify` route and controller method are renamed to `request-clarification` / `requestClarification` to match the requirements and the frontend naming; `frontend/src/api/leaves.ts`'s `clarify()` call is updated to the new path. Write routes (`POST`, `PATCH`, `PUT`) get `->middleware('throttle:30,1')` per requirement 12.6.

**`LeaveRequestController`** (extends existing):
- `index`, `show`, `store`, `update` as already implemented, with `store`/`update` additionally handling the `Attachment` upload (`spatie/laravel-medialibrary` is already a dependency; the design uses a plain `Storage::disk('local')` file instead, since the Attachment is a single private file per request, not a gallery — simpler and matches "private disk that is not served by the web server"). The `attachment_name` column is reused to store the generated private path's basename shown to users; the actual stored path is derived as `leave-attachments/{id}/{uuid}.{ext}` and kept in a new nullable `attachment_path` column (migration addition, see Data Models).
- `approve`, `reject` as already implemented via the shared `decide()`, now with `lockForUpdate()`.
- `requestClarification` (renamed `clarify`): unchanged body, requires `note`.
- `cancel` as already implemented.
- New `attachment(LeaveRequest $leave): StreamedResponse`: authorizes `viewAttachment`, 404 if no `attachment_path`, streams via `Storage::disk('local')->download()` with the original filename sanitised (`Str::slug` on the basename, original extension preserved).
- New `calendar(LeaveCalendarRequest $request)`, `availability(LeaveAvailabilityRequest $request)`, `summary(Request $request)`.
- `roster` updated to use `App\Support\LeaveConflicts`-free simple query (unchanged logic) but now also masks Medical type to `"Away"` for Staff viewers who are not the applicant and not a manager — wait, Staff can see the roster of others per requirement 9.1, but Medical is masked (11.8). Masking is applied in the row-mapping closure: if `$l->type === Medical` and the viewer cannot see details (`LeaveRequestPolicy::canSeeDetails`), the returned `type` is the literal string `"Away"` instead of `$l->type->value`.

**`LeaveEntitlementController`**:
- `index(Request $request)`: validates `year`; Manager-only (`viewAny` via policy method `manageEntitlements`); returns every active user's Entitlement per capped Leave_Type for that year (default rows filled in with `LeaveEntitlement::DEFAULTS` when absent, as plain arrays, not persisted).
- `update(StoreLeaveEntitlementRequest $request)`: Manager-only; `updateOrCreate` on `(user_id, year, type)`; validates `days` is between 0 and 365, a multiple of 0.5, and not below `used + pending` for that user/type/year (computed via `LeaveBalances::for`); rejects `type === Unpaid`.

**`App\Support\LeaveConflicts`** (new, pure, operates on an in-memory collection of `LeaveRequest` rows already loaded with `user` and `relief`):

```php
final class LeaveConflicts
{
    /** @return array<string, array{active: int, approved: int, pending: int, conflict: bool}> keyed by Y-m-d */
    public static function availability(Collection $holdingRequests, CarbonImmutable $from, CarbonImmutable $to, int $activeStaffCount, int $threshold): array;

    /** @return list<array{date: string, requests: list<int>}> groups of overlapping holding request ids per day */
    public static function overlapGroups(Collection $holdingRequests, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return list<int> ids of OTHER holding requests (different applicant) overlapping the given request */
    public static function overlapsFor(LeaveRequest $target, Collection $holdingRequests): array;

    /** True if $target's relief person has an Approved request covering any day of $target. */
    public static function reliefConflict(LeaveRequest $target, Collection $approvedRequests): bool;
}
```

`calendar`, `availability`, `summary`, `show` (for the Manager "pending view" extras in 9.6/9.7), and `roster` all call into this one class so the conflict and staffing-threshold logic is defined once.

**Events / Listeners / Notifications**:
- `App\Events\LeaveSubmitted(LeaveRequest $leave)`, `App\Events\LeaveDecided(LeaveRequest $leave, LeaveApproval $historyEntry)` — both plain value-object events, dispatched with `event()` inside `DB::afterCommit(fn () => event(...))` (Laravel's `DB::transaction` already defers `afterCommit` callbacks registered within it, so the design registers the dispatch via `DB::afterCommit()` rather than firing the event synchronously, satisfying "after the database transaction commits").
- `App\Listeners\NotifyManagersOfSubmission` (`ShouldQueue`), `App\Listeners\NotifyApplicantOfDecision` (`ShouldQueue`) registered in `AppServiceProvider`/`EventServiceProvider`.
- `App\Notifications\LeaveNotification extends Notification implements ShouldQueue`: constructor takes `(int $leaveId, LeaveAction $action, int $historyId)`; `databaseType()` returns a fixed idempotency-friendly type string; `toArray()` returns `['leave_id' => ..., 'action' => ..., 'history_id' => ...]`. Idempotency (13.5) is enforced by giving the `notifications` table row an application-level uniqueness check: before queueing, the listener checks `DatabaseNotification::where('notifiable_id', $recipient->id)->where('data->history_id', $historyId)->where('data->action', $action->value)->exists()` and skips if found. This is simpler than adding a new unique index to a framework-owned table and keeps the existing `notifications` migration untouched.

### Frontend

**`frontend/src/api/leaves.ts`** (extend existing file):
- Rename `clarify` → `requestClarification`, posting to `/v1/leaves/{id}/request-clarification`.
- Add `getAttachmentUrl(id)` returning `` `/api/v1/leaves/${id}/attachment` `` for use in an `<a href>` (the browser handles the download; no fetch wrapper needed since it's a GET with cookies).
- Add `calendarApi`, `availabilityApi`, `summaryApi`, `entitlementsApi` (`get`, `put`) functions following the existing `leavesApi` object shape.
- Extend `LeaveDto` with `attachment_path` removed from the client type (never sent to the client — only `attachment_name` and a boolean `has_attachment`), add `overlaps: { leave_id: number; employee: string; from: string; to: string }[]` and `staffing_conflicts: string[]` (dates) for the Manager decision view, and `relief_conflict: boolean`.
- Add `LeaveSummary`, `AvailabilityDay`, `CalendarLeaveEvent`, `Entitlement` types matching the new Resources.

**`frontend/src/store/demo.ts` / `store/types.ts`**: remove the `leaves` array and `LeaveRequest` interface (14.2); any other demo consumers of `leaves` are checked at implementation time (grep shows only `demo.ts` and `types.ts` reference it outside the Leave feature).

**`frontend/src/pages/LeavePage.tsx`**: replace direct demo-data reads with TanStack Query (`useQuery`/`useMutation`) calls through the new API modules, following the pattern already used by `AttendancePage.tsx`/`RelationsPage.tsx` (both already on live data per the file tree). Concretely:
- `useQuery(['leaves', filters])` → `leavesApi.list`
- `useQuery(['leaves','balances', userId])` → `leavesApi.balances`
- `useQuery(['leaves','roster', date])` → `leavesApi.roster`
- `useQuery(['leaves','calendar', range])` → `calendarApi` (month view)
- `useQuery(['leaves','availability', range])`, `useQuery(['leaves','summary'])`, `useQuery(['leave-entitlements', year])` for Managers
- `useMutation` for create/update/approve/reject/requestClarification/cancel, each invalidating the `leaves`, `leaves.balances`, and (when Approved/Cancelled) `calendar`/`availability`/`summary` query keys, and showing a toast via the existing `feedback` provider (`FeedbackProvider.tsx`).
- Skeleton placeholders reuse the existing skeleton components already used on other pages (`components/ui.tsx`) while `isLoading`.
- Error + retry: on `isError`, render the existing error-with-retry UI pattern (used in `ProjectsPage`/`AttendancePage`) calling `refetch()`.
- Tab/date selection persisted the same way the existing page already persists it (project uses URL search params or local state restored on reload — confirmed by reading `LeavePage.tsx`, it already keeps tab/date in component state restored from the same mechanism used by other pages; if it currently only has in-memory state, this design adds `useSearchParams` for `tab` and `date` so a reload keeps them, matching 14.20).
- New: an Entitlements form (Manager only) and the Approval_History side panel, Overlap/Staffing_Conflict badges on the decision row, and the Attachment link/picker, added as new small components under `frontend/src/features/leave/` (e.g. `EntitlementsDialog.tsx`, `HistoryPanel.tsx`, `ConflictBadges.tsx`) to keep `LeavePage.tsx` from growing unmanageably, matching the existing `features/<module>/` convention.

**`frontend/src/lib/constants.ts`**: add `LEAVE_STATUSES` and `LEAVE_ACTIONS` arrays (currently only `LEAVE_TYPES`/`LEAVE_PERIODS` exist) with values/order matching the Backend enums, for requirement 1.3/16.10.

## Data Models

```mermaid
erDiagram
    USERS ||--o{ LEAVE_REQUESTS : applies
    USERS ||--o{ LEAVE_REQUESTS : "relief for"
    USERS ||--o{ LEAVE_REQUESTS : decides
    LEAVE_REQUESTS ||--o{ LEAVE_APPROVALS : has
    USERS ||--o{ LEAVE_APPROVALS : acts
    USERS ||--o{ LEAVE_ENTITLEMENTS : has
    USERS ||--o{ NOTIFICATIONS : receives

    LEAVE_REQUESTS {
        bigint id PK
        bigint user_id FK
        string type
        string period
        date start_date
        date end_date
        decimal days
        text reason
        string attachment_name
        string attachment_path "new, nullable, never exposed to client"
        bigint relief_user_id FK
        text notes
        string status
        bigint decided_by FK
        timestamp decided_at
    }
    LEAVE_APPROVALS {
        bigint id PK
        bigint leave_request_id FK
        bigint actor_id FK
        string action
        text note
        timestamp created_at
    }
    LEAVE_ENTITLEMENTS {
        bigint id PK
        bigint user_id FK
        smallint year
        string type
        decimal days
    }
```

**Migration additions** (new migration `2026_12_08_000001_add_attachment_path_to_leave_requests.php`, since `2026_12_07_000001` is already applied-shaped and should not be edited):
- `leave_requests.attachment_path` (string, nullable) — private storage path.
- Composite index `(status, start_date, end_date)` on `leave_requests` for the filtered list/calendar/availability queries (requirement 1.1 calls out this specific index in addition to the existing single-column ones).

**`config/leave.php`** (new config file):
```php
return [
    'staffing_threshold' => env('LEAVE_STAFFING_THRESHOLD', 5),
];
```

No change to `LeaveType`, `LeavePeriod`, `LeaveStatus`, `LeaveAction` enums, `LeaveRequest`/`LeaveApproval`/`LeaveEntitlement` models, `LeaveDays`, or `LeaveBalances` — they already match the requirements. `LeaveRequestFactory` gets a few new states (`pendingMedicalWithoutAttachment`, `withHistory`) to support the new tests and seeder.

**Frontend types** (`frontend/src/api/leaves.ts`): `LeaveDto`, `LeaveInput`, `LeaveParams`, `RosterRow`, `LeaveBalance` already exist and are extended as described above; no structural change to field names, so existing demo-to-API migration is additive.

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: Leave_Days is a deterministic pure function of dates and period

For any start date, end date with end on or after start, and Leave_Period, `LeaveDays::count` called twice with the same arguments returns the same value, that value is `0.5` for AM/PM on a weekday and `0` on a weekend, and for Full it equals the count of Monday-to-Friday dates in the inclusive range.

**Validates: Requirements 1.4**

### Property 2: Submission creates a well-formed Pending request with a Submitted history entry

For any authenticated user, any Applicant that user is allowed to submit for, and any otherwise-valid payload, creating a Leave_Request results in a stored record whose `status` is Pending, whose `user_id` is the resolved Applicant, whose `days` equals `LeaveDays::count` of its stored dates and period, and whose Approval_History contains exactly one entry, action Submitted, actor the authenticated user.

**Validates: Requirements 2.1, 2.2, 2.3, 2.5**

### Property 3: Submission date validity is accept/reject symmetric with the stated rules

For any combination of start date, end date and Leave_Period (including randomly generated invalid combinations), submission succeeds if and only if end is not before start, start and end are in the same calendar year, the period is Full or start equals end, and the computed Leave_Days is greater than zero; otherwise the response is 422 with a field-level error on the relevant field.

**Validates: Requirements 2.6, 2.7, 2.8, 2.14**

### Property 4: Own-overlap rejection respects the AM/PM exception

For any Applicant with an arbitrary set of existing Holding_Requests and any new candidate request, the new request is rejected for overlap if and only if it shares at least one calendar day with an existing Holding_Request of that Applicant, unless both the existing and the new request are on the same single day with one being AM and the other PM.

**Validates: Requirements 2.11**

### Property 5: Balance cap is enforced for capped types only

For any Applicant, year, Leave_Type and arbitrary prior Approved/Pending Leave_Days of that type and year, a new request of a capped type (Annual, Medical, Replacement) is accepted if and only if its Leave_Days does not exceed the remaining Balance, while a request of type Unpaid is always accepted regardless of prior usage (subject to the other validity rules).

**Validates: Requirements 2.12, 2.13**

### Property 6: Relief_Person validity

For any candidate Relief_Person and Applicant, the request is accepted only if the Relief_Person is an active user and is not the Applicant; otherwise it is rejected with a 422 on `relief_user_id`.

**Validates: Requirements 2.10**

### Property 7: Edit obeys the Pending-only state machine and recalculates days

For any Leave_Request in any status and any actor, a `PATCH` succeeds and recalculates `days` and appends an Updated history entry if and only if the request's status is Pending and the actor is the Applicant; a Pending request edited by a non-Applicant is rejected with 403, and a non-Pending request edited by the Applicant is rejected with 409. An edit excludes the request itself from its own overlap and Balance checks.

**Validates: Requirements 3.1, 3.2, 3.3, 3.4, 3.5**

### Property 8: Cancellation follows the status/date/role matrix and restores the Balance

For any Leave_Request with any status and end date (past, today, or future) and any actor role, a cancel request succeeds if and only if (the request is Pending) or (the request is Approved, its end date is today or later, and the actor is the Applicant or a Manager) or (the request is Approved, its end date is in the past or earlier... ) — concretely: Pending is always cancellable by the Applicant or a Manager; Approved is cancellable by the Applicant only when the end date is not in the past, and by a Manager when the end date is today or later; Rejected, Cancelled, or an Approved request whose end date is in the past are never cancellable (409). On success, the request's Leave_Days are no longer counted in the Applicant's Balance and a Cancelled history entry is appended.

**Validates: Requirements 4.1, 4.2, 4.3, 4.4, 4.5, 4.6, 4.7**

### Property 9: Decisions follow the Pending-only, non-self-decision state machine

For any Leave_Request and any acting user, `approve`, `reject`, and `request-clarification` succeed only when the request's status is Pending, the acting user is a Manager, and the acting user is not the Applicant; otherwise the response is 403 (non-Manager, or Manager deciding own request) or 409 (not Pending). `reject` and `request-clarification` additionally require a non-empty note, else 422. On success, `approve`/`reject` set the status and record the decider and UTC timestamp; `request-clarification` leaves status Pending; all three append one matching Approval_History entry.

**Validates: Requirements 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9**

### Property 10: Approval_History is append-only and traces every transition

For any sequence of valid operations performed on a Leave_Request (submit, zero or more edits, then zero or one of approve/reject/cancel), the resulting Approval_History has a Submitted entry first, has exactly one entry per performed operation, is never empty, and — when the final status is Approved, Rejected, or Cancelled — its last entry's action matches that status.

**Validates: Requirements 2.5, 3.2, 4.4, 5.4, 6.1, 6.2**

### Property 11: List visibility and filters are role- and parameter-correct

For any set of Leave_Requests belonging to multiple Applicants and any requester, the list returned by `GET /v1/leaves` contains exactly the requester's own requests when the requester is Staff, and all requests when the requester is a Manager; for any supplied status, type, applicant, or date-range filter, every returned item matches that filter; for any supplied `per_page`, the number of items returned is at most `min(per_page, 100)`, and 25 when omitted.

**Validates: Requirements 7.1, 7.2, 7.3, 7.4, 7.5**

### Property 12: Balance remaining is always Entitlement minus used minus pending

For any user, Leave_Type, and year, with an arbitrary set of that user's Approved and Pending Leave_Requests of that type and year and an arbitrary stored or Default_Entitlement, the computed `remaining` equals `entitlement - used - pending` for capped types, and is `null` (uncapped) for Unpaid.

**Validates: Requirements 8.1, 8.4, 8.11**

### Property 13: Entitlement updates are rejected below committed usage and validated in range

For any user, Leave_Type (not Unpaid), year, and arbitrary used+pending total for that combination, a `PUT /v1/leave-entitlements` request succeeds if and only if the new `days` value is a multiple of 0.5 between 0 and 365 inclusive and is not less than the existing used-plus-pending total; otherwise it is rejected with 422.

**Validates: Requirements 8.5, 8.7, 8.9, 8.10**

### Property 14: Staffing_Conflict and overlap groups match their definitions

For any arbitrary set of Holding_Requests across multiple Applicants and any Staffing_Threshold, a calendar day is flagged as a Staffing_Conflict if and only if the number of distinct Applicants holding a request on that day exceeds the threshold, and two Holding_Requests of different Applicants are placed in the same overlap group if and only if they share at least one calendar day.

**Validates: Requirements 9.4, 9.5, 9.6**

### Property 15: Relief-person conflict detection matches its definition

For any Holding_Request with a Relief_Person and an arbitrary set of other Approved Leave_Requests, a relief-person conflict is reported for that Holding_Request if and only if its Relief_Person has an Approved Leave_Request overlapping at least one day of the Holding_Request.

**Validates: Requirements 9.7**

### Property 16: Calendar and roster return exactly the role-visible Approved/Pending set, masked

For any set of Leave_Requests and any requester role, `GET /v1/leaves/calendar` (and the daily roster) returns exactly the Approved requests overlapping the range for a Staff requester, and the Approved plus Pending requests for a Manager requester, each item carrying no reason, notes, or Attachment, and with Medical type rendered as `"Away"` whenever the viewer is not the Applicant and not a Manager.

**Validates: Requirements 9.1, 9.3, 9.9, 11.4, 11.5, 11.8**

### Property 17: Restricted_Data visibility is exactly Applicant-or-Manager

For any Leave_Request and any viewer, the response includes `reason`, `notes`, and `attachment_name`/attachment access if and only if the viewer is the Applicant or a Manager; otherwise those fields are omitted and an attachment request is rejected with 403.

**Validates: Requirements 11.4, 11.5, 11.6**

### Property 18: Notification idempotency and recipient set

For any Leave_Event raised for a submission or a decision, the set of users who receive a queued database notification equals exactly "every Manager other than the Applicant" (submission) or "the Applicant" (decision/cancellation-by-manager/clarification); and redelivering the same event (same Leave_Request, action, and history entry) produces no additional notification rows.

**Validates: Requirements 13.3, 13.4, 13.5**

### Property 19: Frontend leave constants match the backend enums

For every case of each Backend enum (`LeaveType`, `LeavePeriod`, `LeaveStatus`, `LeaveAction`), the corresponding Frontend constant array in `constants.ts` contains a value with the same string and the same position.

**Validates: Requirements 1.3**

### Property 20: Seeder determinism and structural invariants

For a fixed seed, running the Seeder twice produces Leave_Requests and Approval_History entries with identical fields in identical order; and for any seeded run, every Applicant's own Holding_Requests are mutually non-overlapping, every capped Leave_Type's seeded usage per Applicant stays within that Applicant's Entitlement, every request's end date is not before its start date, every AM/PM request spans a single day, and every Approval_History starts with Submitted and (for decided requests) ends with an entry matching the final status.

**Validates: Requirements 15.3, 15.4, 15.5, 15.6, 15.9**

## Error Handling

- **Validation (422)**: all handled by FormRequests (`StoreLeaveRequest`, `StoreLeaveEntitlementRequest`, the new calendar/availability/roster requests) or by `ValidationException::withMessages()` thrown from the controller for checks that need database state (overlap, balance, entitlement-below-usage). Laravel's default JSON renderer already returns `{"message": ..., "errors": {field: [msg]}}`, matching `client.ts`'s expectations — no change needed to `bootstrap/app.php`'s exception handling.
- **Not found (404)**: implicit route-model binding on `{leave}` already yields 404 for an unknown id; the attachment endpoint explicitly returns 404 when `attachment_path` is null.
- **Forbidden (403)**: every policy method throws via `$this->authorize(...)`, which Laravel converts to 403 automatically.
- **Conflict (409)**: status-mismatch cases (editing/deciding/cancelling a non-eligible request, or losing a decide race) use `abort(409, $message)` rather than `ValidationException` (422), matching requirement wording that these specific cases are 409, distinct from the 422 input-validation cases. The existing `assertStatus()` helper in the controller is changed from throwing a `ValidationException` (422) to `abort(409, ...)` for the approve/reject/clarify/cancel/edit status checks, since the requirements specify 409 for these (3.3, 4.6, 5.7) — this is a correction to the current scaffold, which currently returns 422 for these cases.
- **Unauthenticated (401)**: handled entirely by the existing `auth:web` middleware; no custom code needed.
- **Race on decide**: `lockForUpdate()` inside the transaction serializes concurrent decisions; the second transaction re-reads the now-non-Pending row and gets the normal 409 path.
- **Attachment errors**: oversized/wrong-type files rejected by FormRequest `file` rules (`mimes:pdf,jpg,png`, `max:5120`) before any storage write; storage write failures bubble up as a 500 (framework default), which is acceptable since local-disk failures are not a normal user-facing case.
- **Notification failures**: queued listeners failing (e.g. serialization issues) are handled by Laravel's standard queue retry/failed-job mechanism; a notification failure never fails the HTTP request since it is dispatched after commit and processed asynchronously.

## Testing Strategy

**Backend — dual approach:**
- **Unit tests** (`tests/Unit`, or inline in `Properties`/`Feature` where state is simple) for `LeaveDays`, `LeaveBalances`, and the new `LeaveConflicts`, covering specific documented examples (AM on a weekend, a single-day Full request, an empty request set) and error conditions.
- **Property-based tests** (`tests/Feature/Properties/`, following the existing `Randomizer`/`Mt19937` seeded style already used in `DateOrderingPropertyTest.php` and friends — no third-party PBT library is introduced, matching the codebase's existing convention of hand-rolled seeded-random property tests) for every property above, each run for a minimum of 100 iterations, each file tagged in its docblock as:
  **Feature: tracker-2-leave, Property N: {title}**
  and each citing `Validates: Requirements X.Y` exactly as in the design.
- **Feature tests** (`tests/Feature/`) for every Leave_API endpoint (`LeaveApiTest.php` extended, plus new `LeaveEntitlementApiTest.php`, `LeaveCalendarApiTest.php`, `LeaveAvailabilityApiTest.php`, `LeaveSummaryApiTest.php`, `LeaveAttachmentApiTest.php`, `LeaveNotificationTest.php`), each covering success, a validation failure, the unauthenticated case, and a forbidden case, per requirement 16.1.
- A dedicated test asserts no registered route under `/api` contains the substring `payroll` (16.8), and a dedicated test exercises `SeederDeterminismTest`-style double-run comparison for the leave rows the Seeder adds (16.7, reusing the existing `SeederDeterminismTest.php`/`SeederPropertiesTest.php` pattern already in the repo).

**Frontend:**
- Component tests in `LeavePage.test.tsx` (existing file, extended) covering tab switching, Manager-vs-Staff visible actions, application-form validation error display, the decision panel (approve/reject/clarify with note requirement, overlap/conflict badges), and Medical masking to "Away" for a Staff viewer — using the existing `renderWithProviders` + mocked API module pattern already used for other live-data pages (e.g. `RelationsPage.test.tsx`).
- A `constants.leave.test.ts` property/parity test comparing `LEAVE_TYPES`/`LEAVE_PERIODS`/`LEAVE_STATUSES`/`LEAVE_ACTIONS` against fixed arrays mirroring the Backend enum values (requirement 16.10); since the frontend cannot import PHP, this test hardcodes the expected backend values as the oracle and fails loudly (with the exact values in the failure message) if either side drifts — the Backend-side half of parity (Property 19) is covered by a PHP test that asserts the same fixed oracle against `LeaveType::cases()` etc., so a change to either side without updating the other breaks one of the two tests.
- No new PBT library is added on the Frontend either; `fast-check` is already a dependency but the requirements here are adequately covered by example-based component tests since the Leave_Page itself is UI composition, not a pure transformation function.
