# Design Document

## Overview

This design implements Phase 1 of Tracker 2.0 as described in [requirements.md](requirements.md). It changes both apps in the monorepo.

**Key decisions**

| Decision | Choice | Reason |
| --- | --- | --- |
| Project status | Derived, not stored. Completed means every stage is Complete. On hold means any stage is On hold. Overdue means not completed and the deadline is before today. | Preserves the original calculation and satisfies Requirement 11.4 (a passed deadline never changes stored state). |
| Stage storage | One row per project and stage in `project_stage_statuses`, unique on `(project_id, stage)`. | Gives database-enforced completeness (Requirement 6.2) and simple SQL filters. |
| Frontend project shape | `api/projects.ts` adapts API stages into the existing `number[]` index form. | The existing helpers in `features/projects/deadline.ts` and the Lifecycle_Matrix keep working unchanged. |
| Server state | TanStack Query (already installed) for Projects and Dashboard. The in-memory `DataProvider` keeps only non-project demo data. | Caching, loading and error states with no new dependency. |
| New frontend dependencies | `recharts`, `lucide-react`, `@fontsource-variable/inter`, and dev-only `vitest`, `fast-check`. | Charts and icons are needed now. Self-hosted Inter replaces the Google Fonts links (no third-party request). Vitest and fast-check cover the property tests. |
| Deferred libraries | shadcn/Radix, TanStack Table, FullCalendar, dnd-kit, Framer Motion, React Hook Form, Zod. | No Phase 1 requirement needs them. The existing `CalendarPanel` gains week and agenda views. |
| Demo login | `POST /api/demo-login` is registered only when `app()->environment('local')`. | The frontend never holds passwords (Requirement 5.7, 5.8). |
| Seed randomness | PHP `Random\Randomizer` with a fixed-seed `Mt19937` engine. Dates are offsets from today. | Deterministic structure (Requirement 13.7) with data that stays recent. |
| Runtime | PHP 8.4.27 installed. `composer.json` keeps `^8.3`. | Matches the user's choice (Requirement 16.3). |
| Test database | PHPUnit uses SQLite in memory (`phpunit.xml`). Migrations must run on both SQLite and MySQL. | Existing test setup. Avoid MySQL-only column types and raw SQL in migrations. |

## Architecture

```mermaid
flowchart LR
  subgraph Frontend
    Shell[AppShell: Sidebar, TopBar, BottomNav]
    Theme[ThemeProvider]
    Pages[Dashboard, Projects, other pages]
    Hooks[TanStack Query hooks]
    Client[api/client.ts]
    Demo[DataProvider: demo data for other modules]
  end
  subgraph Backend
    Routes[routes/api.php /api/v1]
    Ctrl[Controllers]
    Req[FormRequests]
    Pol[Policies]
    Res[API Resources]
    Models[Project, StageStatus, Task]
  end
  DB[(MySQL)]
  Shell --> Pages
  Theme --> Shell
  Pages --> Hooks --> Client --> Routes
  Pages --> Demo
  Routes --> Ctrl
  Ctrl --> Req
  Ctrl --> Pol
  Ctrl --> Res
  Ctrl --> Models --> DB
```

Request flow for a write: the page calls a mutation hook, which calls `client.ts` (session cookie and XSRF header). Laravel runs `auth:web`, the FormRequest validates, the Policy authorises, the controller changes the models in a transaction, and an API Resource returns the result. The hook then invalidates the related queries and a toast reports the outcome.

## Components and Interfaces

### Backend

**Enums (`App\Enums`)**

- `LifecycleStage`: int-backed, cases 0 to 9 in the fixed order. Method `label()` returns the display name (for example `Lunch&Learn`). Static `ordered()` returns all cases in order.
- `StageStatus`: string-backed (`Complete`, `In progress`, `On hold`, `Not started`, `Not set`). Method `index()` returns 0 to 4 for the frontend. Method `rank()` returns an advancement rank (Complete 3, In progress and On hold 2, Not started 1, Not set 0) used by the Seeder.
- `TaskPriority`: `Low`, `Medium`, `High`.

**Models**

