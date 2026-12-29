# Requirements Document

## Introduction

This spec covers Phase 5: the API integrations page, user administration, a security review, shared tables, performance, accessibility, translation and documentation. It also takes the items earlier specs deferred to Phase 5: Organisation Settings, the role-permission view and the audit-log viewer. It cites master prompt Phase 5 and sections 6, 20 and 24.

Existing groundwork:
- Roles CEO, Admin and Staff through `spatie/laravel-permission`. Managers are CEO and Admin. `php artisan tracker:create-ceo` creates the first CEO. Invitations exist with a minimal Manager screen (`InvitationController`, Settings).
- `spatie/laravel-activitylog` is installed. Integrations (BNM, DOSM, Billplz, and from earlier Phase 4 specs geocoding, weather, flood, Gmail and AI) expose modes in config and `IntegrationStatus` once `tracker-2-phase4-integrations` is built.
- Tables are built per page with `TableScroll`, `th` and `td` helpers in `components/ui.tsx`. No translation library or language preference exists, and the phase 2 completion spec stores no language on purpose.
- `GuardTest` and `UnauthenticatedRejectionPropertyTest` guard routes. `DashboardCache` caches the summary.

Out of scope:
- Phase 6 (optional work, to be specified separately).
- Single sign-on, two-factor authentication and mobile apps. Two-factor authentication is recommended as a later spec.
- Languages other than English and Bahasa Melayu.
- Rewriting modules. Changes here are cross-cutting and keep behaviour.

Assumptions taken without asking, to be confirmed at review:
- **Last CEO rule:** the system must always keep at least one active CEO. Only a CEO may create, demote or deactivate a CEO or change CEO accounts. Admin may manage Staff and Admin accounts, except they cannot make anyone a CEO or edit a CEO.
- **Deactivation, not deletion:** users are deactivated, never hard deleted, so history stays intact. Deactivation ends their sessions and invalidates pending invitations and reset links.
- **Roles are fixed** to CEO, Admin and Staff. The permission screen is read-only and shows what each role may do. Editing permissions is not offered.
- **Languages:** English (`en`) and Bahasa Melayu (`ms`). English is the default and the fallback. Dates, times, numbers and currency follow Malaysian conventions in both. Translation text is machine drafted and marked for human review in the QA checklist.
- **Standards:** WCAG 2.2 level AA as the accessibility target, OWASP ASVS level 2 as the reference for the security review, and Malaysia's PDPA principles for personal data notes. These are targets for review, and this spec does not claim certification.
- **Performance targets** (on the demo seed, local hardware): API p95 under 300 ms for list endpoints, Dashboard summary under 500 ms, initial JS under 300 KB gzip excluding lazy chunks, and Largest Contentful Paint under 2.5 s on a mid-range laptop. Values are tuned during implementation and recorded.
- **Audit log** records existing activity log entries plus sign-in events, user administration, permission and integration changes, and is visible to CEO and Admin read-only, retained 24 months.

## Glossary

- **Tracker**, **Frontend**, **Backend**, **Manager**, **Role**: as in earlier specs.
- **Integrations_Page**: The Manager page listing every integration with its status.
- **User_Admin**: The Manager screens and API for managing user accounts.
- **Audit_Log**: The searchable record of security and administrative events.
- **Org_Settings**: The single-record company settings (name, address, timezone display, working week, holidays, branding text).
- **DataTable**: The shared table component with sorting, filtering, paging, column choice and export.
- **I18n**: The translation layer of the Frontend and the Backend messages.
- **Locale**: `en` or `ms`.

## Requirements

### Requirement 1: Integrations page

**User Story:** As a Manager, I want one page that shows every integration and whether it is live, so that nothing runs in a mode I did not intend.

#### Acceptance Criteria

1. THE Tracker SHALL provide an Integrations page for CEO and Admin, linked from Settings and the navigation, and `GET /api/v1/integrations` SHALL return 403 to Staff.
2. THE Integrations_Page SHALL list BNM exchange rates, OpenDOSM, Billplz, geocoding, weather, flood, Gmail and AI, each with name, purpose, mode (Demo, Simulator, Sandbox, Live), a label that states clearly when data is not real, configured yes or no with the reason when not, last success, last failure and next scheduled run.
3. THE Tracker SHALL show variable names that are missing, never their values, and SHALL NOT return keys, secrets, tokens or webhook signatures.
4. THE Integrations_Page SHALL offer a "Test connection" action per integration, available to CEO and Admin, that performs a minimal read-only call (or a simulator check), reports success or a short error, records the attempt in the Audit_Log, and is limited to 5 per minute.
5. THE Tracker SHALL NOT let the Integrations_Page switch a mode. Modes are changed by deployment configuration only, and the page SHALL say so.
6. THE Integrations_Page SHALL show recent webhook events for Billplz (id, type, received time, outcome) without payload bodies.
7. THE Integrations_Page SHALL show loading, error and per-card failure states, and a failing integration SHALL NOT break the page.

