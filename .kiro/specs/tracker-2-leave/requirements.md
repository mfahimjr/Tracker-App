# Requirements Document

## Introduction

This spec covers the Leave module of Phase 2 of the Tracker 2.0 upgrade (see `Tracker_2.0_Master_Prompt.docx`, section 9, with sections 2, 6, 18, 22 to 26 and 28). It follows `tracker-2-foundation`, which made Projects and the Dashboard persistent, and `tracker-ui-refresh`, which added the Daily Leave and All Leave / My Leave tabs.

The Leave page currently runs on in-memory demo data (`frontend/src/store/demo.ts`, type `LeaveRequest` in `store/types.ts`). It has no approval workflow, balances, calendar or conflict detection. This spec replaces that state with a persistent Laravel API under `/api/v1/leaves` and wires the existing page to it.

Existing groundwork in the repository, which this spec builds on and may amend:

- Enums `LeaveType`, `LeavePeriod`, `LeaveStatus` and `LeaveAction` in `App\Enums`.
- Models `LeaveRequest`, `LeaveApproval` and `LeaveEntitlement`, the migration `2026_12_07_000001_create_leave_tables.php`, and the helper `App\Support\LeaveDays`.
- No leave controller, FormRequest, Resource, Policy, route, factory or seeder exists yet.

In scope: the application, approval workflow, balances and entitlements, calendar and availability, restricted medical attachments and confidential reasons, notification hooks, authorisation, synthetic seed data and tests.

Out of scope: e-Attendance, the notification centre (screens, unread counts, mark-as-read), Gmail and email sending, and any payroll linkage. Payroll was removed in `tracker-2-foundation` and leave carries no salary, deduction or pay data.

Assumptions taken without asking, to be confirmed at review:

- CEO and Admin act as leave managers. Staff are applicants only.
- A manager cannot decide their own application. Another manager decides it.
- "Request clarification" keeps the application Pending and records a history entry. The four statuses stay Pending, Approved, Rejected and Cancelled.
- The existing Delete action is replaced by Cancel, so approval history is never lost.
- Notification hooks are Laravel events plus queued database notifications, with no user interface. The notification centre belongs to a later spec.

## Glossary

- **Tracker**: The Tracker 2.0 web application, comprising the Frontend and the Backend.
- **Frontend**: The React and TypeScript single-page application in `frontend/`.
- **Backend**: The Laravel API in `backend/`.
- **Leave_API**: The Backend endpoints under `/api/v1/leaves` and `/api/v1/leave-entitlements`.
- **Leave_Page**: The Frontend page `LeavePage.tsx` with the tabs Daily Leave and All Leave (Manager) or My Leave (Staff).
- **Role**: One of CEO, Admin or Staff.
- **Manager**: A user whose Role is CEO or Admin.
- **Applicant**: The user for whom a Leave_Request is made.
- **Leave_Request**: One leave application with Applicant, Leave_Type, start date, end date, Leave_Period, reason, optional attachment, optional Relief_Person and notes.
- **Leave_Type**: One of Annual, Medical, Unpaid or Replacement.
- **Leave_Period**: One of Full (full day), AM (morning) or PM (afternoon).
- **Leave_Status**: One of Pending, Approved, Rejected or Cancelled.
- **Leave_Action**: One of Submitted, Updated, Approved, Rejected, Cancelled or Clarification requested.
- **Approval_History**: The append-only list of Leave_Action entries of a Leave_Request, each with actor, action, optional note and UTC timestamp.
- **Relief_Person**: The active user who covers the Applicant's work during the leave.
- **Leave_Days**: The working days a Leave_Request uses. Saturdays and Sundays are not counted. A Leave_Period of AM or PM counts as 0.5 day.
- **Entitlement**: The number of days of one Leave_Type granted to one user for one calendar year.
- **Default_Entitlement**: The Entitlement used when a user has no stored Entitlement row for the year: Annual 14, Medical 14, Replacement 5. Unpaid has no cap.
- **Balance**: For one user, Leave_Type and year, the Entitlement minus the Leave_Days of Approved Leave_Requests (used) minus the Leave_Days of Pending Leave_Requests (pending).
- **Holding_Request**: A Leave_Request whose Leave_Status is Pending or Approved.
- **Overlap**: Two Holding_Requests of different Applicants that share at least one calendar day.
- **Staffing_Conflict**: A calendar day on which the number of distinct Applicants with a Holding_Request exceeds the Staffing_Threshold.
- **Staffing_Threshold**: The configured maximum number of staff allowed on leave on the same day. The default is 5 and the value is set in `config/leave.php`.
- **Restricted_Data**: The reason, notes and attachment of a Leave_Request.
- **Attachment**: A supporting file (PDF, JPG or PNG, at most 5 MB) stored on a private disk.
- **Roster**: The list of Applicants with an Approved Leave_Request on a given day.
- **Leave_Event**: A Laravel event dispatched when a Leave_Request is submitted or decided.
- **Seeder**: The deterministic Laravel `DemoSeeder` that creates Synthetic_Data.
- **Synthetic_Data**: Fictional data created by the Seeder, using `example.com` addresses and no real personal data.
- **Policy**: A Laravel authorization policy that decides whether a user may act on a record.

