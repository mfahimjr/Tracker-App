# Requirements Document

## Introduction

This spec covers Phase 1 of the Tracker 2.0 upgrade (see `Tracker_2.0_Master_Prompt.docx`, section 29). It is the foundation slice only. Later phases (Leave, e-Attendance, Relations, Finance, AI, integrations) get their own specs.

The slice has four parts:

1. Remove Payroll completely from the frontend and backend.
2. Introduce the Tracker 2.0 design system (indigo-to-violet gradients, navy sidebar, light and dark themes) and a redesigned application shell and login screen.
3. Make the Projects module and the Dashboard project and task metrics persistent. They move from in-memory demo data to Laravel API endpoints backed by MySQL, with a deterministic synthetic seeder.
4. Record a feature preservation checklist so every non-payroll feature of the original Tracker is accounted for.

All other modules (Leave, Attendance, Relations, Billing, Directories, Profile, Assistant) keep working on the existing demo data in this slice. Their pages receive the new design system but not new persistence.

Decisions taken with the user:

- Runtime is PHP 8.4 (installed locally as 8.4.27). The platform requirement in `composer.json` stays `^8.3`.
- The frontend adds only Recharts and Lucide React. Existing hand-built components stay. shadcn/ui, TanStack Table, FullCalendar, dnd-kit and similar libraries are deferred to the modules that need them.
- The deleted `CLAUDE.md` and original requirements `.docx` stay deleted. The master prompt is the source of truth.

## Glossary

- **Tracker**: The Tracker 2.0 web application, comprising the Frontend and the Backend.
- **Frontend**: The React and TypeScript single-page application in `frontend/`.
- **Backend**: The Laravel API in `backend/`.
- **Shell**: The persistent application layout made of the Sidebar and the Top_Bar around the routed page.
- **Sidebar**: The collapsible left navigation of the Shell.
- **Top_Bar**: The header of the Shell containing breadcrumbs, page title, theme switcher and profile menu.
- **Design_System**: The set of CSS custom properties, gradients, typography and shared components defined in `frontend/src/index.css` and `frontend/src/components/`.
- **Theme**: One of Light, Dark or System appearance modes.
- **Payroll**: The payroll module, payslips, salary data, EPF, SOCSO, EIS and statutory deduction calculations.
- **Project**: A business engagement with a client, owner, dates, status, priority and ten lifecycle stages.
- **Lifecycle_Stage**: One of the ten fixed Project stages, in this order: POC Agreement, Fact Finding, Requirement Mapping, Workflow Presentation, Immersion, Solution Training, Finetuning, Lunch&Learn, Post L&L, CFA Paper.
- **Stage_Status**: One of Complete, In progress, On hold, Not started or Not set, assigned to a Lifecycle_Stage of a Project.
- **Action_Item**: A task belonging to one Project, with an owner, due date and completion state.
- **Lifecycle_Matrix**: The Dashboard grid with Projects as rows and the ten Lifecycle_Stages as columns.
- **Seeder**: The deterministic Laravel database seeder that creates synthetic data.
- **Synthetic_Data**: Fictional data created by the Seeder. It uses `example.com` email addresses and contains no real personal data.
- **Demo_Workspace_Indicator**: A persistent label in the Shell identifying the data as the Pepper Labs Demo Workspace.
- **Role**: One of CEO, Admin or Staff.
- **Policy**: A Laravel authorization policy that decides whether a user may act on a record.
- **Preservation_Checklist**: The document `docs/feature-preservation-checklist.md` comparing original Tracker features with Tracker 2.0.
- **Dashboard**: The landing page showing KPI cards, charts, the Lifecycle_Matrix and the project calendar.

## Requirements

### Requirement 1: Remove Payroll

**User Story:** As a business owner, I want Payroll removed entirely, so that Tracker holds no salary or statutory contribution data.

#### Acceptance Criteria

1. THE Frontend SHALL contain no Payroll page, route, navigation entry, component, constant or demo data.
2. THE Frontend SHALL NOT define the EPF rate or SOCSO and EIS constants.
3. THE Backend SHALL NOT define any Payroll route, controller, model, migration, permission or seeded data.
4. WHEN a signed-in user requests the former `/payroll` URL, THE Frontend SHALL redirect the user to the Dashboard.
5. THE Tracker SHALL NOT display the words "payroll", "payslip", "EPF", "SOCSO" or "EIS" in any user-facing text.

