# Implementation Plan: Tracker 2.0 Foundation

## Overview

Backend first (enums, migrations, seeder, API, policies), then the frontend (payroll removal, design system, theme, shell, login, API layer, Projects, Dashboard), then documentation and a final gate. The backend language is PHP 8.4 with Laravel 13. The frontend language is TypeScript with React. Tasks marked `*` are optional property or test tasks and can be skipped for a faster MVP. Each property test carries the tag `Feature: tracker-2-foundation, Property N: <title>`.

## Notes

- Tasks marked with `*` are optional. Their property tests still validate the correctness properties in the design.
- Backend migrations must run on both SQLite (tests) and MySQL (local development).
- Leave, e-Attendance, Relations, Billing, Directories and Profile keep demo data in this spec. Their persistence belongs to later specs.

## Tasks

- [x] 1. Backend domain foundation
  - [x] 1.1 Create enums in `backend/app/Enums`
    - `LifecycleStage` (int 0 to 9 in the fixed order, `label()`, `ordered()`), `StageStatus` (string, `index()`, `rank()`), `TaskPriority`
    - _Requirements: 6.3_
  - [x] 1.2 Create migrations for `projects`, `project_members`, `project_stage_statuses` and `tasks`
    - Foreign keys, indexes and unique constraints as in the design data model. Must run on SQLite and MySQL. No money columns.
    - _Requirements: 6.1, 6.2, 6.4_
  - [x] 1.3 Create models, relations, scopes and factories
    - `Project` (`visibleTo`, derived-status scopes, `search`, `atStage`), `ProjectStageStatus`, `Task`, plus factories. Project `code` is generated on create.
    - _Requirements: 6.1, 6.2, 7.1, 7.2_

- [x] 2. Synthetic seed data
  - [x] 2.1 Implement `DemoSeeder` and update `DatabaseSeeder`
    - Seeded `Random\Randomizer` with `Mt19937`. 1 CEO, 3 Admin, 26 Staff on `example.com`. 30 projects (first 10 use the master prompt names), 300 tasks, stage profiles that never increase in rank. `DatabaseSeeder` skips demo data in production and drops the old `@pepper.my` accounts.
    - _Requirements: 13.1, 13.2, 13.3, 13.4, 13.5, 13.6, 13.7, 13.8, 13.9_
  - [x] 2.2 Write example tests for the Seeder
    - Counts, `example.com` emails, example project names, mix of derived statuses, production environment skips demo data
    - _Requirements: 13.1, 13.2, 13.3, 13.5, 13.9, 17.5_
  - [x] 2.3 Write property test for seeded stage order
    - **Property 19: Seeded stage order**
    - **Validates: Requirements 13.4**
  - [x] 2.4 Write property test for seeded task validity
    - **Property 20: Seeded task validity**
    - **Validates: Requirements 13.3, 13.6**
  - [x] 2.5 Write property test for Seeder determinism
    - **Property 21: Seeder determinism**
    - **Validates: Requirements 13.7**

