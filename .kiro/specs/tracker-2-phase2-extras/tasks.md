# Implementation Plan: Phase 2 Extras

## Overview

Implement the project views, project detail page, action item details, Dashboard analytics and contact avatars. Each task builds on the previous ones and ends wired into the UI. Backend is PHP/Laravel, frontend is TypeScript/React, matching the codebase. Tasks marked with `*` are optional tests that can be skipped for a faster pass.

## Tasks

- [x] 1. Schema and shared helpers
  - [x] 1.1 Create migrations for `tasks.description`, `task_subtasks`, `task_comments`, `project_views`, `contacts.photo_path` and the indexes of Requirement 8.4, using `->useCurrent()` for required timestamps
    - _Requirements: 3.x, 5.2, 5.3, 5.5, 2.4, 7.1, 8.4_
  - [x] 1.2 Create `Support/ImageStore` (MIME sniff, GD decode, resize to 512, strip metadata, private disk) with unit tests
    - _Requirements: 7.2, 7.5_
  - [x] 1.3* Write property test for upload validation
    - **Property 8: Upload validation is accept/reject symmetric**
    - **Validates: Requirements 7.2, 7.5**

- [x] 2. Projects API filters and Saved_Views
  - [x] 2.1 Add `ProjectIndexRequest` with filter and sort allow-list and literal-wildcard search to `ProjectController::index`
    - _Requirements: 2.1, 2.2_
  - [x] 2.2 Add `ProjectView` model, `ProjectViewController`, `ProjectViewPolicy`, FormRequests, Resource and routes
    - _Requirements: 2.4, 2.5, 2.6, 2.7_
  - [x] 2.3* Write property tests for filters and Saved_View ownership
    - **Property 1** and **Property 2**
    - **Validates: Requirements 2.1, 2.2, 2.4, 2.5, 2.6**

- [x] 3. Project activity and members
  - [x] 3.1 Add `LogsActivity` with attribute allow-lists to `Project`, `ProjectStageStatus` and `Task`, storing `project_id` in properties
    - _Requirements: 4.1, 4.2_
  - [x] 3.2 Add `ActivityPresenter` and `ProjectActivityController@index` with a Resource and route
    - _Requirements: 3.7, 4.3, 4.4_
  - [x] 3.3 Add `ProjectMemberController` (add and remove) with policy checks and activity entries
    - _Requirements: 3.6_
  - [x] 3.4* Write property test that activity stores only allow-listed attributes
    - **Property 7: Activity records no secrets**
    - **Validates: Requirements 4.1, 4.2**
  - [x] 3.5 Add feature tests for activity and members, including Staff and cross-project denial
    - _Requirements: 3.6, 3.10, 8.2_

- [x] 4. Action item details API
  - [x] 4.1 Add `description` to `StoreTaskRequest`, `UpdateTaskRequest` and `TaskResource`
    - _Requirements: 5.2_
  - [x] 4.2 Add `TaskSubtaskController`, `TaskCommentController`, FormRequests, Resources, policy abilities and routes
    - _Requirements: 5.3, 5.4, 5.5, 5.6, 5.7_
  - [x] 4.3 Add the `TaskCommentAdded` notification, the `task` case in `NotificationPresenter`, and de-duplicated dispatch after commit
    - _Requirements: 5.8_
  - [x] 4.4* Write property test for subtask and comment permissions
    - **Property 4: Subtask and comment permissions**
    - **Validates: Requirements 5.6, 5.7**
  - [x] 4.5 Add feature tests for the new endpoints and notification recipients
    - _Requirements: 5.8, 8.2_

- [x] 5. Analytics API
  - [x] 5.1 Implement `Support/DashboardAnalytics` and `DashboardAnalyticsController@show` with `range` validation
    - _Requirements: 6.1, 6.2, 6.3, 6.4_
  - [x] 5.2 Extend `DashboardCache` with analytics keys and invalidation
    - _Requirements: 6.5_
  - [x] 5.3* Write property test for analytics scope and arithmetic
    - **Property 5: Analytics scope and arithmetic**
    - **Validates: Requirements 6.2, 6.4**