## Requirements

### Requirement 1: Leave data model and enums

**User Story:** As a developer, I want leave stored in relational tables with shared enums, so that leave data persists and stays consistent between Backend and Frontend.

#### Acceptance Criteria

1. THE Backend SHALL store Leave_Requests, Approval_History entries and Entitlements in the tables `leave_requests`, `leave_approvals` and `leave_entitlements`, created by migrations, with foreign keys, an index on each foreign key and an index on the filtered columns `status`, `start_date` and `end_date`.
2. THE Backend SHALL define Leave_Type, Leave_Period, Leave_Status and Leave_Action as PHP backed enums in `App\Enums`.
3. THE Frontend constants in `frontend/src/lib/constants.ts` SHALL define Leave_Type, Leave_Period, Leave_Status and Leave_Action with the same names, values and order as the Backend enums.
4. THE Backend SHALL store Leave_Days with one decimal place and SHALL calculate Leave_Days with `App\Support\LeaveDays` when a Leave_Request is created or its dates or period change.
5. THE Backend SHALL contain no payroll column, table, route or permission related to leave.
6. THE Backend SHALL provide a factory for Leave_Request and Leave_Entitlement.

### Requirement 2: Apply for leave

**User Story:** As a staff member, I want to apply for leave with all the relevant details, so that my manager can decide on it.

#### Acceptance Criteria

1. WHEN an authenticated user submits valid data to `POST /api/v1/leaves`, THE Leave_API SHALL create a Leave_Request with the Leave_Status Pending and return it with status 201.
2. THE Leave_API SHALL accept the fields Leave_Type, start date, end date, Leave_Period, reason, Attachment, Relief_Person and notes.
3. WHEN a Leave_Request is created, THE Leave_API SHALL set the Applicant to the authenticated user.
4. WHERE the authenticated user is a Manager and the request names another active user as Applicant, THE Leave_API SHALL create the Leave_Request for that Applicant.
5. WHEN a Leave_Request is created, THE Leave_API SHALL add a Submitted entry to its Approval_History with the acting user.
6. IF the end date is earlier than the start date, THEN THE Leave_API SHALL respond with status 422 and a field-level message on the end date.
7. IF the Leave_Period is AM or PM and the start date differs from the end date, THEN THE Leave_API SHALL respond with status 422.
8. IF the Leave_Request covers no working day, THEN THE Leave_API SHALL respond with status 422.
9. IF the Leave_Type is Medical and no Attachment is supplied, THEN THE Leave_API SHALL accept the Leave_Request and mark it as awaiting a supporting document.
10. IF the Relief_Person is the Applicant or is not an active user, THEN THE Leave_API SHALL respond with status 422.
11. IF the new Leave_Request overlaps a Holding_Request of the same Applicant, THEN THE Leave_API SHALL respond with status 422 and name the conflicting dates.
12. IF the Leave_Type is Annual, Medical or Replacement and the Leave_Days exceed the Applicant's available Balance for the start-date year, THEN THE Leave_API SHALL respond with status 422 and state the available Balance.
13. WHERE the Leave_Type is Unpaid, THE Leave_API SHALL apply no Balance limit.
14. IF the start date and end date fall in different calendar years, THEN THE Leave_API SHALL respond with status 422.
15. THE Leave_API SHALL validate all input in FormRequest classes and return output through API Resources.