### Requirement 2: Design system foundation

**User Story:** As a user, I want a consistent premium interface, so that Tracker feels like one integrated product.

#### Acceptance Criteria

1. THE Design_System SHALL define the colour tokens of master prompt section 4 as CSS custom properties: Primary `#6366F1`, Primary dark `#4338CA`, Secondary `#8B5CF6`, Accent `#14B8A6`, Sidebar `#111827`, Main background `#F5F7FB`, Card background `#FFFFFF`, Primary text `#0F172A`, Secondary text `#64748B`, Border `#E2E8F0`, Success `#10B981`, Warning `#F59E0B`, Danger `#EF4444` and Information `#0EA5E9`.
2. THE Design_System SHALL define the five named gradients (Primary, Secondary, Success, Light background, Dark background) as CSS custom properties using the exact values in master prompt section 4.
3. THE Design_System SHALL provide a dark-mode value for every colour token.
4. THE Design_System SHALL use Inter as the primary font family.
5. THE Design_System SHALL provide shared components for card, button, status badge, skeleton loader, empty state, toast and confirmation dialog.
6. WHILE the user has enabled the operating-system reduced-motion preference, THE Design_System SHALL disable non-essential animations and transitions.
7. THE Design_System SHALL apply gradients only to the welcome banner, primary buttons, the active navigation item, progress bars and the login screen.

### Requirement 3: Theme switching

**User Story:** As a user, I want to choose light, dark or system appearance, so that I can work comfortably in any lighting.

#### Acceptance Criteria

1. THE Top_Bar SHALL provide a Theme switcher offering Light, Dark and System options.
2. WHEN the user selects a Theme, THE Frontend SHALL apply it immediately without a page reload.
3. WHEN the user selects a Theme, THE Frontend SHALL store the selection in browser local storage.
4. WHEN the Frontend loads, THE Frontend SHALL apply the stored Theme before the first paint to avoid a flash of the wrong theme.
5. WHILE the selected Theme is System, THE Frontend SHALL follow the operating-system colour scheme and update when it changes.
6. IF no Theme has been stored, THEN THE Frontend SHALL use the System Theme.

### Requirement 4: Application shell and navigation

**User Story:** As a user, I want a clear collapsible sidebar and top bar, so that I can reach every module quickly on any device.

#### Acceptance Criteria

1. THE Sidebar SHALL group links under Workspace (Dashboard, Projects), People (Leave, e-Attendance, Relations), Finance (Billing) and Resources (Directories), plus Profile.
2. THE Sidebar SHALL show an icon and a label for each link and a visible indicator on the active link.
3. WHEN the user activates the Sidebar collapse control, THE Sidebar SHALL toggle between an expanded state and an icon-only state and keep the choice in local storage.
4. WHILE the signed-in Role is Staff, THE Sidebar SHALL hide the Finance group.
5. WHILE the viewport width is below 768 pixels, THE Shell SHALL replace the Sidebar with an accessible drawer opened from the Top_Bar.
6. WHILE the viewport width is below 768 pixels, THE Shell SHALL show a bottom navigation bar with the Dashboard, Projects, Leave and e-Attendance links.
7. THE Top_Bar SHALL show breadcrumbs, the page title, the Theme switcher and a profile menu with the user's name, Role and a sign-out action.
8. WHEN the user activates sign-out, THE Frontend SHALL call the logout endpoint and return to the login screen.
9. THE Shell SHALL display the Demo_Workspace_Indicator on every authenticated page.
10. THE Sidebar SHALL be operable by keyboard and show a visible focus indicator on each interactive element.

### Requirement 5: Login screen

**User Story:** As a user, I want a branded login screen, so that signing in is clear and professional.

#### Acceptance Criteria

