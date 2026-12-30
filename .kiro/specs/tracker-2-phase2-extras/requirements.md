# Requirements Document

## Introduction

This spec adds the Phase 2 extras to Tracker 2.0: more ways to view Projects, a tabbed project detail page, action item details, Dashboard analytics and contact avatars. Everything here builds on modules that already run on the Laravel API (`tracker-2-foundation`, `tracker-2-leave`, `tracker-2-phase2-completion`). It cites master prompt sections 5, 7 and 8 (`Tracker_2.0_Master_Prompt.docx`).

Existing groundwork:
- `ProjectsPage.tsx` lists projects in one table and opens a detail view with action items. `ProjectController`, `ProjectStageController`, `TaskController`, `DashboardController::summary` and `CalendarController` exist, with `DashboardCache` caching the summary.
- `Contact` has no photo. `User` has `photo_path` served through the API. `spatie/laravel-activitylog` is installed.
- Projects have an owner and members, and an action item has text, owner, due date, priority, done and completion timestamp.

Out of scope:
- File attachments on projects and action items. They arrive with Directories (`tracker-2-phase4-directories`). The Files tab here shows a labelled placeholder until then.
- Finance data other than the Billing tab links for Managers.
- Translation and the shared table component (`tracker-2-phase5-platform`).

Assumptions taken without asking, to be confirmed at review:
- **Board view** groups projects by their "Now at" stage. Dragging a card between columns is not offered, because stage status is edited on the Stages tab.
- **Timeline view** draws one bar per project from start to deadline on a month scale. It is read-only.
- **Saved views** are per user and stored on the server. Sharing a view with others is not offered.
- **Comments** on action items are plain text, and only their author edits or deletes them. Managers may delete any comment.
- **Subtasks** are a checklist inside one action item. They have text and a done flag only.
- **Analytics** use data the viewer may already see. Managers see the whole company, Staff see projects they own or belong to.
- **Avatars** use initials on a colour derived from the name when there is no photo. Contact photos are JPEG, PNG or WebP up to 2 MB.

## Glossary

- **Tracker**: The Tracker 2.0 web application.
- **Projects_Page**: `ProjectsPage.tsx` and its sub-components.
- **Project_Detail**: The page at `/projects/:id`.
- **Project_View**: One of List, Board or Timeline.
- **Saved_View**: A named set of Project_View, filters, search and sort stored for one user.
- **Action_Item**: A row of `tasks`.
- **Action_Item_Drawer**: The slide-over showing one Action_Item in full.
- **Analytics_API**: The endpoints under `/api/v1/dashboard/analytics`.
- **Avatar**: The round image or initials badge shown for a user or contact.
- **Manager**: A user whose Role is CEO or Admin.

## Requirements

### Requirement 1: Project views

**User Story:** As a user, I want to see projects as a list, a board or a timeline, so that I can pick the view that fits the question.

#### Acceptance Criteria

1. THE Projects_Page SHALL offer the Project_Views List, Board and Timeline through a TabSwitcher, and SHALL keep the chosen view in the URL query (`?view=`).
2. WHEN no `view` query is present, THE Projects_Page SHALL use the view last chosen by the user, stored in local storage, and otherwise List.
3. THE List view SHALL keep every column and action of the current table.
4. THE Board view SHALL show one column per lifecycle stage plus a "Completed" column, each project card showing name, client, deadline indicator and owner Avatar, and each column showing its project count.
5. THE Timeline view SHALL show one bar per project from start date to deadline on a month scale, a marker for today, and the deadline indicator as text as well as colour.
6. WHEN a project has no deadline, THE Timeline view SHALL list it under "No deadline" and SHALL NOT draw a bar.
7. WHEN the user selects a card or bar, THE Projects_Page SHALL open Project_Detail for that project.
8. THE Board and Timeline views SHALL be operable by keyboard and SHALL expose each project to assistive technology as a labelled item.
9. WHILE a view loads or fails, THE Projects_Page SHALL show the existing skeleton and error states.

### Requirement 2: Project filters, search, sort and Saved_Views

**User Story:** As a user, I want to filter and sort projects and save the result, so that I can return to it quickly.

#### Acceptance Criteria