### Requirement 3: Edit a leave application

**User Story:** As an applicant, I want to correct my application before it is decided, so that I do not have to cancel and resubmit.

#### Acceptance Criteria

1. WHEN the Applicant submits valid data to `PATCH /api/v1/leaves/{id}` for a Pending Leave_Request, THE Leave_API SHALL update only the supplied fields and return the Leave_Request.
2. WHEN a Leave_Request is updated, THE Leave_API SHALL recalculate Leave_Days and add an Updated entry to its Approval_History.
3. IF the Leave_Request is Approved, Rejected or Cancelled, THEN THE Leave_API SHALL respond with status 409 to an edit.
4. IF a user other than the Applicant submits an edit, THEN THE Leave_API SHALL respond with status 403.
5. THE Leave_API SHALL apply the validation of Requirement 2 to an edit, excluding the edited Leave_Request from the overlap and Balance checks.
6. WHEN the Attachment is replaced, THE Leave_API SHALL delete the previous file from private storage.

### Requirement 4: Cancel a leave application

**User Story:** As an applicant, I want to cancel leave I no longer need, so that my balance and the team calendar stay correct.

#### Acceptance Criteria

1. WHEN the Applicant requests `POST /api/v1/leaves/{id}/cancel` for a Pending Leave_Request, THE Leave_API SHALL set the Leave_Status to Cancelled.
2. WHEN the Applicant requests cancellation of an Approved Leave_Request whose end date is today or later, THE Leave_API SHALL set the Leave_Status to Cancelled.
3. WHERE the authenticated user is a Manager, THE Leave_API SHALL allow cancelling any Pending Leave_Request and any Approved Leave_Request whose end date is today or later.
4. WHEN a Leave_Request is cancelled, THE Leave_API SHALL add a Cancelled entry with the acting user and optional note to its Approval_History.
5. WHEN a Leave_Request is cancelled, THE Leave_API SHALL return its Leave_Days to the Applicant's Balance.
6. IF the Leave_Request is Rejected or Cancelled, or its end date is in the past, THEN THE Leave_API SHALL respond with status 409.
7. IF a Staff user other than the Applicant requests cancellation, THEN THE Leave_API SHALL respond with status 403.

### Requirement 5: Approve, reject and request clarification

**User Story:** As a manager, I want to decide on leave applications and ask questions first, so that approvals are informed and traceable.

#### Acceptance Criteria

1. WHEN a Manager requests `POST /api/v1/leaves/{id}/approve` for a Pending Leave_Request, THE Leave_API SHALL set the Leave_Status to Approved and record the deciding user and UTC timestamp.
2. WHEN a Manager requests `POST /api/v1/leaves/{id}/reject` for a Pending Leave_Request with a note, THE Leave_API SHALL set the Leave_Status to Rejected and record the deciding user, UTC timestamp and note.
3. WHEN a Manager requests `POST /api/v1/leaves/{id}/request-clarification` for a Pending Leave_Request with a note, THE Leave_API SHALL keep the Leave_Status Pending and add a Clarification requested entry with the note to its Approval_History.
4. WHEN a Leave_Request is decided, THE Leave_API SHALL add the matching entry to its Approval_History with the acting user.
5. IF a Rejection request contains no note, THEN THE Leave_API SHALL respond with status 422.
6. IF a Clarification request contains no note, THEN THE Leave_API SHALL respond with status 422.
7. IF the Leave_Request is not Pending, THEN THE Leave_API SHALL respond with status 409 to an approval, rejection or clarification request.
8. IF a Manager decides a Leave_Request of which that Manager is the Applicant, THEN THE Leave_API SHALL respond with status 403.
9. IF a Staff user requests approval, rejection or clarification, THEN THE Leave_API SHALL respond with status 403.
10. IF two Managers decide the same Leave_Request at the same moment, THEN THE Leave_API SHALL apply the first decision and respond to the second with status 409.
11. WHEN a Manager approves a Leave_Request that would cause a Staffing_Conflict, THE Leave_API SHALL approve it and include the conflicting dates in the response.
12. WHEN a Leave_Request is rejected or cancelled, THE Leave_API SHALL no longer count its Leave_Days in the Applicant's Balance.