- `Project`: fillable `code`, `name`, `client_name`, `description`, `owner_id`, `start_date`, `deadline`. Relations `owner`, `members` (belongsToMany `User` through `project_members`), `stageStatuses` (ordered by `stage`), `tasks`. Uses the activity log trait. Scopes:
  - `visibleTo(User)`: CEO and Admin see all. Staff see projects where `owner_id` equals the user or the user is a member.
  - `completed()`, `onHold()`, `overdue()`, `ongoing()`, `upcoming()`: derived status scopes using `exists` subqueries on `stageStatuses`.
  - `search(term)`: matches `name` or `client_name` case-insensitively.
  - `atStage(LifecycleStage)`: matches the first In progress or On hold stage, otherwise the first Not started stage, using the same rule as `currentStageIndex()` in the frontend.
- `ProjectStageStatus`: `project_id`, `stage` (cast to `LifecycleStage`), `status` (cast to `StageStatus`).
- `Task`: `project_id`, `text`, `owner_id`, `due_date`, `priority`, `completed_at`. Accessor `is_done` is `completed_at !== null`. Uses the activity log trait.

**Routes (`routes/api.php`, under the existing `web` middleware group)**

| Method and path | Controller action | Notes |
| --- | --- | --- |
| `GET /api/app-config` | `AppConfigController@show` | Public. Returns `{ workspace, demo_logins }`. |
| `POST /api/demo-login` | `Auth\DemoLoginController` | Only registered in the local environment. Body `{ role }`. Logs in the first seeded active user with that Role. Throttled. |
| `GET /api/v1/projects` | `ProjectController@index` | Query: `search`, `status`, `stage`, `owner`, `sort`, `direction`, `page`, `per_page` (max 100). |
| `POST /api/v1/projects` | `store` | `StoreProjectRequest`. |
| `GET /api/v1/projects/{project}` | `show` | Includes stages and tasks. |
| `PATCH /api/v1/projects/{project}` | `update` | `UpdateProjectRequest`. |
| `DELETE /api/v1/projects/{project}` | `destroy` | Returns 204. |
| `PATCH /api/v1/projects/{project}/stages/{stage}` | `ProjectStageController@update` | `{stage}` is 0 to 9. Body `{ status }`. |
| `GET, POST /api/v1/projects/{project}/tasks` | `TaskController@index, store` | |
| `PATCH, DELETE /api/v1/tasks/{task}` | `TaskController@update, destroy` | |
| `GET /api/v1/dashboard/summary` | `DashboardController@summary` | |
| `GET /api/v1/calendar` | `CalendarController@index` | Query `from`, `to` (ISO dates, range at most 100 days). |
| `GET /api/v1/users` | `UserOptionController@index` | Active users as `{ id, name }` for owner and member pickers. Requires authentication only. |

All `/api/v1` routes sit in `auth:web`. Route model binding returns 404 for unknown ids. Stage `{stage}` is validated with a route constraint `[0-9]` and a check that it is 0 to 9, otherwise 404.

**FormRequests**: `StoreProjectRequest`, `UpdateProjectRequest`, `UpdateStageRequest`, `StoreTaskRequest`, `UpdateTaskRequest`, `CalendarRequest`, `DemoLoginRequest`. Date ordering is a rule: `deadline` is `after_or_equal:start_date` when both are present. For `PATCH`, the request merges the stored dates with the supplied ones before comparing, so a lone change that breaks the order is rejected.

**Policies**: `ProjectPolicy` and `TaskPolicy`, registered in `AppServiceProvider`.

| Ability | CEO, Admin | Staff |
| --- | --- | --- |
| `Project viewAny` | yes | yes (list is scoped by `visibleTo`) |
| `Project view` | yes | owner or member |
| `Project create, update, delete, updateStage` | yes | no |
| `Task view, create` | yes | if the user can view the project |
| `Task update` | yes | only when `owner_id` is the user |
| `Task delete` | yes | no |

**Resources**: `ProjectResource` returns `id`, `code`, `name`, `client`, `description`, `owner {id,name}`, `members`, `start`, `deadline`, `stages` (ten items `{ index, name, status }` in order), `derived_status`, `task_counts { total, done }` and, on `show`, `tasks`. `TaskResource` returns `id`, `project_id`, `text`, `owner {id,name}`, `due`, `priority`, `done`, `completed_at`. `DashboardSummaryResource` and `CalendarEventResource` shape the dashboard data.

**Dashboard summary payload**