1. THE Frontend SHALL display the login screen as a split layout, with a gradient branding panel on the left and the sign-in form on the right.
2. THE branding panel SHALL show the Tracker 2.0 name, the tagline "Plan smarter. Track better. Deliver more." and the organisation name Pepper Labs Sdn Bhd.
3. THE sign-in form SHALL provide email and password fields, a show or hide password control, a remember-me checkbox and a sign-in button.
4. WHILE the viewport width is below 768 pixels, THE Frontend SHALL hide the branding panel and show a compact brand header above the form.
5. IF the Backend rejects the credentials, THEN THE Frontend SHALL show the validation message returned by the Backend next to the relevant field.
6. IF the email or password field is empty on submit, THEN THE Frontend SHALL show a required-field message and SHALL NOT call the Backend.
7. WHILE the Backend environment is local, THE login screen SHALL offer one demo sign-in button per Role.
8. WHILE the Backend environment is not local, THE login screen SHALL NOT offer demo sign-in buttons.
9. THE login screen SHALL NOT offer public registration.

### Requirement 6: Persistent project data model

**User Story:** As a developer, I want projects, stages and action items stored in MySQL, so that data survives page reloads and server restarts.

#### Acceptance Criteria

1. THE Backend SHALL store Projects, per-project Stage_Statuses and Action_Items in relational tables created by migrations, with foreign keys and indexes on every foreign key and on commonly filtered columns.
2. THE Backend SHALL store exactly one Stage_Status row for each of the ten Lifecycle_Stages of every Project.
3. THE Backend SHALL store the Lifecycle_Stages and Stage_Statuses as PHP backed enums in `App\Enums`, with the ten stages in the order listed in the Glossary.
4. THE Backend SHALL store monetary amounts as integer minor units (sen).
5. WHEN a Project is created, THE Backend SHALL create its ten Stage_Status rows with the status Not set, unless the request supplies statuses.
6. WHEN a Project is deleted, THE Backend SHALL delete its Stage_Status rows and Action_Items in the same database transaction.
7. THE Frontend constants in `frontend/src/lib/constants.ts` and `frontend/src/config/lifecycle.ts` SHALL match the Backend enums in names and order.

### Requirement 7: Projects API