- [x] 3. Projects, stages and tasks API
  - [x] 3.1 Create `ProjectPolicy` and `TaskPolicy` and register them in `AppServiceProvider`
    - Rules per the design table
    - _Requirements: 9.1, 9.3, 9.4, 9.5, 9.6, 9.7_
  - [x] 3.2 Create FormRequests
    - `StoreProjectRequest`, `UpdateProjectRequest` (merges stored dates before comparing), `UpdateStageRequest`, `StoreTaskRequest`, `UpdateTaskRequest` (owner must be an active user)
    - _Requirements: 7.8, 7.10, 7.11, 8.7_
  - [x] 3.3 Create API Resources
    - `ProjectResource` (ten ordered stages, derived status, task counts), `TaskResource`, user option resource
    - _Requirements: 7.3, 7.11_
  - [x] 3.4 Implement `ProjectController` and the `GET /api/v1/users` options endpoint, and add `/api/v1` routes
    - Pagination, search, status, stage, owner and sort filters. Create and delete run in a transaction and create the ten stage rows.
    - _Requirements: 6.5, 6.6, 7.1, 7.2, 7.3, 7.4, 7.5, 7.6, 7.9, 9.1_
  - [x] 3.5 Implement `ProjectStageController@update`
    - Stage constrained to 0 to 9, otherwise 404
    - _Requirements: 7.7, 7.9_
  - [x] 3.6 Implement `TaskController`
    - List, create, update (sets or clears `completed_at` in UTC) and delete
    - _Requirements: 8.1, 8.2, 8.3, 8.4, 8.5, 8.6_
  - [x] 3.7 Enable activity logging on `Project` and `Task`
    - Log created, updated and deleted with the acting user
    - _Requirements: 9.8_
  - [x] 3.8 Write feature tests for projects, stages, tasks and the users endpoint
    - Success, 422, 401, 403 and 404 cases per endpoint, Staff restrictions, activity log entries, ordered stages
    - _Requirements: 7.4, 7.6, 7.8, 7.9, 8.1, 8.2, 8.3, 8.6, 8.7, 9.3, 9.6, 9.7, 9.8, 17.1, 17.2, 17.3_
  - [x] 3.9 Write property test for stage creation
    - **Property 2: Every created project has ten ordered stage statuses**
    - **Validates: Requirements 6.2, 6.5, 7.3**
  - [x] 3.10 Write property test for cascade delete
    - **Property 3: Deleting a project removes its dependants**
    - **Validates: Requirements 6.6**
  - [x] 3.11 Write property test for project visibility
    - **Property 4: Project visibility**
    - **Validates: Requirements 7.1, 9.3, 9.4**
  - [x] 3.12 Write property test for filtering and sorting
    - **Property 5: Filtering and sorting match a reference model**
    - **Validates: Requirements 7.2**
  - [x] 3.13 Write property test for partial update
    - **Property 6: Partial update changes only supplied fields**
    - **Validates: Requirements 7.5**
  - [x] 3.14 Write property test for stage isolation
    - **Property 7: Stage update is isolated**
    - **Validates: Requirements 7.7**
  - [x] 3.15 Write property test for date ordering
    - **Property 8: Date ordering**
    - **Validates: Requirements 7.10**
  - [x] 3.16 Write property test for completion timestamps
    - **Property 9: Completion timestamp matches completion state**
    - **Validates: Requirements 8.4, 8.5**
  - [x] 3.17 Write property test for unauthenticated rejection
    - **Property 10: Unauthenticated requests are rejected**
    - **Validates: Requirements 9.1, 9.2**
  - [x] 3.18 Write property test for Staff task edits
    - **Property 11: Staff may change only their own tasks**
    - **Validates: Requirements 9.5**

- [x] 4. Dashboard and calendar API
  - [x] 4.1 Implement `DashboardController@summary`
    - Aggregate queries over `visibleTo`, 60-second per-user cache cleared on project and task writes
    - _Requirements: 12.1, 12.9, 12.10_
  - [x] 4.2 Implement `CalendarController@index` and `CalendarRequest`
    - Project start dates, deadlines and task due dates within the range. Range limited to 100 days.
    - _Requirements: 12.2_
  - [x] 4.3 Write feature tests for the dashboard and calendar endpoints
    - 401, 422 for bad ranges, empty dataset returns zeros, Staff scoping
    - _Requirements: 12.1, 12.2, 12.9, 17.1_
  - [x] 4.4 Write property test for the dashboard summary
    - **Property 17: Dashboard summary matches a reference model**
    - **Validates: Requirements 12.1, 12.9, 12.10**
  - [x] 4.5 Write property test for calendar ranges
    - **Property 18: Calendar range**
    - **Validates: Requirements 12.2**

- [x] 5. App configuration and guard tests
  - [x] 5.1 Implement `GET /api/app-config` and the local-only `POST /api/demo-login`
    - Demo login logs in the first active seeded user of the requested Role, throttled
    - _Requirements: 5.7, 5.8_
  - [x] 5.2 Write guard tests
    - No route contains `payroll`, no register route, no demo-reset route, demo-login absent outside local, new tables have no float or decimal columns, frontend stage and status constants match the enums, `.env.example` has no secrets
    - _Requirements: 1.3, 5.7, 5.8, 5.9, 6.4, 6.7, 13.10, 16.1, 17.4_

- [x] 6. Checkpoint: backend complete
  - Run `composer test` and `vendor/bin/pint --test` in `backend/`. Ensure all tests pass, ask the user if questions arise.