```json
{
  "projects": { "total": 30, "active": 18, "completed": 6, "overdue": 4, "on_hold": 2 },
  "tasks": { "pending": 120, "completed": 180, "overdue": 14 },
  "upcoming_deadlines": [{ "project_id": 1, "name": "...", "deadline": "2026-12-20", "days_left": 13 }],
  "status_distribution": [{ "status": "Active", "count": 18 }],
  "matrix": [{ "project_id": 1, "name": "...", "stages": [0, 0, 1, 3, 3, 3, 3, 3, 3, 3] }],
  "generated_at": "2026-12-07T04:00:00Z"
}
```

`active` means not completed, not on hold and not upcoming. `upcoming` means every stage is Not started or Not set. `total = active + completed + on_hold + upcoming`, and `overdue` is a subset of `active` and `on_hold` projects. The summary is computed in a few aggregate queries over `visibleTo` and is cached for 60 seconds per user and role, and the cache is cleared on any project or task write.

**Calendar payload**: a list of `{ id, type: 'project_start' | 'project_deadline' | 'task_due', title, date, project_id, task_id? }` where `date` is within `from` and `to` inclusive.

**Activity log**: `Project` and `Task` log `created`, `updated` and `deleted` with `logOnlyDirty`, using `causer` as the acting user.

**Seeder**

- `RoleSeeder` is unchanged.
- `DemoSeeder` creates users, projects, members, stage statuses and tasks inside one transaction. It builds a `Randomizer(new Mt19937(20260101))`.
- `DatabaseSeeder` calls `RoleSeeder`, then `DemoSeeder` unless `app()->environment('production')`. It replaces the old `@pepper.my` demo accounts.
- Users: 1 CEO, 3 Admin, 26 Staff, named from fixed arrays of fictional given and family names, emails `given.family@example.com` with a numeric suffix when needed for uniqueness. Password is `demo1234` (local and demo use only).
- Projects: 30 rows. The first 10 use the master prompt example names. The rest combine fixed name parts. Clients come from a fixed list of fictional companies.
- Project profiles, assigned by index so the mix is stable: 6 completed, 12 ongoing, 4 overdue (ongoing with a past deadline), 4 upcoming (all Not set or Not started, start in the future), 4 on hold.
- Stage generation for a project at position `k` (0 to 9): stages before `k` are Complete, stage `k` is In progress or On hold, later stages are Not started. Completed projects are all Complete. Upcoming projects are all Not started, or all Not set for two of them. So stage rank never increases along the lifecycle.
- Tasks: 300 total, 10 per project on average (randomised 6 to 14, then adjusted so the sum is exactly 300). Owner is a project member. Due date is between the project start and deadline (or up to 14 days past the deadline for overdue projects). Tasks of completed projects are complete. In other projects a task is complete when its due date is before the project's current-stage midpoint or by random choice weighted to 60 percent. Completed tasks get `completed_at` between the project start and the earlier of now and the due date plus 3 days, and never before the project start.

### Frontend

**Design system (`index.css`)**

- Keeps the existing token names (`--bg`, `--card`, `--tx`, `--mu`, `--bd`, `--ac`, `--acs`, `--nav`, `--s0` to `--s4`) so existing pages keep working, and changes their values to the master prompt palette. Adds `--ac-dark`, `--secondary`, `--accent`, `--success`, `--warning`, `--danger`, `--info`, and the gradients `--grad-primary`, `--grad-secondary`, `--grad-success`, `--grad-bg` (light and dark values).
- Dark values are defined under `:root[data-theme="dark"]`. The `prefers-color-scheme` media block is removed. Theme resolution is done in JavaScript so System works the same everywhere.
- Utility classes `bg-grad-primary`, `bg-grad-secondary`, `bg-grad-success` via Tailwind `@utility`.
- Font: `@fontsource-variable/inter` imported in `main.tsx`. The Google Fonts `<link>` tags are removed from `index.html`.
- A `@media (prefers-reduced-motion: reduce)` block sets animation and transition durations to near zero.
- `components/ui.tsx` gains `Card`, `Button` (primary uses the gradient), `Badge` (with icon and label), `Skeleton`, `EmptyState`, `ErrorState`. Toast and confirm remain in `feedback/` and get restyled. `FormDialog` is restyled.