### Requirement 2: User administration

**User Story:** As a Manager, I want to manage accounts in one place.

#### Acceptance Criteria

1. THE Tracker SHALL provide `/api/v1/users` list (search, role, status, paging, sort), show, update, deactivate and reactivate endpoints, and a Users screen in Settings, for CEO and Admin.
2. THE Tracker SHALL let a Manager edit name, phone, department and Role of a user, subject to Requirement 3, and SHALL validate all inputs in FormRequests.
3. THE Tracker SHALL let a Manager send a password reset link for a user, using the existing reset flow, without ever showing the user's password or reset token to the Manager.
4. THE Tracker SHALL let a Manager end all sessions of a user.
5. WHEN a user is deactivated, THE Tracker SHALL block sign-in, delete their sessions, revoke their API tokens and Gmail connection, cancel their open invitations, keep their records, and show them as "Inactive" in selectors and lists but exclude them from new assignments.
6. WHEN a user is reactivated, THE Tracker SHALL allow sign-in again with the existing password, and SHALL NOT restore deleted sessions or connections.
7. THE Tracker SHALL integrate invitations into the Users screen (send, resend, revoke, expiry) and keep the existing rules.
8. THE Tracker SHALL show per user last sign-in time, open invitations and, for Managers, leave and project counts as read-only links.
9. THE Tracker SHALL not provide a hard delete of users.
10. THE Tracker SHALL record every User_Admin action in the Audit_Log.

### Requirement 3: Role rules and safeguards

**User Story:** As the owner of the system, I want safeguards so that nobody can lock the company out or escalate privileges.

#### Acceptance Criteria

1. THE Tracker SHALL keep at least one active CEO, and SHALL reject with 422 any action that would leave none, including demotion, deactivation and concurrent requests, which SHALL be serialised with a lock.
2. THE Tracker SHALL allow only a CEO to assign the CEO Role, change a CEO account or deactivate a CEO. An Admin attempting it SHALL receive 403.
3. THE Tracker SHALL prevent a user from changing their own Role or deactivating themselves, with 422.
4. WHEN a Role changes, THE Tracker SHALL apply it on the user's next request, SHALL end their other sessions and SHALL notify the user in-app.
5. THE Tracker SHALL provide a read-only Roles screen listing each Role's permissions grouped by module, generated from the Spatie permission data.
6. THE Tracker SHALL keep the rule that no public registration exists.

### Requirement 4: Organisation settings

**User Story:** As a Manager, I want to set company details once.

#### Acceptance Criteria

1. THE Tracker SHALL store Org_Settings in one row: company name, registration number, address, phone, email, working days, working hours, leave year start, staffing threshold and public holidays list.
2. THE Tracker SHALL let CEO and Admin read Org_Settings and CEO and Admin update them, and SHALL let all signed-in users read the non-sensitive subset through `/app-config`.
3. THE Tracker SHALL use the working days, public holidays and staffing threshold in the leave day calculation and conflict checks, replacing the config defaults while keeping their values as the fallback.
4. THE Tracker SHALL validate holiday dates, names and uniqueness per date.
5. THE Tracker SHALL record each change in the Audit_Log with old and new values.
6. THE existing leave tests and calculations SHALL produce the same results when Org_Settings equal the defaults.

### Requirement 5: Audit log

**User Story:** As a Manager, I want to see who did what and when.

#### Acceptance Criteria

1. THE Tracker SHALL record these events in the Audit_Log: sign-in success and failure (without the submitted password), sign-out, password change and reset, invitation actions, User_Admin actions, Role changes, Org_Settings changes, integration test actions, AI and Gmail connection changes, Directories permission changes, and finance status changes already logged by activity log.
2. THE Tracker SHALL store for each entry the actor (or null), event, subject, a short description, the IP address, the user agent, the UTC time and non-sensitive properties.
3. THE Tracker SHALL NOT store passwords, tokens, reset links, API keys or document contents in the Audit_Log.
4. THE Tracker SHALL provide `GET /api/v1/audit-log` for CEO and Admin with filters for actor, event, subject type, date range and text, paging and CSV export, and SHALL return 403 to Staff.
5. THE Tracker SHALL make the Audit_Log append-only through the application: no endpoint updates or deletes entries.
6. THE Tracker SHALL delete entries older than 24 months through a scheduled command.
7. THE Frontend SHALL provide an Audit log screen using the DataTable.

### Requirement 6: Security review

**User Story:** As the owner of the system, I want a documented review and fixes for the findings.

#### Acceptance Criteria