### Requirement 6: Approval history

**User Story:** As a user, I want to see what happened to an application, so that decisions are transparent.

#### Acceptance Criteria

1. WHEN an authorised user requests `GET /api/v1/leaves/{id}`, THE Leave_API SHALL return the Leave_Request with its Approval_History in chronological order.
2. THE Leave_API SHALL provide no endpoint that edits or deletes an Approval_History entry.
3. THE Backend SHALL record create, update and status-change events of Leave_Requests in the activity log with the acting user and SHALL exclude Restricted_Data from the logged properties.
4. THE Leave_API SHALL provide no endpoint that deletes a Leave_Request.

### Requirement 7: List and filter leave

**User Story:** As a user, I want to list and filter leave applications, so that I can find what I need.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/leaves`, THE Leave_API SHALL return a paginated list of Leave_Requests, newest start date first.
2. WHILE the Role is Staff, THE Leave_API SHALL return only Leave_Requests of which the user is the Applicant.
3. WHILE the Role is CEO or Admin, THE Leave_API SHALL return Leave_Requests of all Applicants.
4. WHERE the request supplies a status, type, applicant, date-range, or search parameter, THE Leave_API SHALL filter the list accordingly.
5. WHERE the request supplies a `per_page` value, THE Leave_API SHALL return that many items, up to a maximum of 100, and use 25 when no value is supplied.
6. IF a filter value is invalid, THEN THE Leave_API SHALL respond with status 422.
7. THE Leave_API SHALL load the Applicant, Relief_Person and decider of listed items without issuing one query per item.

### Requirement 8: Balances and entitlements

**User Story:** As an employee and as a manager, I want clear entitlements and balances, so that I know how much leave is available.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/leaves/balances`, THE Leave_API SHALL return, for each Leave_Type, the Entitlement, used days, pending days and remaining days of that user for the requested year, defaulting to the current year.
2. WHERE the authenticated user is a Manager and the request supplies a user, THE Leave_API SHALL return the balances of that user.
3. WHILE the Role is Staff, THE Leave_API SHALL refuse balances of other users with status 403.
4. WHERE a user has no stored Entitlement for a Leave_Type and year, THE Leave_API SHALL use the Default_Entitlement.
5. WHEN a Manager submits valid data to `PUT /api/v1/leave-entitlements`, THE Leave_API SHALL store the Entitlement for the user, year and Leave_Type, replacing any existing value, and return it.
6. WHEN a Manager requests `GET /api/v1/leave-entitlements` for a year, THE Leave_API SHALL return the Entitlement of every active user for each Leave_Type that has a cap.
7. IF an Entitlement is set below the days already used and pending for that user, Leave_Type and year, THEN THE Leave_API SHALL respond with status 422.
8. IF a Staff user requests to change an Entitlement, THEN THE Leave_API SHALL respond with status 403.
9. THE Backend SHALL allow the Entitlement days to be 0 or any positive multiple of 0.5 up to 365.
10. THE Leave_API SHALL provide no Entitlement for the Unpaid Leave_Type.
11. FOR ALL users, Leave_Types and years, remaining days SHALL equal the Entitlement minus used days minus pending days.

### Requirement 9: Calendar and availability