**Theme (context pattern, `theme/`)**

- `theme/context.ts`: `ThemeContext` with `{ preference: 'light' | 'dark' | 'system', resolved: 'light' | 'dark', setPreference }`.
- `theme/resolve.ts`: pure `resolveTheme(stored: string | null, systemDark: boolean)`; returns `dark` when stored is `dark`, or when stored is not `light`/`dark` and `systemDark` is true, otherwise `light`.
- `theme/ThemeProvider.tsx`: reads `localStorage['tracker-theme']`, subscribes to `matchMedia('(prefers-color-scheme: dark)')`, sets `data-theme` on `<html>`.
- `theme/useTheme.ts`.
- `index.html` has a small inline script (same logic as `resolveTheme`) that sets `data-theme` before first paint.

**Shell (`layout/`)**

- `config/navigation.ts` becomes grouped: `NAV_GROUPS: { label, items: { path, label, icon, roles? }[] }[]`. Groups: Workspace (Dashboard, Projects), People (Leave, e-Attendance, Relations), Finance (Billing, roles CEO and Admin), Resources (Directories), Account (Profile). The Payroll entry is deleted. The `/billing` route guard in `App.tsx` stays.
- `layout/Sidebar.tsx`: collapsible (expanded 256px, collapsed 72px), icons from `lucide-react`, active item uses `--grad-primary`, `aria-current="page"`, collapse state in `localStorage['tracker-sidebar']`.
- `layout/TopBar.tsx`: menu button (mobile), `Breadcrumbs`, page title, `ThemeSwitcher`, `ProfileMenu` (name, Role, sign out).
- `layout/MobileDrawer.tsx`: dialog-pattern drawer with focus trap, `Escape` to close, and focus return. Shown below 768px.
- `layout/BottomNav.tsx`: Dashboard, Projects, Leave, e-Attendance. Shown below 768px.
- `layout/DemoBadge.tsx`: "Pepper Labs Demo Workspace" label, shown in the TopBar and the drawer. The text comes from `GET /api/app-config`.
- `AppShell.tsx` composes these and keeps `Outlet`, the Assistant button and the feedback provider.

**Login (`pages/LoginPage.tsx`)**

Split layout: gradient panel (name, tagline, organisation, subtle geometric pattern as inline SVG) and form (email, password with show or hide, remember me, sign in). Client-side required checks run before the API call. Backend 422 messages map to fields. Demo buttons render only when `app-config.demo_logins` is true and call `POST /api/demo-login`. No registration link. `api/auth.ts` adds `demoLogin(role)` and `api/appConfig.ts` adds `getAppConfig()`.

**API layer (`src/api/`)**

- `client.ts` gains `patch`, `put` and `delete` (the `delete` returns `undefined` on 204). A 401 from any non-login call triggers the existing sign-out state through a callback registered by `AuthProvider`.
- `projects.ts`: `listProjects(params)`, `getProject(id)`, `createProject`, `updateProject`, `deleteProject`, `setStage(id, stage, status)`, plus `toProject(dto)` (maps API stages to `number[]` using `StageStatus.index`) and `fromProject` for form payloads.
- `tasks.ts`, `dashboard.ts` (`getSummary`, `getCalendar(from, to)`), `users.ts` (`listUserOptions`).
- `hooks/useProjects.ts` and siblings wrap TanStack Query with keys `['projects', params]`, `['project', id]`, `['dashboard-summary']`, `['calendar', from, to]`. Mutations invalidate `['projects']`, `['project']`, `['dashboard-summary']` and `['calendar']`, then call `useFeedback().toast(...)`.

**Pages**

- `ProjectsPage.tsx`: loads via `useProjects`. Search is debounced (300 ms) and sent to the API together with status and stage filters. Shows skeletons, an `ErrorState` with retry, and an `EmptyState`. Each card shows lifecycle progress (share of Complete stages) and task progress (done over total) as two separate bars with labels. Controls for create, delete and stage change are hidden for Staff. Delete uses the confirm dialog. Field errors from `ApiError.errors` are passed to `FormDialog`. Deadline text comes from the existing `deadlineInfo`, which pairs the colour with text.
- `DashboardPage.tsx`: welcome banner (gradient), four KPI cards (active, overdue, pending items, upcoming deadlines) linking to `/projects?status=...`, Recharts `PieChart` for status distribution and `BarChart` for task completion, the Lifecycle_Matrix (cell colour plus a letter or icon, `title` tooltip), `CalendarPanel` with Month, Week and Agenda views fed by `getCalendar`, and the existing demo panels (announcements, invoices, subscriptions, attendance) each tagged with a "Demo data" badge. Charts have a text summary or table alternative for accessibility.
- `Projects` filters read from the URL query string (`?status=overdue`), so KPI links work.
- Pages that used `data.projects` for selectors (`BillingPage` line 44) switch to `useProjects({ per_page: 100 })` names.