1. THE Projects API SHALL accept `search`, `status`, `stage`, `owner_id`, `client`, `deadline_from`, `deadline_to`, `sort` and `direction` on `GET /api/v1/projects`, and SHALL return 422 with field errors for an unknown `sort`, a malformed date or `deadline_from` after `deadline_to`.
2. THE `search` filter SHALL match project name and client case-insensitively and SHALL treat `%` and `_` as literal characters.
3. THE Projects_Page SHALL keep every active filter, the sort and the page in the URL query so that a reload or a shared link restores them.
4. WHEN the user saves the current filters, THE Tracker SHALL store a Saved_View with a name of 1 to 60 characters, unique per user ignoring case, through `POST /api/v1/project-views`.
5. THE Tracker SHALL allow a user to list, apply, rename and delete only their own Saved_Views, and SHALL return 403 for another user's Saved_View.
6. THE Tracker SHALL allow at most 20 Saved_Views per user and SHALL return 422 beyond that.
7. THE Saved_View SHALL store filter values only, never project data.

### Requirement 3: Project detail page and tabs

**User Story:** As a user, I want one page per project with tabs, so that I find stages, action items, people and history in one place.

#### Acceptance Criteria

1. THE Tracker SHALL provide a lazy route `/projects/:id` rendering Project_Detail, and the existing `?open=<id>` link SHALL redirect to it.
2. THE Project_Detail SHALL show a header with name, client, dates, deadline indicator, derived status and owner, and the tabs Overview, Stages, Action items, Team, Activity, Files and Billing, kept in the URL query (`?tab=`).
3. THE Overview tab SHALL show lifecycle progress, action item progress, the "Now at" stage, the next three due action items and the latest five Activity entries.
4. THE Stages tab SHALL list the ten stages in lifecycle order with status, deadline and notes, and SHALL allow editing exactly what the current stage dialog allows.
5. THE Action items tab SHALL list the project's Action_Items with filters for owner, status and priority, and SHALL open the Action_Item_Drawer on selection.
6. THE Team tab SHALL list the owner and members with Avatar, name, role and open action item count, and SHALL let the owner and Managers add or remove members who are active users.
7. THE Activity tab SHALL list entries from the activity log for the project, its stages and its action items, newest first, 25 per page, each with actor, action text, subject and UTC timestamp shown in Malaysia time.
8. THE Files tab SHALL show a labelled placeholder stating that files arrive with Directories, until `tracker-2-phase4-directories` is delivered.
9. THE Billing tab SHALL be visible to Managers only and SHALL list the project's invoices and saved costing scenarios with links to them. WHEN a Staff user requests the underlying data, THE Tracker SHALL return 403.
10. IF the project does not exist or the user may not view it, THEN THE Project_Detail SHALL show a not-found state and the API SHALL return 404.
11. THE Project_Detail SHALL be reachable from calendar events, notification links, search results and the command palette through the same URL.

### Requirement 4: Project activity log

**User Story:** As a user, I want to see who changed what on a project, so that changes can be traced.

#### Acceptance Criteria

1. WHEN a Project, ProjectStageStatus, Task or project membership is created, updated or deleted, THE Tracker SHALL record an activity entry with the causer, event, subject and the changed attribute names with old and new values.
2. THE activity entries SHALL NOT store money amounts from other modules, passwords, tokens or file contents.
3. THE `GET /api/v1/projects/{project}/activity` endpoint SHALL return entries newest first, paginated, through an API Resource, to users who may view the project.
4. THE activity text SHALL be built by the API from stored identifiers, so that a renamed user or deleted subject shows the current name or "Unavailable".

### Requirement 5: Action item details

**User Story:** As a user, I want to open an action item and see its description, subtasks, comments and history, so that the work is clear without leaving the project.

#### Acceptance Criteria

1. THE Action_Item_Drawer SHALL show title, description, project, owner, due date, priority, status (Open, Done, Overdue), completion timestamp, subtasks, comments and history.
2. THE Tracker SHALL add a `description` (nullable text, up to 5000 characters) to action items, editable by the owner, the project owner and Managers.
3. THE Tracker SHALL store subtasks in `task_subtasks` with `task_id`, `text` (1 to 200 characters), `done` and `position`, and SHALL allow at most 30 per Action_Item.
4. WHEN all subtasks are done, THE Tracker SHALL NOT complete the Action_Item automatically.
5. THE Tracker SHALL store comments in `task_comments` with `task_id`, `user_id`, `body` (1 to 2000 characters) and UTC timestamps, and SHALL return them oldest first.
6. IF a Staff user is neither the Action_Item owner nor a member of the project, THEN THE Tracker SHALL return 403 for reading or writing its subtasks and comments.
7. THE comment author SHALL edit or delete their own comment, and a Manager SHALL delete any comment. Any other request SHALL return 403.
8. WHEN a comment is added, THE Tracker SHALL notify the Action_Item owner and the project owner, except the author, once each, with identifiers only, using the existing notification presenter.
9. THE Action_Item_Drawer history SHALL read from the project activity log filtered to that Action_Item.
10. THE existing Staff rule SHALL hold: Staff complete only Action_Items assigned to them.
11. THE comment body SHALL be rendered as text and SHALL NOT be interpreted as HTML.