1. THE Tracker SHALL deliver `docs/security-review.md` listing the checks performed against OWASP ASVS level 2 chapters relevant to the application, with result (Pass, Fixed, Accepted risk, Open), evidence and owner, for: authentication and sessions, access control, input validation, file handling, API and web service, configuration, error handling and logging, cryptography and secrets, business logic, and data protection.
2. THE Tracker SHALL add a test that every `api/v1` route is covered by an authorisation check: a policy, a `Gate` check or an explicit role middleware, with an allow-list for intentionally open routes (login, guest flows, webhooks).
3. THE Tracker SHALL send these headers on all responses: `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: DENY` (and `frame-ancestors 'none'`), and `Permissions-Policy` denying unused features except geolocation for the same origin. THE Frontend host configuration SHALL document a Content-Security-Policy, and the Tracker SHALL provide a tested policy that works with the built application.
4. THE Tracker SHALL set session cookies `HttpOnly`, `Secure` outside local, `SameSite=Lax`, with a session lifetime configuration documented, and SHALL regenerate the session ID on sign-in.
5. THE Tracker SHALL limit sign-in, password reset, invitation acceptance, upload, download, AI and Gmail requests per the earlier specs, and a test SHALL assert each limiter exists.
6. THE Tracker SHALL lock an account for 15 minutes after 10 consecutive failed sign-ins for that email, with the same response as a wrong password, and SHALL record it in the Audit_Log.
7. THE Tracker SHALL enforce password rules: at least 12 characters, not in a short common-password list, and not equal to the email, and SHALL apply them to reset, change and invitation acceptance.
8. THE Tracker SHALL run `composer audit` and `npm audit` and record the results in the review, and SHALL fix or document every high and critical finding.
9. THE Tracker SHALL confirm that debug mode is off and error pages leak no stack traces in production configuration, with a test of the 500 response format.
10. THE Tracker SHALL confirm that no secret is committed, `.env` is ignored and `.env.example` holds placeholders only.
11. THE Tracker SHALL check that webhook endpoints verify signatures and reject replays (Billplz), with tests.
12. THE Tracker SHALL write a data protection note in `docs/` listing personal data held, purpose, access, retention and the process for correction or removal on request.

### Requirement 7: Shared DataTable

**User Story:** As a user, I want tables to behave the same everywhere.

#### Acceptance Criteria

1. THE Frontend SHALL provide a `DataTable` component with column definitions, sortable headers, optional column visibility, sticky header, row selection where enabled, empty, loading and error states, density option, and server-driven paging and sorting.
2. THE DataTable SHALL use semantic table markup with `scope` on headers, `aria-sort` on the sorted column, and keyboard-operable sort controls.
3. THE DataTable SHALL keep sort, page and page size in the URL query when configured.
4. THE DataTable SHALL support CSV export of the current filtered result through the server where the module offers it.
5. THE Frontend SHALL migrate these tables to DataTable without changing their data or actions: Projects list, Attendance history, Leave lists, Relations table view, Invoices, Transactions, Subscriptions, Users, Audit log and Directories list view.
6. WHERE a table is narrower than its container, THE DataTable SHALL scroll horizontally with an accessible focusable wrapper, as `TableScroll` does today.
7. THE DataTable SHALL have unit and component tests and the migrated pages SHALL keep their existing tests passing.

### Requirement 8: Performance

**User Story:** As a user, I want pages to load quickly.

#### Acceptance Criteria

1. THE Tracker SHALL add database indexes for the filters and sorts used by every list endpoint, verified by `EXPLAIN` checks recorded in `docs/performance.md`, and SHALL add the missing indexes in migrations.
2. THE Tracker SHALL add a query count test for each list and summary endpoint so that the count does not grow with the row count (no N+1).
3. THE Tracker SHALL cache expensive read models (Dashboard summary, analytics, calendar ranges, exchange rates, alerts) with explicit invalidation, and SHALL document each key and its TTL.
4. THE Frontend SHALL split code by route (already lazy), SHALL lazy load charts and the AI and Directories viewers, and SHALL keep the initial bundle within the target measured by a build report check.
5. THE Frontend SHALL use TanStack Query caching with sensible `staleTime` values per module, avoid refetch on focus for static reference data and keep previous data while paging.
6. THE Tracker SHALL provide a seeded large dataset command (`php artisan demo:load-test-data`) to test with at least 5,000 projects' worth of related rows and 50,000 attendance records in a local database only, refusing to run in production.
7. THE Tracker SHALL record measured results against the targets in `docs/performance.md`, and SHALL fix or document every miss.
8. THE Tracker SHALL enable response compression and long-lived caching for hashed build assets in the documented deployment configuration.

### Requirement 9: Accessibility

**User Story:** As a user with a disability, I want to use every feature.

#### Acceptance Criteria