**User Story:** As a manager, I want a leave calendar with availability and conflicts, so that I can approve leave without leaving the team short-staffed.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/leaves/calendar` with a date range, THE Leave_API SHALL return the Approved Leave_Requests within the range, one item per Leave_Request, with Applicant, Leave_Type, Leave_Period, start date and end date.
2. IF the requested date range is longer than 93 days or the start is after the end, THEN THE Leave_API SHALL respond with status 422.
3. WHERE the authenticated user is a Manager, THE Leave_API SHALL include Pending Leave_Requests in the calendar, flagged as Pending.
4. WHEN a Manager requests `GET /api/v1/leaves/availability` with a date range, THE Leave_API SHALL return, for each day, the number of active staff, the number on Approved leave, the number with Pending leave and the Staffing_Conflict flag.
5. WHEN a Manager requests `GET /api/v1/leaves/availability`, THE Leave_API SHALL list for each day the Overlap groups, with the Applicants and Leave_Requests involved.
6. WHEN a Manager views a Pending Leave_Request, THE Leave_API SHALL include in the response the Overlapping Holding_Requests of other Applicants and any Staffing_Conflict days that approval would cause.
7. IF the Relief_Person of a Holding_Request has an Approved Leave_Request on any day of the leave, THEN THE Leave_API SHALL report a relief-person conflict for that Leave_Request in the same Manager views.
8. IF a Staff user requests availability or Overlap data, THEN THE Leave_API SHALL respond with status 403.
9. WHEN an authenticated user requests `GET /api/v1/calendar`, THE Backend SHALL include the Approved leave of the user's Role-visible Leave_Requests as leave events, shown without Restricted_Data.
10. THE Backend SHALL read the Staffing_Threshold from `config/leave.php`.

### Requirement 10: Leave summary

**User Story:** As a user, I want a quick overview of who is away and what needs attention, so that I can plan my day.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/leaves/summary`, THE Leave_API SHALL return the Roster for today, the Approved leave starting within the next 14 days, and the user's own Balance totals.
2. WHERE the authenticated user is a Manager, THE Leave_API SHALL also return the count of Pending Leave_Requests and the list of the five oldest.
3. WHEN an authenticated user requests `GET /api/v1/leaves/roster` for a date, THE Leave_API SHALL return the Applicants with an Approved Leave_Request on that date, including Leave_Period and Relief_Person.
4. IF the roster date is missing or invalid, THEN THE Leave_API SHALL respond with status 422.
5. THE Leave_API SHALL calculate summary figures from the database for the Leave_Requests the user may view, and SHALL contain no hardcoded totals.

### Requirement 11: Restricted attachments and confidential reasons

**User Story:** As an employee, I want my medical documents and reasons kept private, so that only the people who must see them can.

#### Acceptance Criteria

1. THE Backend SHALL store Attachments on a private disk that is not served by the web server.
2. THE Backend SHALL accept only PDF, JPG and PNG Attachments of at most 5 MB, validated by content type and extension.
3. WHEN an authorised user requests `GET /api/v1/leaves/{id}/attachment`, THE Leave_API SHALL stream the file with a download header and a sanitised filename.
4. THE Leave_API SHALL allow reading the reason, notes and Attachment of a Leave_Request only to the Applicant and to Managers.
5. WHEN a user without that permission requests a Leave_Request, THE Leave_API SHALL omit the reason, notes and Attachment name from the response.
6. IF a user without that permission requests an Attachment, THEN THE Leave_API SHALL respond with status 403.
7. IF the Leave_Request has no Attachment, THEN THE Leave_API SHALL respond with status 404 to an Attachment request.
8. WHILE a Leave_Request has the Leave_Type Medical, THE Leave_API SHALL show other Staff users only the label "Away" in the roster and calendar instead of the Leave_Type.
9. THE Backend SHALL write no Restricted_Data and no Attachment content to application logs.
10. THE Leave_API SHALL expose no Attachment through a public URL.

### Requirement 12: Authorisation

**User Story:** As an administrator, I want server-side access control, so that users can only see and change what their Role allows.

#### Acceptance Criteria

