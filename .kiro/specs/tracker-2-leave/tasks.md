# Implementation Plan: Leave Module

## Overview

Convert the feature design into a series of prompts for a code-generation LLM that will implement each step with incremental progress. Make sure that each prompt builds on the previous prompts, and ends with wiring things together. There should be no hanging or orphaned code that isn't integrated into a previous step. Focus ONLY on tasks that involve writing, modifying, or testing code.

Backend work is PHP/Laravel; frontend work is TypeScript/React, matching the existing codebase.

## Tasks

- [x] 1. Backend schema and config additions
  - Create migration `2026_12_08_000001_add_attachment_path_to_leave_requests.php` adding nullable `attachment_path` and a composite index on `(status, start_date, end_date)` to `leave_requests`
  - Create `config/leave.php` with `staffing_threshold` read from `env('LEAVE_STAFFING_THRESHOLD', 5)`
  - Add `attachment_path` to `LeaveRequest::$fillable` and keep it out of `LeaveRequestResource`
  - _Requirements: 1.1, 9.10, 11.1_

- [x] 2. Fix status-transition error codes and add row locking
  - [x] 2.1 Change `LeaveRequestController::assertStatus` to `abort(409, $message)` instead of throwing a `ValidationException`, and add `lockForUpdate()` to the leave fetch inside the `decide()` transaction
    - _Requirements: 3.3, 4.6, 5.7, 5.10_
  - [x] 2.2 Write property test for the decision state machine
    - **Property 9: Decisions follow the Pending-only, non-self-decision state machine**
    - **Validates: Requirements 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9**
  - [x] 2.3 Write property test for the cancel state machine
    - **Property 8: Cancellation follows the status/date/role matrix and restores the Balance**
    - **Validates: Requirements 4.1, 4.2, 4.3, 4.4, 4.5, 4.6, 4.7**
  - [x] 2.4 Write property test for the edit state machine
    - **Property 7: Edit obeys the Pending-only state machine and recalculates days**
    - **Validates: Requirements 3.1, 3.2, 3.3, 3.4, 3.5**

- [x] 3. Submission validation: dates, relief person, and history
  - [x] 3.1 Extend `StoreLeaveRequest::after()` to reject mismatched calendar years (2.14) and confirm existing AM/PM-single-day and relief-person-not-applicant checks remain; extend `LeaveRequestController::assertBookable` to also validate the Relief_Person is an active user via the FormRequest `exists` rule (already present) and surface the overlap message with the conflicting dates named (2.11)
    - _Requirements: 2.6, 2.7, 2.8, 2.10, 2.11, 2.14_
  - [x] 3.2 Write property test for submission date validity
    - **Property 3: Submission date validity is accept/reject symmetric with the stated rules**
    - **Validates: Requirements 2.6, 2.7, 2.8, 2.14**
  - [x] 3.3 Write property test for own-overlap rejection with the AM/PM exception
    - **Property 4: Own-overlap rejection respects the AM/PM exception**
    - **Validates: Requirements 2.11**
  - [x] 3.4 Write property test for Relief_Person validity
    - **Property 6: Relief_Person validity**
    - **Validates: Requirements 2.10**
  - [x] 3.5 Write property test for submission invariants (status, applicant, history)
    - **Property 2: Submission creates a well-formed Pending request with a Submitted history entry**
    - **Validates: Requirements 2.1, 2.2, 2.3, 2.5**
  - [x] 3.6 Write unit test for the Medical-without-attachment acceptance case
    - _Requirements: 2.9_

- [x] 4. Balance cap enforcement and Approval_History shape
  - [x] 4.1 Confirm `LeaveRequestController::assertBookable` already applies the Balance cap for capped types and no cap for Unpaid; add the error message naming the available Balance (2.12) if not already present
    - _Requirements: 2.12, 2.13_
  - [x] 4.2 Write property test for the Balance cap
    - **Property 5: Balance cap is enforced for capped types only**
    - **Validates: Requirements 2.12, 2.13**
  - [x] 4.3 Write property test for Approval_History append-only shape across operation sequences
    - **Property 10: Approval_History is append-only and traces every transition**
    - **Validates: Requirements 2.5, 3.2, 4.4, 5.4, 6.1, 6.2**
  - [x] 4.4 Write unit test that no delete route exists for `leaves` and that `show` returns history in chronological order
    - _Requirements: 6.1, 6.2, 6.4_