**User Story:** As a user, I want to list, create, edit and delete projects through the API, so that the Projects page works on real data.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/projects`, THE Backend SHALL return a paginated list of the Projects that the user may view.
2. WHERE the request supplies a search term, status, owner, stage or sort parameter, THE Backend SHALL filter and sort the list accordingly.
3. WHEN an authenticated user requests `GET /api/v1/projects/{id}`, THE Backend SHALL return the Project with its ten Stage_Statuses in lifecycle order and its Action_Items.
4. WHEN an authorised user submits valid data to `POST /api/v1/projects`, THE Backend SHALL create the Project and return it with status 201.
5. WHEN an authorised user submits valid data to `PATCH /api/v1/projects/{id}`, THE Backend SHALL update only the supplied fields and return the Project.
6. WHEN an authorised user requests `DELETE /api/v1/projects/{id}`, THE Backend SHALL delete the Project.
7. WHEN an authorised user submits a valid status to `PATCH /api/v1/projects/{id}/stages/{stage}`, THE Backend SHALL update that Lifecycle_Stage status and return the Project.
8. IF a request contains invalid data, THEN THE Backend SHALL respond with status 422 and field-level error messages.
9. IF a request names a Project or stage that does not exist, THEN THE Backend SHALL respond with status 404.
10. IF a Project start date is later than its deadline, THEN THE Backend SHALL respond with status 422.
11. THE Backend SHALL validate all Project input in FormRequest classes and return output through API Resources.

### Requirement 8: Action Items API

**User Story:** As a user, I want to manage action items on a project, so that I can track the work to be done.

#### Acceptance Criteria

1. WHEN an authorised user submits valid data to `POST /api/v1/projects/{id}/tasks`, THE Backend SHALL create an Action_Item with text, owner, optional due date and priority, and return it with status 201.
2. WHEN an authorised user requests `GET /api/v1/projects/{id}/tasks`, THE Backend SHALL return the Action_Items of that Project.
3. WHEN an authorised user submits valid data to `PATCH /api/v1/tasks/{id}`, THE Backend SHALL update the supplied fields, including the completion state.
4. WHEN an Action_Item is marked complete, THE Backend SHALL record the completion timestamp in UTC.
5. WHEN an Action_Item is marked incomplete, THE Backend SHALL clear the completion timestamp.
6. WHEN an authorised user requests `DELETE /api/v1/tasks/{id}`, THE Backend SHALL delete the Action_Item.
7. IF an Action_Item owner is not an active user, THEN THE Backend SHALL respond with status 422.

### Requirement 9: Authorisation

**User Story:** As an administrator, I want server-side access control, so that users only see and change what their Role allows.

#### Acceptance Criteria

1. THE Backend SHALL authorise every `/api/v1` request through Laravel Policies and the `auth:web` middleware.
2. IF an unauthenticated request reaches an `/api/v1` endpoint, THEN THE Backend SHALL respond with status 401.
3. WHERE the Role is CEO or Admin, THE Backend SHALL allow creating, editing and deleting any Project.
4. WHILE the Role is Staff, THE Backend SHALL allow viewing only Projects where the user is the owner or a team member.
5. WHILE the Role is Staff, THE Backend SHALL allow editing and completing only Action_Items assigned to the user.
6. IF an authenticated user performs an action that the Policy denies, THEN THE Backend SHALL respond with status 403.
7. WHILE the Role is Staff, THE Backend SHALL NOT allow creating, deleting or changing the lifecycle of a Project.
8. THE Backend SHALL record create, update and delete events for Projects and Action_Items in the activity log with the acting user.

### Requirement 10: Projects page on live data

**User Story:** As a user, I want the Projects page to use the API, so that my changes persist.

#### Acceptance Criteria

1. THE Frontend SHALL load Projects through `frontend/src/api/` modules that call the Backend through `client.ts`.
2. WHILE Projects are loading, THE Frontend SHALL show skeleton placeholders.
3. IF the Projects request fails, THEN THE Frontend SHALL show an error message with a retry action.
4. IF the Projects list is empty, THEN THE Frontend SHALL show an empty state with a create action where the Role permits.
5. THE Frontend SHALL provide search, status filter and stage filter controls that query the Backend.
6. THE Frontend SHALL show the lifecycle progress and the Action_Item completion progress as two separate indicators for each Project.
7. WHEN the user creates, edits or deletes a Project, Stage_Status or Action_Item, THE Frontend SHALL persist the change through the Backend, refresh the affected data and show a toast.
8. WHEN the user requests a deletion, THE Frontend SHALL ask for confirmation before calling the Backend.
9. IF the Backend returns field errors, THEN THE Frontend SHALL show each message next to its field.
10. WHILE the Role is Staff, THE Frontend SHALL hide the controls for creating and deleting Projects and changing Stage_Statuses.
11. WHEN the user reloads the page, THE Frontend SHALL show the same Projects and Action_Items that were saved.
12. THE Frontend SHALL show the ten Lifecycle_Stages in the original order and the five Stage_Statuses.

### Requirement 11: Deadline intelligence

**User Story:** As a user, I want clear deadline information, so that I can see what is at risk.

#### Acceptance Criteria

1. THE Frontend SHALL show days remaining for each Project with a deadline in the future.
2. THE Frontend SHALL show days overdue for each unfinished Project with a deadline in the past.
3. THE Frontend SHALL show days overdue for each incomplete Action_Item with a due date in the past.
4. WHEN a Project deadline passes, THE Tracker SHALL NOT change the Project's Stage_Statuses or completion state.
5. THE Frontend SHALL communicate overdue and at-risk states with text or an icon in addition to colour.

### Requirement 12: Dashboard on live data

**User Story:** As a user, I want the Dashboard to show real project and task figures, so that I can trust its numbers.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/dashboard/summary`, THE Backend SHALL return counts of active, completed and overdue Projects, counts of pending and completed Action_Items, and Projects with upcoming deadlines, calculated from the database for the Projects the user may view.
2. WHEN an authenticated user requests `GET /api/v1/calendar` with a date range, THE Backend SHALL return Project start dates, Project deadlines and Action_Item due dates within the range for the Projects the user may view.
3. THE Dashboard SHALL display the welcome banner with a personalised greeting, the current date and the number of overdue items.
4. THE Dashboard SHALL display KPI cards for active Projects, overdue Projects, pending Action_Items and upcoming deadlines, each with an icon, a value and a link to the filtered Projects page.
5. THE Dashboard SHALL display a Project status distribution chart and a task completion chart built from the summary data.
6. THE Dashboard SHALL display the Lifecycle_Matrix with Projects as rows, the ten Lifecycle_Stages as columns, colour-coded indicators with a text label or icon, and a tooltip naming the stage and status.
7. THE Dashboard SHALL display the project calendar with month, week and agenda views and open the related Project when the user selects an event.
8. WHILE the summary is loading, THE Dashboard SHALL show skeleton placeholders.
9. IF there are no Projects, THEN THE Dashboard SHALL show zero values and an empty state instead of an error.
10. THE Dashboard SHALL NOT contain hardcoded totals for Project or Action_Item metrics.
11. THE Dashboard SHALL continue to show the existing announcements, invoices, subscriptions and attendance panels from demo data and label each as demo data.