**Payroll removal**: delete `pages/PayrollPage.tsx`, its route, nav item, `EPF_RATE`, `SOCSO_EIS_SEN`, payroll types and demo records in `store/demo.ts` and `store/types.ts`. Add `<Route path="/payroll" element={<Navigate to="/" replace />} />`. Rewrite any user-facing text that mentions payroll terms, including Profile and Assistant canned replies.

**Restyling other modules**: pages keep their logic. Existing hard-coded colours are replaced by tokens, tables get an `overflow-x-auto` wrapper or a card layout below 768px, and the Assistant header uses `--grad-primary`.

**Documentation**: `docs/feature-preservation-checklist.md` (built by reading the original pages and `Tracker.html`) and a root `README.md` with setup commands. `backend/.env.example` is audited so it contains no secrets.

## Data Models

```mermaid
erDiagram
  users ||--o{ projects : owns
  users ||--o{ project_members : joins
  projects ||--o{ project_members : has
  projects ||--|{ project_stage_statuses : has
  projects ||--o{ tasks : has
  users ||--o{ tasks : assigned
```

**projects**

| Column | Type | Notes |
| --- | --- | --- |
| id | bigint PK | |
| code | string(20), unique | `PRJ-0001` format, generated on create |
| name | string(160) | indexed |
| client_name | string(160) | indexed. Relations contacts are still demo data, so the client is text in this phase. |
| description | text, nullable | |
| owner_id | FK users, restrictOnDelete | indexed |
| start_date | date, nullable | |
| deadline | date, nullable | indexed |
| created_at, updated_at | timestamps | UTC |

**project_members**: `project_id` (FK, cascade), `user_id` (FK, cascade), unique `(project_id, user_id)`.

**project_stage_statuses**: `id`, `project_id` (FK, cascade), `stage` (unsigned tinyint, 0 to 9), `status` (string(16)), unique `(project_id, stage)`, index `(status)`.

**tasks**: `id`, `project_id` (FK, cascade), `text` (string(255)), `owner_id` (FK users, nullOnDelete, nullable), `due_date` (date, nullable), `priority` (string(8), default `Medium`), `completed_at` (timestamp, nullable), timestamps. Indexes on `(project_id, completed_at)`, `owner_id`, `due_date`.

The `created_at` and database timestamps stay UTC. Display conversion to Asia/Kuala_Lumpur happens in the Frontend (`lib/format.ts`). `config/app.php` timezone stays `UTC`.

No payroll tables exist or are created. No money columns are introduced in this slice (Requirement 6.4 is satisfied by the rule that future money columns use integer sen; a test asserts the new tables contain no float or decimal columns).

**Frontend types**: `Project` in `store/types.ts` gains `code`, `ownerId`, `ownerName`, `description`, `memberIds`, `derivedStatus` and `taskCounts`, and keeps `stages: number[]`. `tasks: Task[]` stays on the detail view, with `Task.owner` changing to `{ id, name }`.

## Error Handling

| Condition | Backend response | Frontend behaviour |
| --- | --- | --- |
| Unauthenticated | 401 JSON | Session state cleared, redirect to login. |
| Policy denial | 403 JSON | Toast "You do not have permission". Controls are already hidden by Role. |
| Unknown project, task or stage | 404 JSON | Error state with a link back to the Projects list. |
| Validation failure (including start after deadline) | 422 with `errors` | Messages shown next to fields in `FormDialog`. |
| Login rate limit | 429 | Message "Too many attempts. Try again shortly." |
| Network failure or 5xx | 500 or none | `ErrorState` with retry, toast for mutations. Mutations are never retried automatically. |
| Delete or multi-row write failure | Transaction rolled back | Toast with the failure. No partial data. |