- [x] 5. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 6. List, filter, and activity logging
  - [x] 6.1 Confirm `LeaveRequestController::index` filters by status/type/user_id/date-range, clamps `per_page` to a max of 100 defaulting to 25, returns 422 on invalid filter values, and eager-loads `user`, `relief`, `decider`
    - _Requirements: 7.1, 7.2, 7.3, 7.4, 7.5, 7.6, 7.7_
  - [x] 6.2 Confirm `LeaveRequest::getActivitylogOptions()` excludes `reason`, `notes`, `attachment_name`, `attachment_path` from logged properties
    - _Requirements: 6.3_
  - [x] 6.3 Write property test for list visibility and filters
    - **Property 11: List visibility and filters are role- and parameter-correct**
    - **Validates: Requirements 7.1, 7.2, 7.3, 7.4, 7.5**
  - [x] 6.4 Write unit test asserting `index` issues a constant number of queries regardless of result count (no N+1)
    - _Requirements: 7.7_

- [x] 7. Entitlement endpoints
  - [x] 7.1 Create `App\Http\Requests\StoreLeaveEntitlementRequest` validating `user_id`, `year`, `type` (not Unpaid), and `days` (multiple of 0.5, 0 to 365)
    - _Requirements: 8.5, 8.9, 8.10_
  - [x] 7.2 Create `App\Http\Resources\LeaveEntitlementResource`
    - _Requirements: 8.5, 8.6_
  - [x] 7.3 Create `App\Http\Controllers\LeaveEntitlementController` with `index` (Manager-only, returns every active user's Entitlement per capped type for a year, filling Default_Entitlement where absent) and `update` (Manager-only, `updateOrCreate`, rejects below used+pending via `LeaveBalances::for`)
    - _Requirements: 8.2, 8.3, 8.4, 8.5, 8.6, 8.7, 8.8_
  - [x] 7.4 Add `manageEntitlements` to `LeaveRequestPolicy` (or a new `LeaveEntitlementPolicy`) and register the Gate binding in `AppServiceProvider`
    - _Requirements: 8.3, 8.8_
  - [x] 7.5 Register `GET /v1/leave-entitlements` and `PUT /v1/leave-entitlements` routes under the `v1` group with `throttle:30,1` on the write route
    - _Requirements: 8.5, 8.6, 12.5, 12.6_
  - [x] 7.6 Write property test for the Balance remaining formula
    - **Property 12: Balance remaining is always Entitlement minus used minus pending**
    - **Validates: Requirements 8.1, 8.4, 8.11**
  - [x] 7.7 Write property test for Entitlement update validation
    - **Property 13: Entitlement updates are rejected below committed usage and validated in range**
    - **Validates: Requirements 8.5, 8.7, 8.9, 8.10**
  - [x] 7.8 Write feature test for `GET`/`PUT /v1/leave-entitlements` covering success, validation failure, unauthenticated, and forbidden (Staff) cases
    - _Requirements: 8.2, 8.3, 8.5, 8.6, 8.8, 16.1_

- [x] 8. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 9. Conflict detection support class
  - [x] 9.1 Create `App\Support\LeaveConflicts` with `availability()`, `overlapGroups()`, `overlapsFor()`, and `reliefConflict()` as pure functions over passed-in collections, per the design's class signature
    - _Requirements: 9.4, 9.5, 9.6, 9.7_
  - [x] 9.2 Write property test for Staffing_Conflict and overlap groups
    - **Property 14: Staffing_Conflict and overlap groups match their definitions**
    - **Validates: Requirements 9.4, 9.5, 9.6**
  - [x] 9.3 Write property test for relief-person conflict detection
    - **Property 15: Relief-person conflict detection matches its definition**
    - **Validates: Requirements 9.7**

- [x] 10. Calendar, availability, and pending-view conflict annotations
  - [x] 10.1 Create `App\Http\Requests\LeaveCalendarRequest` and `LeaveAvailabilityRequest` validating the date range (max 93 days, start not after end)
    - _Requirements: 9.2_
  - [x] 10.2 Add `LeaveRequestController::calendar()` returning Approved Leave_Requests for all roles and additionally Pending ones for Managers, each with Applicant, Leave_Type, Leave_Period, start date, end date, and Medical masked to "Away" for non-Manager non-Applicant viewers
    - _Requirements: 9.1, 9.3, 11.8_
  - [x] 10.3 Add `LeaveRequestController::availability()` (Manager-only) returning per-day active-staff/approved/pending counts, the Staffing_Conflict flag, and overlap groups via `LeaveConflicts`
    - _Requirements: 9.4, 9.5, 9.8_
  - [x] 10.4 Extend `LeaveRequestController::show()` to include, for a Manager viewing a Pending Leave_Request, the overlapping Holding_Requests of other Applicants, any Staffing_Conflict days approval would cause, and a relief-person conflict flag, via `LeaveConflicts`
    - _Requirements: 9.6, 9.7_
  - [x] 10.5 Register `GET /v1/leaves/calendar` and `GET /v1/leaves/availability` routes
    - _Requirements: 9.1, 9.4_
  - [x] 10.6 Extend `CalendarController::index` leave-event block to omit Restricted_Data (already the case) and confirm it scopes to the requester's Role-visible Leave_Requests
    - _Requirements: 9.9_
  - [x] 10.7 Write property test for calendar/roster role-visible set and Medical masking
    - **Property 16: Calendar and roster return exactly the role-visible Approved/Pending set, masked**
    - **Validates: Requirements 9.1, 9.3, 9.9, 11.4, 11.5, 11.8**
  - [x] 10.8 Write feature test for `GET /v1/leaves/calendar` and `GET /v1/leaves/availability` covering success, validation failure (range > 93 days, inverted range), unauthenticated, and forbidden (Staff requesting availability)
    - _Requirements: 9.2, 9.8, 16.1_

- [x] 11. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 12. Restricted data visibility, Medical masking, and attachments
  - [x] 12.1 Add `LeaveRequestPolicy::canSeeDetails(User $user, LeaveRequest $leave)` (true iff Applicant or Manager) and use it in `LeaveRequestResource` to omit `reason`, `notes`, and `attachment_name` when false, and in `roster()` to mask Medical type to `"Away"`
    - _Requirements: 11.4, 11.5, 11.8_
  - [x] 12.2 Add FormRequest file rules for Attachment upload (`mimes:pdf,jpg,png`, `max:5120`) in `StoreLeaveRequest`, store to the private `local` disk under `leave-attachments/{id}/{uuid}.{ext}`, set `attachment_path` and `attachment_name`, and delete the previous file when replaced on update
    - _Requirements: 3.6, 11.1, 11.2_
  - [x] 12.3 Add `LeaveRequestController::attachment(LeaveRequest $leave)` streaming the file via `Storage::disk('local')->download()` with a sanitised filename, 404 when no attachment, 403 when the viewer cannot see details
    - _Requirements: 11.3, 11.6, 11.7, 11.10_
  - [x] 12.4 Register `GET /v1/leaves/{leave}/attachment` route
    - _Requirements: 11.3_
  - [x] 12.5 Write property test for Restricted_Data visibility
    - **Property 17: Restricted_Data visibility is exactly Applicant-or-Manager**
    - **Validates: Requirements 11.4, 11.5, 11.6**
  - [x] 12.6 Write feature test for the attachment endpoint covering success, missing attachment (404), forbidden viewer (403), unauthenticated (401), and an oversized/wrong-type upload rejection (422)
    - _Requirements: 11.2, 11.3, 11.6, 11.7, 16.1_
  - [x] 12.7 Write unit test confirming no Restricted_Data or Attachment content appears in a logged request/response (inspect the activity log and application log output of a submission)
    - _Requirements: 11.9_

- [x] 13. Rename clarify to request-clarification and finalise authorisation
  - [x] 13.1 Rename `LeaveRequestController::clarify` to `requestClarification`, update the route to `POST /v1/leaves/{leave}/request-clarification`, and update `frontend/src/api/leaves.ts`'s `clarify()` call site and name to `requestClarification`
    - _Requirements: 5.3_
  - [x] 13.2 Add `throttle:30,1` to all Leave_API write routes (`POST`, `PATCH`, `PUT`) in `routes/api.php`
    - _Requirements: 12.6_
  - [x] 13.3 Write feature test asserting an unauthenticated request to every Leave_API route returns 401
    - _Requirements: 12.2, 16.1_
  - [x] 13.4 Write feature test asserting a Staff user requesting another user's Leave_Request, balances, availability, or Overlap data receives 403
    - _Requirements: 8.3, 9.8, 12.3, 12.4, 16.1_
  - [x] 13.5 Write unit test asserting no registered route under `/api` contains the substring "payroll"
    - _Requirements: 16.8_

- [x] 14. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 15. Leave summary endpoint
  - [x] 15.1 Add `LeaveRequestController::summary()` returning today's Roster, Approved leave starting within the next 14 days, the user's own Balance totals, and for Managers the count of Pending Leave_Requests plus the five oldest, all computed from the database
    - _Requirements: 10.1, 10.2, 10.5_
  - [x] 15.2 Create `App\Http\Requests\LeaveRosterRequest` validating the required `date` parameter and confirm `roster()` returns Leave_Period and Relief_Person per Applicant
    - _Requirements: 10.3, 10.4_
  - [x] 15.3 Register `GET /v1/leaves/summary` route
    - _Requirements: 10.1_
  - [x] 15.4 Write feature test for `GET /v1/leaves/summary` and `GET /v1/leaves/roster` covering success, missing/invalid date (422), and unauthenticated cases
    - _Requirements: 10.1, 10.2, 10.3, 10.4, 16.1_

- [x] 16. Notification events and listeners
  - [x] 16.1 Create `App\Events\LeaveSubmitted` and `App\Events\LeaveDecided` value-object events
    - _Requirements: 13.1, 13.2_
  - [x] 16.2 Create `App\Notifications\LeaveNotification` (`ShouldQueue`, `via = ['database']`, `toArray` returns only `leave_id`, `action`, `history_id`)
    - _Requirements: 13.6_
  - [x] 16.3 Create `App\Listeners\NotifyManagersOfSubmission` and `App\Listeners\NotifyApplicantOfDecision` (`ShouldQueue`), each checking for an existing notification with the same recipient, action, and `history_id` before queueing a new one
    - _Requirements: 13.3, 13.4, 13.5_
  - [x] 16.4 Register the event-to-listener mapping in the application's event service provider/registration, and dispatch both events via `DB::afterCommit()` from `LeaveRequestController::store()` and `decide()`/`requestClarification()`/`cancel()`
    - _Requirements: 13.1, 13.2_
  - [x] 16.5 Write property test for notification recipients and idempotency
    - **Property 18: Notification idempotency and recipient set**
    - **Validates: Requirements 13.3, 13.4, 13.5**
  - [x] 16.6 Write unit test asserting no email channel is used and no Gmail interface is called by the listeners
    - _Requirements: 13.7_

- [x] 17. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 18. Frontend constants and API client extensions
  - [x] 18.1 Add `LEAVE_STATUSES` and `LEAVE_ACTIONS` to `frontend/src/lib/constants.ts` matching the Backend enum values and order
    - _Requirements: 1.3_
  - [x] 18.2 Extend `frontend/src/api/leaves.ts`: rename `clarify` to `requestClarification` pointing at the new route, add `getAttachmentUrl`, `calendarApi`, `availabilityApi`, `summaryApi`, `entitlementsApi`, and extend `LeaveDto`/add `LeaveSummary`, `AvailabilityDay`, `CalendarLeaveEvent`, `Entitlement` types matching the new Resources
    - _Requirements: 14.1_
  - [x] 18.3 Write a parity test comparing `LEAVE_TYPES`, `LEAVE_PERIODS`, `LEAVE_STATUSES`, `LEAVE_ACTIONS` against a fixed oracle array mirroring the Backend enum values
    - **Property 19: Frontend leave constants match the backend enums**
    - **Validates: Requirements 1.3**

- [x] 19. Remove demo leave data
  - [x] 19.1 Remove the `leaves` collection from `frontend/src/store/demo.ts` and the `LeaveRequest` interface and its usage from `frontend/src/store/types.ts`
    - _Requirements: 14.2_

- [x] 20. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [x] 21. Leave page data wiring
  - [x] 21.1 Wire `LeavePage.tsx`'s Daily Leave tab to `leavesApi.roster`, `calendarApi`, `availabilityApi` (Managers), and `summaryApi` via TanStack Query, with skeleton placeholders while loading and an error-with-retry state on failure
    - _Requirements: 14.4, 14.5, 14.6, 14.7, 14.8_
  - [x] 21.2 Wire the All Leave / My Leave tab to `leavesApi.list` (server pagination, status/type/period/search filters) and `leavesApi.balances`, rendering the columns and Balance figures from Requirement 14
    - _Requirements: 14.9, 14.10, 14.11_
  - [x] 21.3 Persist the selected tab and date in the URL (e.g. via `useSearchParams`) so a reload restores them
    - _Requirements: 14.20_
  - [x] 21.4 Write component tests for tab switching, skeleton/error states, and data persistence across reload
    - _Requirements: 14.4, 14.5, 14.20_

- [x] 22. Leave page forms and actions
  - [x] 22.1 Build the application form (create/edit) with all Requirement 2 fields, an Attachment file picker, a Relief_Person selector fed from active users, and field-level error messages mapped from `ApiError.errors`
    - _Requirements: 14.12, 14.13_
  - [x] 22.2 Add Edit/Cancel actions gated by `LeaveDto.can`, with a confirmation step before calling cancel
    - _Requirements: 14.13, 14.18_
  - [x] 22.3 Add the Manager decision panel (Approve, Reject, Request clarification) with a required note field for Reject/Request clarification, and Overlap/Staffing_Conflict warnings sourced from the extended `show` response
    - _Requirements: 14.14_
  - [x] 22.4 Add `frontend/src/features/leave/HistoryPanel.tsx` showing the Approval_History side panel
    - _Requirements: 14.15_
  - [x] 22.5 Wire all mutations (create, update, approve, reject, requestClarification, cancel) to invalidate the relevant query keys and show a toast via the existing feedback provider
    - _Requirements: 14.17_
  - [x] 22.6 Write component tests for the application form's validation errors, the decision panel (including the note requirement and conflict warnings), Edit/Cancel visibility, and the cancel confirmation step
    - _Requirements: 14.12, 14.13, 14.14, 14.18_

- [x] 23. Leave page Medical masking, status labels, entitlements form, and responsive layout
  - [x] 23.1 Ensure the Daily Leave tab and any roster/calendar rendering show `"Away"` instead of the Leave_Type for Medical leave of other users, matching the API's masking
    - _Requirements: 14.6_
  - [x] 23.2 Ensure every Leave_Status is rendered with a text label, not colour alone
    - _Requirements: 14.11_
  - [x] 23.3 Add `frontend/src/features/leave/EntitlementsDialog.tsx` (Manager only) to view and change Entitlements via `entitlementsApi`
    - _Requirements: 14.16_
  - [x] 23.4 Ensure tables in the Leave_Page render as stacked cards or horizontally scrollable regions below 768px without clipped content, and that the page works in both themes with keyboard operability and a visible focus indicator
    - _Requirements: 14.19, 14.21_
  - [x] 23.5 Write component tests for Medical masking to "Away", status text labels, and the Entitlements dialog (Manager-only visibility and submission)
    - _Requirements: 14.6, 14.11, 14.16_

- [x] 24. Backend seeder updates
  - [x] 24.1 Extend the existing leave-seeding logic (`OperationsSeeder::seedLeave`) to guarantee at least one date with a Staffing_Conflict and at least one Pending Leave_Request with an Overlap, while keeping each Applicant's own Holding_Requests non-overlapping and within Entitlement per capped type
    - _Requirements: 15.2, 15.4, 15.5, 15.7_
  - [x] 24.2 Confirm every seeded Leave_Request gets a consistent Approval_History (Submitted first, a final entry matching status for decided requests, decider/timestamp set only when decided) and uses only fictional reasons/attachment names
    - _Requirements: 15.6, 15.8_
  - [x] 24.3 Confirm the Seeder does not run demo leave seeding in the production environment
    - _Requirements: 15.10_
  - [x] 24.4 Write property test for seeder determinism and structural invariants
    - **Property 20: Seeder determinism and structural invariants**
    - **Validates: Requirements 15.3, 15.4, 15.5, 15.6, 15.9**
  - [x] 24.5 Write unit test asserting the Seeder creates 60 Leave_Requests with a mix of all four Leave_Types, all three Leave_Periods, and all four Leave_Statuses, including leave today and within the next 14 days
    - _Requirements: 15.1, 15.2_

- [x] 25. Final checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

## Notes

- Tasks marked with `*` are optional and can be skipped for faster MVP; they are not implemented as part of executing the parent task automatically.
- Property tests follow the repository's existing seeded-`Randomizer` convention (see `tests/Feature/Properties/`), not a third-party PBT library, for consistency with the codebase.
- Each task references specific requirement clauses for traceability.
- Checkpoints ensure incremental validation; run `php artisan test`, `npm run lint`, and `npm run build` at each checkpoint.

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1"] },
    { "id": 1, "tasks": ["2.1"] },
    { "id": 2, "tasks": ["2.2", "2.3", "2.4", "3.1"] },
    { "id": 3, "tasks": ["3.2", "3.3", "3.4", "3.5", "3.6", "4.1"] },
    { "id": 4, "tasks": ["4.2", "4.3", "4.4", "6.1", "6.2"] },
    { "id": 5, "tasks": ["6.3", "6.4", "5"] },
    { "id": 6, "tasks": ["7.1"] },
    { "id": 7, "tasks": ["7.2"] },
    { "id": 8, "tasks": ["7.3"] },
    { "id": 9, "tasks": ["7.4"] },
    { "id": 10, "tasks": ["7.5"] },
    { "id": 11, "tasks": ["7.6", "7.7", "7.8", "9.1"] },
    { "id": 12, "tasks": ["9.2", "9.3", "8"] },
    { "id": 13, "tasks": ["10.1"] },
    { "id": 14, "tasks": ["10.2", "10.3", "10.4"] },
    { "id": 15, "tasks": ["10.5", "10.6"] },
    { "id": 16, "tasks": ["10.7", "10.8", "11"] },
    { "id": 17, "tasks": ["12.1", "12.2"] },
    { "id": 18, "tasks": ["12.3"] },
    { "id": 19, "tasks": ["12.4"] },
    { "id": 20, "tasks": ["12.5", "12.6", "12.7", "13.1"] },
    { "id": 21, "tasks": ["13.2"] },
    { "id": 22, "tasks": ["13.3", "13.4", "13.5", "14"] },
    { "id": 23, "tasks": ["15.1", "15.2"] },
    { "id": 24, "tasks": ["15.3"] },
    { "id": 25, "tasks": ["15.4", "16.1"] },
    { "id": 26, "tasks": ["16.2"] },
    { "id": 27, "tasks": ["16.3"] },
    { "id": 28, "tasks": ["16.4"] },
    { "id": 29, "tasks": ["16.5", "16.6", "17"] },
    { "id": 30, "tasks": ["18.1", "18.2"] },
    { "id": 31, "tasks": ["18.3", "19.1"] },
    { "id": 32, "tasks": ["20"] },
    { "id": 33, "tasks": ["21.1", "21.2", "21.3"] },
    { "id": 34, "tasks": ["21.4", "22.1"] },
    { "id": 35, "tasks": ["22.2", "22.3", "22.4"] },
    { "id": 36, "tasks": ["22.5"] },
    { "id": 37, "tasks": ["22.6", "23.1", "23.2", "23.3", "23.4"] },
    { "id": 38, "tasks": ["23.5", "24.1"] },
    { "id": 39, "tasks": ["24.2", "24.3"] },
    { "id": 40, "tasks": ["24.4", "24.5"] },
    { "id": 41, "tasks": ["25"] }
  ]
}
```
