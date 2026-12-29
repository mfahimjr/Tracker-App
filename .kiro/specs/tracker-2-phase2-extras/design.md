# Design Document

## Overview

This design adds project views, a tabbed project detail page, action item details, Dashboard analytics and contact avatars. It extends existing controllers and keeps the architecture: thin controllers, FormRequests, API Resources, Policies, `App\Support` helpers, TanStack Query hooks per module.

## Architecture

```mermaid
flowchart LR
    subgraph Frontend
        PP[ProjectsPage] --> Views[features/projects/views: ListView, BoardView, TimelineView]
        PD[ProjectDetailPage] --> Tabs[features/projects/detail tabs]
        Tabs --> Drawer[ActionItemDrawer]
        DP[DashboardPage] --> An[features/dashboard/AnalyticsSection]
        Av[components/Avatar]
    end
    Views & Tabs & Drawer & An --> Api[api/projects.ts, tasks.ts, dashboard.ts, contacts.ts]
    Api --> Routes[routes/api.php]
    Routes --> PC[ProjectController] & PAC[ProjectActivityController] & PVC[ProjectViewController] & TSC[TaskSubtaskController] & TCC[TaskCommentController] & DAC[DashboardAnalyticsController] & CPC[ContactPhotoController]
    DAC --> Ana[Support/DashboardAnalytics]
    PAC --> Act[Support/ActivityPresenter]
    CPC --> Img[Support/ImageStore]
```

## Components and Interfaces

### Backend

- `ProjectController::index` gains a `ProjectIndexRequest` (filters and sort allow-list). Search escapes `%`, `_` and `\` before `LIKE`.
- `ProjectViewController` and `ProjectViewPolicy`: `GET/POST /project-views`, `PATCH/DELETE /project-views/{view}`. Table `project_views(id, user_id, name, filters json, timestamps)` with a unique index on `(user_id, name_lower)` through a generated or stored lowercase column.
- `ProjectActivityController@index`: `GET /projects/{project}/activity`. Uses `Activity` rows whose `log_name` is `project.{id}`. Spatie activitylog v5 has no hook to add `project_id` to the stored properties, so the three models override `getLogNameToUse()` (through the `LogsProjectActivity` concern) and one indexed query serves the whole project. Attribute changes live in the `attribute_changes` column in v5; `properties` holds only `user_id` for membership events. `ActivityPresenter` builds text from identifiers.
- Activity logging uses `LogsActivity` on `Project`, `ProjectStageStatus` and `Task` with `logOnlyDirty`, an explicit attribute allow-list (`LOGGED_ATTRIBUTES`) and the `project.{id}` log name. Stage status rows log updates only, so creating a project does not write ten entries. Membership changes log through the controller.
- `ProjectMemberController`: `POST /projects/{project}/members`, `DELETE /projects/{project}/members/{user}`.
- `TaskSubtaskController` and `TaskCommentController` under `/tasks/{task}/subtasks` and `/tasks/{task}/comments`, authorised by `TaskPolicy` (new abilities `viewDetails`, `comment`, `manageSubtasks`) and `TaskCommentPolicy`.
- The comment notification reuses `TrackerNotification` (database, type `task_comment`, category Action items) and stores `task_id`, `comment_id` only. `NotificationPresenter` gets a `task_comment` case with permission checks. The notification is sent with `notifyNow` after the transaction commits, under the `task_comment:{comment id}` idempotency key, which the unique index enforces per recipient.
- `DashboardAnalyticsController@show` uses `Support/DashboardAnalytics`, which takes the viewer and range and returns plain arrays. Rows are read for the viewer's visible projects and bucketed in PHP in the display timezone, which keeps SQLite and MySQL results identical. A project counts as completed on the day its last stage row changed, because no completion date is stored. A completed project without a deadline is not counted as on time. `DashboardCache` gets `analyticsKey($user, $range)` and the existing observer flush also clears analytics keys.
- `ContactPhotoController` (`store`, `show`, `destroy`) and `Support/ImageStore`, which validates real MIME with `finfo`, decodes with GD, re-encodes to WebP or the original type at a maximum edge of 512 px, strips metadata and writes to the `local` (private) disk. This helper is reusable for the profile photo.
- Migrations: `add_description_to_tasks`, `create_task_subtasks_table`, `create_task_comments_table`, `create_project_views_table`, `add_photo_path_to_contacts`, and the indexes of Requirement 8.4. Timestamps use `->useCurrent()`.

### Frontend

- `components/Avatar.tsx`: props `name`, `photoUrl`, `size`. Colour from a hash of the name over a fixed palette whose pairs are checked for 4.5 to 1 contrast in a unit test. Image `onError` falls back to initials.
- `features/projects/views/`: `ListView` (the existing table, moved), `BoardView`, `TimelineView`, `useProjectView` (URL plus local storage), `SavedViewsMenu`.
- `pages/ProjectDetailPage.tsx` with `features/projects/detail/{Overview,Stages,ActionItems,Team,Activity,Files,Billing}Tab.tsx`, using `useTabParam`. `App.tsx` gets a lazy route, and `?open=` redirects through a small `ProjectOpenRedirect`.
- `features/projects/ActionItemDrawer.tsx`, with `SubtaskList` and `CommentThread`. Comments render as text nodes.
- `features/dashboard/AnalyticsSection.tsx` with five `ChartCard`s (recharts, as existing), each with a visually hidden data table. It is code split with `React.lazy`.
- `api/` gains `projectViews.ts`, `taskDetails.ts` and `analytics.ts`. Hooks follow `useProjects.ts`.

## Data Models

| Table | Columns |
| --- | --- |
| `project_views` | id, user_id, name, filters (json), timestamps |
| `task_subtasks` | id, task_id, text, done, position, timestamps |
| `task_comments` | id, task_id, user_id, body, timestamps |
| `tasks` | adds `description` text null |
| `contacts` | adds `photo_path` string null |

Analytics response shape:

```json
{ "data": { "range": "90d",
  "projects_completed": [{ "month": "2026-11", "count": 3 }],
  "tasks_completed": [{ "week_start": "2026-12-07", "count": 12 }],
  "stage_bottlenecks": [{ "stage": "Quotation", "count": 4 }],
  "workload": [{ "user_id": 1, "name": "A", "open": 6, "overdue": 1 }],
  "on_time_rate": 83.3 } }