- [x] 7. Remove Payroll from the frontend
  - [x] 7.1 Delete the Payroll page, route, navigation entry, constants, types and demo records
    - Remove `PayrollPage.tsx`, `EPF_RATE`, `SOCSO_EIS_SEN` and payroll demo data. Add a `/payroll` redirect to `/`. Rewrite any remaining user-facing payroll wording (Profile, Assistant replies).
    - _Requirements: 1.1, 1.2, 1.4, 1.5_

- [x] 8. Design system
  - [x] 8.1 Add dependencies and test tooling
    - `npm install recharts lucide-react @fontsource-variable/inter` and `npm install -D vitest fast-check`. Add the `test` script (`vitest run`). Remove the Google Fonts links from `index.html` and import Inter in `main.tsx`.
    - _Requirements: 2.4_
  - [x] 8.2 Implement tokens, gradients, reduced motion and shared components
    - Update `index.css` with the master prompt palette, light and dark values under `data-theme`, gradient variables and utilities. Extend `components/ui.tsx` with Card, Button, Badge, Skeleton, EmptyState and ErrorState. Restyle `FormDialog` and the feedback toast and confirm.
    - _Requirements: 2.1, 2.2, 2.3, 2.5, 2.6, 2.7_

- [x] 9. Theme switching
  - [x] 9.1 Implement the theme module
    - `theme/resolve.ts`, `context.ts`, `ThemeProvider.tsx`, `useTheme.ts`, the inline pre-paint script in `index.html`, and wire the provider in `main.tsx`. Preference is stored in `localStorage['tracker-theme']`.
    - _Requirements: 3.2, 3.3, 3.4, 3.5, 3.6_
  - [x] 9.2 Write property test for theme resolution
    - **Property 1: Theme resolution**
    - **Validates: Requirements 3.4, 3.5, 3.6**

- [x] 10. Application shell
  - [x] 10.1 Convert `config/navigation.ts` to grouped navigation with icons
    - Groups Workspace, People, Finance (CEO and Admin), Resources and Account. Add a test that Staff do not receive the Finance group.
    - _Requirements: 4.1, 4.4_
  - [x] 10.2 Build `Sidebar`, `TopBar`, `Breadcrumbs`, `ThemeSwitcher`, `ProfileMenu` and `DemoBadge`
    - Collapse state in `localStorage['tracker-sidebar']`, keyboard operable, active item uses the primary gradient, sign out calls the logout endpoint
    - _Requirements: 3.1, 4.2, 4.3, 4.7, 4.8, 4.9, 4.10_
  - [x] 10.3 Build `MobileDrawer` and `BottomNav` and rewrite `AppShell`
    - Drawer with focus trap and Escape handling below 768px, bottom navigation with four links
    - _Requirements: 4.5, 4.6, 4.9_

- [x] 11. Login screen
  - [x] 11.1 Rebuild `LoginPage` and add `getAppConfig` and `demoLogin` API functions
    - Split layout, tagline and organisation name, show or hide password, remember me, required-field checks before the API call, backend field errors, demo buttons only when `demo_logins` is true, no registration link
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9_

- [x] 12. Frontend API layer
  - [x] 12.1 Extend `api/client.ts` with `patch`, `put` and `delete`, and add 401 handling
    - A 401 from a non-login call clears the session through a callback registered by `AuthProvider`
    - _Requirements: 10.1_
  - [x] 12.2 Add `api/projects.ts`, `api/tasks.ts`, `api/dashboard.ts`, `api/users.ts` and TanStack Query hooks
    - `toProject` and `fromProject` adapters, query keys and invalidation, toast on mutation, filter state to query string helpers
    - _Requirements: 10.1, 10.5, 10.7, 10.11, 10.12_
  - [x] 12.3 Write property test for the stage adapter
    - **Property 14: Stage adapter round trip**
    - **Validates: Requirements 10.12**
  - [x] 12.4 Write property test for filter state serialisation
    - **Property 12: Filter state round trip**
    - **Validates: Requirements 10.5**