1. THE Frontend SHALL meet WCAG 2.2 level AA for the pages in the application, checked by automated tests (axe through `vitest-axe` or equivalent) on every page's main states and by a manual checklist.
2. THE Frontend SHALL give every interactive control a visible focus indicator with contrast of at least 3 to 1, a name, a role and a state, and a hit target of at least 24 by 24 CSS pixels.
3. THE Frontend SHALL be fully operable by keyboard: sidebar, command palette, dialogs (focus trap and return), menus, tabs, the calendar, Board and Timeline views, drag and drop alternatives (a file picker for uploads), and charts' data tables.
4. THE Frontend SHALL not rely on colour alone for status, and text contrast SHALL be at least 4.5 to 1 in the light and dark themes.
5. THE Frontend SHALL announce toasts, form errors and async results to assistive technology through live regions, and SHALL move focus to the first invalid field on a failed submit.
6. THE Frontend SHALL respect `prefers-reduced-motion` and SHALL work at 200 percent zoom and 320 CSS pixel width without loss of content or two-dimensional scrolling, except for data tables and the timeline.
7. THE Frontend SHALL set the document `lang` to the Locale, give each page a unique title, a single main landmark and skip link.
8. THE Tracker SHALL deliver `docs/accessibility.md` with the manual test checklist (keyboard, screen reader on one Windows reader and one mobile reader, zoom, contrast), results and known issues.

### Requirement 10: Translation

**User Story:** As a user, I want to use Tracker in Bahasa Melayu or English.

#### Acceptance Criteria

1. THE Frontend SHALL use an I18n library with message catalogues for `en` and `ms`, an `useT` hook, and ICU style plurals and interpolation, and SHALL lazy load the active catalogue.
2. THE Tracker SHALL add a `locale` column on users (`en` or `ms`, default `en`), a Language setting in Settings, and SHALL return and accept it through the profile API, with the browser language used before sign-in.
3. THE Frontend SHALL move all user-visible strings of every page, dialog, toast, empty state and validation message out of components into catalogues, including labels in `lib/constants.ts` and `config/`.
4. THE Backend SHALL translate the validation messages it returns, notification text built by `NotificationPresenter`, email subjects and bodies, and enum labels, by the recipient's Locale, using Laravel's translation files in `lang/en` and `lang/ms`.
5. THE Frontend SHALL format dates, times, numbers and currency with `Intl` using the Locale and the Asia/Kuala_Lumpur zone, and money SHALL remain integer sen, formatted for display only.
6. THE Tracker SHALL keep API enum values, codes and field names in English. Only labels and messages are translated.
7. THE Tracker SHALL provide a test that fails when a key exists in one catalogue and not the other, when a catalogue key is unused or when a component contains a hard-coded string flagged by the lint rule.
8. THE Frontend SHALL handle longer Malay text without clipped or overlapping content in navigation, buttons and tables.
9. THE QA checklist SHALL mark Malay translations for human review before release, and the Frontend SHALL show no placeholder keys when a translation is missing, falling back to English.

### Requirement 11: Documentation

**User Story:** As a new maintainer or user, I want the system documented.

#### Acceptance Criteria

1. THE Tracker SHALL update the README with setup, environment variables (all modes), commands, scheduling, queues, testing and deployment notes.
2. THE Tracker SHALL deliver `docs/architecture.md` with the module map, data flow, auth flow, background jobs and schedule, and the integration pattern.
3. THE Tracker SHALL deliver an API reference generated or maintained from the routes (route list, method, auth, policy, request fields), checked by a test that fails when a route is undocumented.
4. THE Tracker SHALL deliver `docs/user-guide.md` per module and role, with screenshots optional, in English and Bahasa Melayu.
5. THE Tracker SHALL deliver `docs/runbook.md` covering backups and restore, queue and scheduler monitoring, failed jobs, rotating secrets, creating the first CEO, adding and removing users, and switching an integration live.
6. THE Tracker SHALL deliver `docs/release-checklist.md` linking the security review, accessibility results, performance results and QA checklist.
7. THE Tracker SHALL update `docs/feature-preservation-checklist.md`, the product, structure and tech steering files, and the Remaining Work notes for every item delivered here.

### Requirement 12: Quality gates

**User Story:** As the owner of the system, I want the changes to be safe to ship.

#### Acceptance Criteria

1. THE Tracker SHALL put every new route behind authentication and authorisation, and `UnauthenticatedRejectionPropertyTest` and `GuardTest` SHALL pass.
2. THE Tracker SHALL add a feature test per endpoint including Staff and Admin versus CEO cases, and property style tests for the last CEO rule, the role matrix and audit append-only behaviour.
3. THE Tracker SHALL keep every existing test passing, and any test changed for these requirements SHALL be listed in the final report with the reason.
4. THE Frontend SHALL pass `npm run lint` and `npm run build`, and the new component tests.
5. THE Tracker SHALL give each migration a safe rollback and SHALL back up before running migrations that alter existing data, as documented in the runbook.