- [x] 6. Contact photo API
  - [x] 6.1 Add `ContactPhotoController` (store, show, destroy), policy ability, `photo_url` in `ContactResource`, file cleanup on contact delete
    - _Requirements: 7.1, 7.2, 7.3, 7.4, 7.6_
  - [x] 6.2 Add feature tests including 422 cases, 403 for non-owners and photo replacement
    - _Requirements: 7.5, 8.2_

- [x] 7. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [x] 8. Frontend foundations
  - [x] 8.1 Create `components/Avatar.tsx` with palette, contrast unit test and image fallback
    - **Property 6: Avatar colour is deterministic and legible**
    - _Requirements: 7.7, 7.9_
  - [x] 8.2 Add `api/projectViews.ts`, `api/taskDetails.ts`, `api/analytics.ts` and matching hooks
    - _Requirements: 2.x, 5.x, 6.x_
  - [x] 8.3 Replace local initials code with `Avatar` in Relations, project owners, assignee selectors and the roster, and add photo upload and remove to the contact slide-over
    - _Requirements: 7.4, 7.8_

- [x] 9. Project views
  - [x] 9.1 Move the table into `ListView`, add `useProjectView` (URL plus local storage) and the view TabSwitcher
    - _Requirements: 1.1, 1.2, 1.3, 1.9_
  - [x] 9.2 Build `BoardView` with column grouping and keyboard access
    - _Requirements: 1.4, 1.7, 1.8_
  - [x] 9.3* Write property test for board grouping
    - **Property 3: Board grouping places each project in exactly one column**
    - **Validates: Requirements 1.4**
  - [x] 9.4 Build `TimelineView` with today marker, no-deadline list and text deadline indicators
    - _Requirements: 1.5, 1.6, 1.7, 1.8_
  - [x] 9.5 Add filter bar bound to the URL and `SavedViewsMenu`
    - _Requirements: 2.3, 2.4, 2.5_

- [x] 10. Project detail and action item drawer
  - [x] 10.1 Create `ProjectDetailPage`, the lazy route, the `?open=` redirect and the header with tabs in the URL
    - _Requirements: 3.1, 3.2, 3.10, 3.11_
  - [x] 10.2 Build Overview, Stages, Action items, Team, Activity, Files (placeholder) and Billing (Managers) tabs
    - _Requirements: 3.3 to 3.9_
  - [x] 10.3 Build `ActionItemDrawer` with description edit, subtasks, comments (text only) and history
    - _Requirements: 5.1, 5.9, 5.10, 5.11_
  - [x] 10.4 Component tests for tabs, drawer permissions and text-only comment rendering
    - _Requirements: 5.11, 8.5_

- [x] 11. Dashboard analytics UI
  - [x] 11.1 Build lazy `AnalyticsSection` with five charts, text summaries, data table alternatives, range switch and states
    - _Requirements: 6.6, 6.7, 6.8_
  - [x] 11.2 Component test for range switching and the accessible alternatives
    - _Requirements: 6.6, 8.5_

- [x] 12. Seed data, documentation and final checks
  - [x] 12.1 Extend `DemoSeeder` with synthetic subtasks, comments, completed projects over 12 months and contact photos left empty
    - _Requirements: 6.2, 8.x_
  - [x] 12.2 Update `docs/feature-preservation-checklist.md` and `docs/qa-checklist.md`
    - _Requirements: 8.7_
  - [x] 12.3 Run `UnauthenticatedRejectionPropertyTest`, the query count test, `php artisan test`, `npm run lint`, `npm run build` and the frontend tests
    - _Requirements: 8.1, 8.3, 8.5_

- [x] 13. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