- [x] 13. Projects page on live data
  - [x] 13.1 Add progress helpers and update `deadline.ts`
    - Lifecycle progress and task progress calculators, days-overdue text for tasks, derived status helper. Keep the original stage calculation logic.
    - _Requirements: 10.6, 11.1, 11.2, 11.3, 11.4, 11.5_
  - [x] 13.2 Write property test for independent progress indicators
    - **Property 13: Lifecycle progress and task progress are independent**
    - **Validates: Requirements 10.6**
  - [x] 13.3 Write property test for deadline text
    - **Property 15: Deadline text reflects the day difference**
    - **Validates: Requirements 11.1, 11.2, 11.3, 11.5**
  - [x] 13.4 Write property test for time passing
    - **Property 16: Passing time does not change project state**
    - **Validates: Requirements 11.4**
  - [x] 13.5 Rebuild `ProjectsPage`, `ProjectDialog` and task controls on the API
    - Debounced search, status and stage filters read from the URL query, skeleton, error and empty states, two separate progress bars, confirm before delete, field errors, Staff controls hidden, ten stages in order
    - _Requirements: 10.2, 10.3, 10.4, 10.5, 10.6, 10.7, 10.8, 10.9, 10.10, 10.11, 10.12, 11.1, 11.2, 11.3, 11.5_
  - [x] 13.6 Remove projects from the demo store and update `BillingPage`
    - Drop `projects` from `AppData` and `demo.ts`. The Billing project selector uses the projects API.
    - _Requirements: 10.1, 12.11_

- [x] 14. Dashboard on live data
  - [x] 14.1 Rebuild `DashboardPage`
    - Gradient welcome banner, four KPI cards linking to filtered Projects, Recharts status and task charts with text alternatives, Lifecycle_Matrix with letter or icon and tooltip, skeletons, empty state, and demo panels tagged "Demo data"
    - _Requirements: 12.3, 12.4, 12.5, 12.6, 12.8, 12.9, 12.10, 12.11_
  - [x] 14.2 Extend `CalendarPanel` with Month, Week and Agenda views fed by the calendar API
    - Selecting an event opens the related project
    - _Requirements: 12.2, 12.7_

- [x] 15. Restyle remaining modules
  - [x] 15.1 Apply tokens, responsive tables and the gradient Assistant header
    - Leave, e-Attendance, Relations, Billing, Directories, Profile and Assistant keep their behaviour, render in both themes, and use card or scroll layouts below 768px
    - _Requirements: 14.1, 14.2, 14.3, 14.4_

- [x] 16. Documentation and environment
  - [x] 16.1 Write `docs/feature-preservation-checklist.md`
    - List each original feature by module with source file and status Preserved, Improved or Removed. Only Payroll is Removed.
    - _Requirements: 15.1, 15.2, 15.3_
  - [x] 16.2 Write the root `README.md`, `docs/qa-checklist.md` and audit `backend/.env.example`
    - Exact install, migrate, seed and run commands, PHP version note, and viewport and theme QA list
    - _Requirements: 16.1, 16.2, 16.3, 16.4_

- [x] 17. Final checkpoint
  - Run `composer test`, `vendor/bin/pint --test`, `npm run lint`, `npm test` and `npm run build`. Ensure all pass, ask the user if questions arise.
  - _Requirements: 17.6_

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1", "7.1", "8.1"] },
    { "id": 1, "tasks": ["1.2", "8.2", "9.1", "10.1", "12.1"] },
    { "id": 2, "tasks": ["1.3", "9.2", "10.2", "11.1", "12.2"] },
    { "id": 3, "tasks": ["2.1", "3.1", "3.2", "3.3", "3.7", "10.3", "12.3", "12.4", "13.1"] },
    { "id": 4, "tasks": ["2.2", "2.3", "2.4", "2.5", "3.4", "3.5", "3.6", "4.1", "4.2", "5.1", "13.2", "13.3", "13.4", "13.5"] },
    { "id": 5, "tasks": ["3.8", "3.9", "3.10", "3.11", "3.12", "3.13", "3.14", "3.15", "3.16", "3.17", "3.18", "4.3", "4.4", "4.5", "5.2", "13.6", "14.1", "14.2"] },
    { "id": 6, "tasks": ["6", "15.1", "16.1", "16.2"] },
    { "id": 7, "tasks": ["17"] }
  ]
}
```