```

## Correctness Properties

### Property 1: Project filters return exactly the matching, visible projects
For any set of projects and any filter combination, the list equals the visible projects satisfying every filter. **Validates: 2.1, 2.2**

### Property 2: Saved view ownership and limits
For any two users, a view is readable and writable only by its owner, names are unique per user ignoring case, and no user exceeds 20. **Validates: 2.4, 2.5, 2.6**

### Property 3: Board grouping places each project in exactly one column
For any project set, every project appears in exactly one column, determined by the "Now at" rule, and the column counts sum to the project count. **Validates: 1.4**

### Property 4: Subtask and comment permissions
For any user and action item, read and write succeed exactly when the user is a Manager, the item owner, or a project member, and comment edit and delete follow the author or Manager rule. **Validates: 5.6, 5.7**

### Property 5: Analytics scope and arithmetic
For any data and viewer, each series counts only visible records, the on-time rate equals on-time completions divided by completions, and Staff see no other users' workload. **Validates: 6.2, 6.4**

### Property 6: Avatar colour is deterministic and legible
For any name, the same colour pair is chosen each time and its contrast ratio is at least 4.5 to 1. **Validates: 7.7**

### Property 7: Activity records no secrets
For any change to a logged model, the stored properties contain only allow-listed attribute names. **Validates: 4.1, 4.2**

### Property 8: Upload validation is accept/reject symmetric
For any file, the contact photo upload succeeds exactly when the content is JPEG, PNG or WebP, decodes, and is at most 2 MB. **Validates: 7.2, 7.5**

## Error Handling

- Validation failures return 422 with `{ field: [msg] }`. Policy failures return 403. Missing or unviewable projects return 404, so existence is not leaked.
- A failed image decode returns 422 and leaves the old photo in place. The new file is written before the old one is deleted.
- Analytics query failure shows the chart card error state with retry, and does not affect other Dashboard panels.
- Comment and subtask writes run in transactions with the notification dispatched after commit.

## Testing Strategy

- PHPUnit feature tests for every endpoint, with a Staff denial case. Property style tests for Properties 1, 2, 4, 5, 7 and 8 using generated data from factories with a fixed seed.
- A query count test for the list and Team endpoints (Requirement 8.3).
- Vitest and Testing Library for BoardView grouping (Property 3), TimelineView, ActionItemDrawer, Avatar (Property 6), URL state of the views.
- Manual QA items added to `docs/qa-checklist.md`: keyboard use of Board and Timeline, screen reader labels on charts, broken image fallback.