1. THE Backend SHALL authorise every Leave_API request through a `LeaveRequestPolicy` and the `auth:web` middleware.
2. IF an unauthenticated request reaches a Leave_API endpoint, THEN THE Backend SHALL respond with status 401.
3. IF an authenticated user performs an action that the Policy denies, THEN THE Backend SHALL respond with status 403.
4. IF a Staff user requests a Leave_Request of another user, THEN THE Backend SHALL respond with status 403.
5. THE Leave_API SHALL mount all routes under `/api/v1` with the `web` and `auth:web` middleware groups used by the existing routes.
6. THE Backend SHALL rate-limit write requests of the Leave_API to 30 per minute per user.

### Requirement 13: Notification hooks

**User Story:** As a product owner, I want leave events to raise notifications, so that the future notification centre can show them.

#### Acceptance Criteria

1. WHEN a Leave_Request is submitted, THE Backend SHALL dispatch a Leave_Event after the database transaction commits.
2. WHEN a Leave_Request is approved, rejected, cancelled or sent for clarification, THE Backend SHALL dispatch a Leave_Event after the transaction commits.
3. WHEN a Leave_Event for a submission is handled, THE Backend SHALL queue a database notification for every Manager other than the Applicant.
4. WHEN a Leave_Event for a decision, cancellation by a Manager or clarification is handled, THE Backend SHALL queue a database notification for the Applicant.
5. THE Backend SHALL give each notification an idempotency key made from the Leave_Request, the Leave_Action and the history entry, so that a repeated event creates no duplicate.
6. THE Backend SHALL leave out of every notification the reason, notes and Attachment name.
7. THE Backend SHALL send no email and call no Gmail interface in this slice.
8. THE Frontend SHALL contain no notification screen or unread counter in this slice.

### Requirement 14: Leave page on live data

**User Story:** As a user, I want the Leave page to use the API, so that my leave persists and managers can act on it.

#### Acceptance Criteria

1. THE Frontend SHALL load leave through modules in `frontend/src/api/` that call the Backend through `client.ts`.
2. THE Frontend SHALL remove the `leaves` collection and the `LeaveRequest` demo data from `store/demo.ts` and `store/types.ts`, and replace them with API types.
3. THE Leave_Page SHALL keep the tabs Daily Leave and All Leave (Manager) or My Leave (Staff) with the keys `daily` and `all`.
4. WHILE leave is loading, THE Leave_Page SHALL show skeleton placeholders.
5. IF a leave request fails, THEN THE Leave_Page SHALL show an error message with a retry action.
6. THE Daily Leave tab SHALL show the Roster for the selected date, with the existing previous-day, next-day, date picker and Today controls, and SHALL show the Leave_Type as "Away" for Medical leave of other users.
7. THE Daily Leave tab SHALL show a month calendar of Approved leave and, for Managers, the availability counts and the Staffing_Conflict days with a text or icon marker in addition to colour.
8. THE Daily Leave tab SHALL show the upcoming leave, the people on leave today and, for Managers, the number of Pending Leave_Requests.
9. THE All Leave and My Leave tab SHALL show a server-paginated table with status, type, period and search filters, and the columns Applicant (Managers only), Type, Dates, Period, Status, Relief person and Actions.
10. THE All Leave and My Leave tab SHALL show the Applicant's Balance for each Leave_Type with Entitlement, used, pending and remaining days.
11. THE Leave_Page SHALL show each Leave_Status with a text label and not by colour alone.
12. THE Leave_Page SHALL provide an application form with all fields of Requirement 2, a file picker for the Attachment, a Relief_Person selector fed from active users, and field-level error messages from the Backend.
13. THE Leave_Page SHALL show Edit on Pending applications of the Applicant, and Cancel on applications that Requirement 4 allows.
14. WHERE the Role is Manager, THE Leave_Page SHALL show Approve, Reject and Request clarification on Pending applications, with a note field required for Reject and Request clarification, and SHALL show Overlap and Staffing_Conflict warnings next to the decision.
15. THE Leave_Page SHALL show the Approval_History of an application in a side panel.
16. WHERE the Role is Manager, THE Leave_Page SHALL provide a form to view and change Entitlements.
17. WHEN the user submits, edits, cancels or decides a Leave_Request, THE Leave_Page SHALL persist the change through the Backend, refresh the affected data and show a toast.
18. WHEN the user requests cancellation, THE Leave_Page SHALL ask for confirmation before calling the Backend.
19. WHILE the viewport width is below 768 pixels, THE Leave_Page SHALL render tables as stacked cards or horizontally scrollable regions without clipped content.
20. WHEN the user reloads the page, THE Leave_Page SHALL show the same leave data and the same selected tab.
21. THE Leave_Page SHALL work in the Light and Dark Themes and be operable by keyboard with a visible focus indicator.