### Requirement 13: Synthetic seed data

**User Story:** As a developer, I want deterministic synthetic data, so that I can demonstrate Tracker without real information.

#### Acceptance Criteria

1. THE Seeder SHALL create 1 CEO, 3 Admin and 26 Staff users with `example.com` email addresses and fictional names.
2. THE Seeder SHALL create 30 Projects with fictional clients, including the ten example project names from master prompt section 21.
3. THE Seeder SHALL create 300 Action_Items distributed across the Projects and assigned to seeded users.
4. THE Seeder SHALL give each seeded Project ten Stage_Statuses, and a Project's earlier stages SHALL be at least as advanced as its later stages.
5. THE Seeder SHALL produce a mix of completed, ongoing, upcoming, overdue and on-hold Projects, with dates relative to the current date.
6. THE Seeder SHALL give each Action_Item a due date that is not earlier than the start date of its Project, and a completion timestamp only when the item is complete.
7. WHEN the Seeder runs twice with the same seed, THE Seeder SHALL produce identical Projects, names and relationships.
8. THE Seeder SHALL NOT read or reuse any existing database record, `.env` value, log or real personal data.
9. WHILE the application environment is production, THE Seeder SHALL NOT run the demo data seeding.
10. THE Backend SHALL NOT expose a demo-data reset capability in this slice.

### Requirement 14: Restyled existing modules

**User Story:** As a user, I want all existing pages to match the new look, so that the product feels consistent.

#### Acceptance Criteria

1. THE Frontend SHALL render Leave, e-Attendance, Relations, Billing, Directories and Profile with the Design_System tokens in both Light and Dark Themes.
2. THE Frontend SHALL keep every non-payroll feature of those pages working as before this change.
3. WHILE the viewport width is below 768 pixels, THE Frontend SHALL render tables on those pages as stacked cards or horizontally scrollable regions without clipped content.
4. THE Frontend SHALL show the existing Assistant panel with the Design_System gradient header.

### Requirement 15: Feature preservation checklist

**User Story:** As a product owner, I want a checklist of original features, so that I can verify nothing was lost except Payroll.

#### Acceptance Criteria

1. THE Preservation_Checklist SHALL list each feature of the original Tracker by module, with its Tracker 2.0 status of Preserved, Improved or Removed.
2. THE Preservation_Checklist SHALL mark only Payroll features as Removed.
3. THE Preservation_Checklist SHALL cite the source file of each feature in the original code.

### Requirement 16: Environment and documentation

**User Story:** As a developer, I want accurate setup documentation, so that I can run Tracker 2.0 locally.

#### Acceptance Criteria

1. THE Backend SHALL provide a `.env.example` containing only empty or non-secret placeholder values.
2. THE repository SHALL include a README with the exact commands to install, migrate, seed and run the Frontend and Backend.
3. THE README SHALL state that the platform requires PHP 8.3 or later and was verified on PHP 8.4.
4. THE Tracker SHALL NOT commit `.env` files or database contents to the repository.

### Requirement 17: Quality gates

**User Story:** As a maintainer, I want automated checks, so that regressions are caught.

#### Acceptance Criteria

1. THE Backend SHALL include a feature test for each endpoint added in this slice, covering success, validation failure, unauthenticated and forbidden cases.
2. THE Backend SHALL include tests that Staff cannot view, edit or delete Projects and Action_Items they do not own or belong to.
3. THE Backend SHALL include a test that every Project has ten Stage_Statuses in the original lifecycle order.
4. THE Backend SHALL include a test that no registered route contains "payroll".
5. THE Backend SHALL include a test that the Seeder is deterministic and meets the counts in Requirement 13.
6. WHEN the checks run, THE Backend test suite, `npm run lint` and `npm run build` SHALL all pass without errors.