Project creation (project, members, ten stage rows) and deletion run in `DB::transaction`. The exception handler already renders JSON for `api/*`.

## Testing Strategy

**Backend (PHPUnit 12, `RefreshDatabase`, SQLite in memory)**

- Feature tests per endpoint (Requirement 17.1): success, 422, 401, 403, 404 where applicable. Files: `ProjectApiTest`, `ProjectStageApiTest`, `TaskApiTest`, `DashboardApiTest`, `CalendarApiTest`, `AppConfigTest`, `DemoLoginTest`.
- Example tests: no route name or URI contains `payroll` (17.4); a `/payroll` API request returns 404; the Seeder counts match Requirement 13; `DemoLoginTest` checks the route exists locally and is absent in other environments; production skips demo seeding; migrations create no float or decimal columns; the frontend constants file lists the same ten stage names and five statuses as the enums (Requirement 6.7).
- Property-style tests for the properties below: PHPUnit with a data provider or loop of 100 iterations driven by a seeded `Randomizer`, since the PHP ecosystem has no maintained property-testing library. Each test prints its seed on failure so a case can be replayed.

**Frontend**

- `vitest` and `fast-check` are added as dev dependencies, with an `npm test` script (`vitest run`). Properties run with at least 100 runs. Each test is tagged `Feature: tracker-2-foundation, Property N: ...`.
- Pure logic under test: `resolveTheme`, `toProject` and `fromProject`, `deadlineInfo`, the lifecycle progress calculation, and the filter query-string builder.
- Rendering behaviour that is not a property (shell layout, drawer, bottom navigation, restyled pages, gradient usage, login layout, Dashboard panels) is checked manually and by `npm run build` and `npm run lint`. There are no snapshot tests. A manual checklist in `docs/qa-checklist.md` lists the viewport and theme combinations to inspect.

**Gates** (Requirement 17.6): `composer test`, `vendor/bin/pint --test`, `npm run lint`, `npm test`, `npm run build`.

**Requirement-to-test routing**

| Requirements | Test type |
| --- | --- |
| 1.1, 1.2, 1.3, 1.5, 15, 16 | Example and smoke checks (search tests, file checks). |
| 1.4, 4.x, 5.x, 10.2 to 10.4, 10.8 to 10.10, 10.12, 12.3 to 12.9, 12.11, 14.x | Manual and build checks. |
| 2.1 to 2.7 | Smoke (CSS contains tokens) and manual. |
| 3.x | Property (theme resolution) plus example tests for storage. |
| 6.x, 7.x, 8.x, 9.x | Feature tests and properties. |
| 10.1, 10.5 to 10.7, 10.11, 11.x, 12.1, 12.2, 12.10 | Properties and integration tests. |
| 13.x | Example tests and a property for the Seeder. |
| 17.x | Meta (the test suite itself). |


## Correctness Properties

A property is a statement that must hold for all valid inputs. Each property below maps to one property-based test with at least 100 iterations. Backend properties use PHPUnit with a seeded `Randomizer` generator. Frontend properties use `fast-check`. Each test carries the tag `Feature: tracker-2-foundation, Property N: <title>`.

### Property 1: Theme resolution

*For any* stored value (`light`, `dark`, `system`, `null` or an arbitrary string) and any system dark-mode flag, `resolveTheme` returns `dark` when the stored value is `dark`, returns `light` when it is `light`, and otherwise returns `dark` exactly when the system flag is true.

**Validates: Requirements 3.4, 3.5, 3.6**

### Property 2: Every created project has ten ordered stage statuses

*For any* valid project payload, with or without supplied stage statuses, the created project has exactly ten stage rows with stage values 0 to 9 in order. Each status equals the supplied value for that stage, or Not set when none was supplied. `show` returns them in the same order.

**Validates: Requirements 6.2, 6.5, 7.3**

### Property 3: Deleting a project removes its dependants

*For any* project with any number of tasks, stage rows and members, deleting it leaves no stage, task or membership rows that reference it, and leaves all other projects' rows unchanged.

**Validates: Requirements 6.6**

### Property 4: Project visibility

*For any* set of projects, users and memberships, a CEO or Admin sees every project through `GET /api/v1/projects`, and a Staff user sees exactly the projects they own or are a member of. No other project id appears in the list or can be fetched by id (403 or 404).