### Requirement 15: Synthetic seed data

**User Story:** As a developer, I want deterministic synthetic leave data, so that I can demonstrate leave without real information.

#### Acceptance Criteria

1. THE Seeder SHALL create 60 Leave_Requests for seeded users.
2. THE Seeder SHALL create a mix of the four Leave_Types and the three Leave_Periods and a mix of the four Leave_Statuses, with dates relative to the current date and including leave today and leave in the next 14 days.
3. THE Seeder SHALL give every Leave_Request an end date not earlier than its start date, a Leave_Period of AM or PM only on single-day requests, Leave_Days that match `LeaveDays`, and dates inside one calendar year.
4. THE Seeder SHALL give each Applicant no Overlap among that Applicant's own Holding_Requests.
5. THE Seeder SHALL keep the Holding_Requests of each Applicant within the Entitlement of each capped Leave_Type.
6. THE Seeder SHALL give every Leave_Request a consistent Approval_History: a Submitted entry first, and a final entry matching the Leave_Status for Approved, Rejected and Cancelled requests, with decider and timestamp set only for decided requests.
7. THE Seeder SHALL create at least one date with a Staffing_Conflict and at least one Pending Leave_Request with an Overlap, so that managers see both cases.
8. THE Seeder SHALL use only fictional reasons and attachment names such as `mc-sample.pdf`, and no Attachment content that resembles real medical data.
9. WHEN the Seeder runs twice with the same seed, THE Seeder SHALL produce identical Leave_Requests and Approval_History entries.
10. WHILE the application environment is production, THE Seeder SHALL NOT run the demo leave seeding.
11. THE Seeder SHALL NOT read or reuse any existing database record, `.env` value, log or real personal data.

### Requirement 16: Quality gates

**User Story:** As a maintainer, I want automated checks, so that regressions are caught.

#### Acceptance Criteria

1. THE Backend SHALL include a feature test for each Leave_API endpoint covering success, validation failure, unauthenticated and forbidden cases.
2. THE Backend SHALL include tests of the status transitions: only Pending can be approved, rejected, clarified or edited, and Rejected and Cancelled are final.
3. THE Backend SHALL include tests that Staff cannot read the reason, notes or Attachment of another user and that Medical leave appears as "Away" to other Staff.
4. THE Backend SHALL include tests of Leave_Days, Balance and Entitlement arithmetic, including AM and PM, weekends, year limits and the Balance rule of Requirement 8.11.
5. THE Backend SHALL include tests of Overlap and Staffing_Conflict detection and of the self-approval refusal.
6. THE Backend SHALL include tests that a Leave_Event is dispatched on each transition and that a repeated event creates no duplicate notification.
7. THE Backend SHALL include tests that the Seeder is deterministic and meets the counts and rules of Requirement 15.
8. THE Backend SHALL include a test that no registered leave route contains "payroll".
9. THE Frontend SHALL include component tests for the Leave_Page covering tabs, Role-based actions, the application form errors, the decision panel and Medical masking.
10. THE Frontend leave constants SHALL have a test that compares them with the Backend enum values.
11. WHEN the checks run, THE Backend test suite, `npm run lint` and `npm run build` SHALL all pass without errors.