### Requirement 6: Dashboard analytics

**User Story:** As a user, I want trend charts on the Dashboard, so that I can see delivery progress over time.

#### Acceptance Criteria

1. THE Analytics_API SHALL provide `GET /api/v1/dashboard/analytics` accepting `range` (`30d`, `90d`, `12m`; default `90d`) and SHALL return 422 for any other value.
2. THE response SHALL contain these series, each computed from data the viewer may see: projects completed per month, action items completed per week, current projects per lifecycle stage (bottleneck view), open action items per owner (workload), and on-time rate (projects completed on or before the deadline divided by projects completed, as a percentage, or null when none completed).
3. THE Analytics_API SHALL count dates in the display timezone and SHALL return UTC instants ending in `Z` where instants are returned.
4. WHEN the viewer is Staff, THE Analytics_API SHALL include only projects the viewer owns or belongs to, and the workload series SHALL list only the viewer.
5. THE Analytics_API SHALL cache the result per user and range for 5 minutes through `DashboardCache`, and SHALL invalidate it when a project, stage or action item changes.
6. THE Dashboard SHALL render the series as accessible charts, each with a text summary and a data table alternative, a range switch and loading, empty and error states.
7. THE Dashboard SHALL keep every existing card, chart, matrix, announcement and calendar panel.
8. THE Dashboard SHALL show the analytics section below the existing charts and SHALL load it lazily.

### Requirement 7: Contact avatars

**User Story:** As a user, I want contacts to have a picture or initials, so that I can recognise them quickly.

#### Acceptance Criteria

1. THE Tracker SHALL add a nullable `photo_path` to `contacts`, never returned to the client, and SHALL return `photo_url` in `ContactResource`, null when there is no photo.
2. THE Tracker SHALL accept `POST /api/v1/contacts/{contact}/photo` with a JPEG, PNG or WebP of at most 2 MB, check the real MIME type from content, re-encode it to at most 512 by 512 pixels, store it on the private disk under a random name and delete the previous file.
3. THE Tracker SHALL serve the photo through `GET /api/v1/contacts/{contact}/photo` to signed-in users who may view the contact, with `X-Content-Type-Options: nosniff` and a private cache header.
4. THE Tracker SHALL allow managers and the person who added the contact to upload or remove its photo, and SHALL return 403 to anyone else.
5. IF the upload is not an allowed image, is too large or is corrupt, THEN THE Tracker SHALL return 422 with a field error and keep the existing photo.
6. WHEN a contact is deleted, THE Tracker SHALL delete its photo file.
7. THE Avatar component SHALL show the photo when present, otherwise up to two initials on a colour chosen deterministically from the name, with text contrast of at least 4.5 to 1, and SHALL expose the name as its accessible label.
8. THE Avatar SHALL be used in Relations (table, cards, slide-over), project owner and member lists, Board cards, assignee selectors, comments and the Staff roster, replacing any local initials code.
9. THE Avatar SHALL fall back to initials when the image fails to load.

### Requirement 8: Authorisation, performance and quality

**User Story:** As the owner of the system, I want the new features to follow the existing rules, so that nothing weakens access or speed.

#### Acceptance Criteria

1. THE Tracker SHALL put every new `api/v1` route behind authentication, and `UnauthenticatedRejectionPropertyTest` SHALL pass.
2. THE Tracker SHALL authorise every new endpoint through a Policy and SHALL add a feature test for each endpoint, including a Staff denial case.
3. THE Tracker SHALL eager load relations so that the project list, the Team tab and the Action items tab run a constant number of queries regardless of row count, checked by a test.
4. THE Tracker SHALL add database indexes for `tasks (project_id, done, due_date)`, `task_comments (task_id, created_at)` and `saved project views (user_id)`.
5. THE frontend SHALL keep `npm run lint` and `npm run build` free of errors and SHALL add component tests for the three views, the drawer and the Avatar.
6. THE frontend constants for statuses and priorities SHALL stay in sync with the backend enums.
7. THE Tracker SHALL update `docs/feature-preservation-checklist.md` and `docs/qa-checklist.md` for the new features.