**Validates: Requirements 7.1, 9.3, 9.4**

### Property 5: Filtering and sorting match a reference model

*For any* dataset and any combination of search term, derived status, stage and sort field with direction, the returned project ids equal those produced by an independent in-memory filter and sort of the same visible set, in the same order.

**Validates: Requirements 7.2**

### Property 6: Partial update changes only supplied fields

*For any* existing project and any subset of updatable fields with valid values, `PATCH` changes exactly those fields and leaves every other field, the stage statuses and the tasks unchanged.

**Validates: Requirements 7.5**

### Property 7: Stage update is isolated

*For any* project, stage index from 0 to 9 and status, `PATCH .../stages/{stage}` sets that stage to the status and leaves the other nine stage statuses unchanged.

**Validates: Requirements 7.7**

### Property 8: Date ordering

*For any* pair of start and deadline dates (including a `PATCH` that supplies only one of them), the request succeeds if and only if the resulting start date is not later than the resulting deadline. A rejected request leaves the stored project unchanged.

**Validates: Requirements 7.10**

### Property 9: Completion timestamp matches completion state

*For any* sequence of complete and incomplete updates on a task, after each update `completed_at` is non-null if and only if the task is complete.

**Validates: Requirements 8.4, 8.5**

### Property 10: Unauthenticated requests are rejected

*For any* registered route whose URI starts with `api/v1`, an unauthenticated request with a valid-looking payload receives status 401 and no data changes.

**Validates: Requirements 9.1, 9.2**

### Property 11: Staff may change only their own tasks

*For any* Staff user, project they can view and task in it, a task update succeeds if and only if the task's owner is that user. A denied update returns 403 and leaves the task unchanged.

**Validates: Requirements 9.5**

### Property 12: Filter state round trip

*For any* filter state (search text, status, stage, owner, sort, page), serialising it to query parameters and parsing it back yields the same state.

**Validates: Requirements 10.5**

### Property 13: Lifecycle progress and task progress are independent

*For any* list of stage statuses and any task counts, lifecycle progress equals the number of Complete stages divided by ten, task progress equals done divided by total (zero when total is zero), and changing one input never changes the other output.

**Validates: Requirements 10.6**

### Property 14: Stage adapter round trip

*For any* API project with ten stage statuses, converting to the frontend `number[]` form and back yields the original statuses in the original order.

**Validates: Requirements 10.12**

### Property 15: Deadline text reflects the day difference

*For any* deadline and current date, `deadlineInfo` returns a non-empty text that states the number of days left for a future date, "Due today" for the same date, and the number of days overdue for a past date, unless the project is complete, in which case it returns "Completed". The overdue and left counts equal the absolute day difference.

**Validates: Requirements 11.1, 11.2, 11.3, 11.5**

### Property 16: Passing time does not change project state

*For any* project and any two dates, evaluating its derived status and stage statuses at the later date leaves its stored stage statuses and its completed state identical to the earlier evaluation. Only the overdue flag may differ.

**Validates: Requirements 11.4**

### Property 17: Dashboard summary matches a reference model

*For any* dataset of projects and tasks and any user, the summary counts equal those computed by an independent model over the projects the user may view. In addition, `active + completed + on_hold + upcoming` equals `total`, and an empty dataset returns all zeros.

**Validates: Requirements 12.1, 12.9, 12.10**

### Property 18: Calendar range

*For any* dataset and any date range, every returned event has a date within the range inclusive, and every project start, project deadline and task due date of a visible project that falls within the range appears exactly once.

**Validates: Requirements 12.2**

### Property 19: Seeded stage order

*For any* seeded project, the advancement rank of its stage statuses never increases from the first stage to the tenth.

**Validates: Requirements 13.4**

### Property 20: Seeded task validity

*For any* seeded task, its project exists, its owner is a seeded user and a member of the project, its due date is not before the project start date, it has `completed_at` if and only if it is complete, and any `completed_at` is not before the project start date.

**Validates: Requirements 13.3, 13.6**

### Property 21: Seeder determinism

*For any* run of the Seeder at a fixed current date, running it again on a fresh database produces the same user names, project names, memberships, stage statuses, and task texts, owners and relative date offsets.

**Validates: Requirements 13.7**
