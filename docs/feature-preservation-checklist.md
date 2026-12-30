# Feature preservation checklist

This checklist compares the original Tracker (git commit `7969c43`, the Phase 0 React app and the `Tracker.html` prototype) with Tracker 2.0 after the foundation slice. It covers spec `tracker-2-foundation`, Requirement 15.

## How to read this

- **Source** is the file in the original code that implements the feature. Paths are relative to the repo root and refer to the original commit. Files under `frontend/src/` still exist at the same path unless noted.
- **Preserved**: the feature works as before. The page only receives the Tracker 2.0 design tokens (Requirement 14).
- **Improved**: the feature works as before and gained persistence, a new layout or new behaviour.
- **Removed**: the feature no longer exists. Only Payroll features are Removed (Requirement 15.2).
- Leave, e-Attendance, Relations and Announcements moved to the Laravel API and MySQL in the Phase 2 slice (December 2026).
- The Assistant answers from the user's own data since December 2026 (spec `tracker-2-phase4-ai`), in a labelled demo mode until a provider is configured. Directories moved to the API in December 2026 (spec `tracker-2-phase4-directories`) and the in-browser demo store is gone. Profile and reminders moved to the API in December 2026 (spec `tracker-2-phase2-completion`).

## Summary

| Module | Preserved | Improved | Removed |
| --- | --- | --- | --- |
| Authentication and shell | 0 | 8 | 0 |
| Dashboard | 3 | 8 | 0 |
| Projects | 4 | 14 | 0 |
| Leave | 3 | 6 | 0 |
| e-Attendance | 1 | 9 | 0 |
| Payroll | 0 | 0 | 8 |
| Relations | 1 | 5 | 0 |
| Billing | 0 | 9 | 0 |
| Directories | 0 | 9 | 0 |
| Profile | 0 | 9 | 0 |
| Assistant | 0 | 3 | 0 |

## Authentication and shell

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Email and password sign-in with Laravel Sanctum session cookie | `frontend/src/pages/LoginPage.tsx`, `frontend/src/auth/AuthContext.tsx`, `frontend/src/api/auth.ts` | Improved | Split layout, show or hide password, remember me, per-field errors, demo sign-in buttons in the local environment only |
| Branded gradient panel and Pepper Labs Sdn Bhd name on login | `frontend/src/pages/LoginPage.tsx` | Improved | Adds the tagline and the compact brand header on narrow screens |
| No public sign-up | `frontend/src/pages/LoginPage.tsx` | Improved | Still no registration. A test guards this |
| Sign-out | `frontend/src/layout/AppShell.tsx`, `frontend/src/auth/AuthContext.tsx` | Improved | Moved into the profile menu in the top bar |
| Left navigation with active-link indicator | `frontend/src/layout/AppShell.tsx`, `frontend/src/config/navigation.ts` | Improved | Grouped (Workspace, People, Finance, Resources), icons, collapsible, keyboard operable |
| Billing hidden from Staff | `frontend/src/config/navigation.ts` | Improved | Whole Finance group hidden for Staff. The server also enforces access |
| Top bar with page title, profile link, name and role | `frontend/src/layout/AppShell.tsx` | Improved | Adds breadcrumbs, theme switcher and profile menu |
| Mobile layout | `frontend/src/layout/AppShell.tsx` (hidden sidebar below `md`) | Improved | Drawer plus bottom navigation bar below 768 px |

## Dashboard

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Welcome banner with first name | `frontend/src/pages/DashboardPage.tsx` | Improved | Adds the current date and overdue count |
| Pipeline summary (project count, overdue, due in 7 days) | `frontend/src/pages/DashboardPage.tsx` | Improved | KPI cards calculated by `GET /api/v1/dashboard/summary`, each linking to the filtered Projects page |
| Stat cards: Projects, In progress, On hold | `frontend/src/pages/DashboardPage.tsx` | Improved | Replaced by active, overdue, pending action items and upcoming deadlines from the database |
| Outstanding billing stat | `frontend/src/pages/DashboardPage.tsx`, `Tracker.html` | Preserved | Still from demo invoice data, labelled as demo data |
| Announcements: post, pending approval, approve, reject | `frontend/src/pages/DashboardPage.tsx` | Improved | Stored in MySQL (`/api/v1/announcements`). Adds pinning, search, status filter, scheduled publish date and paging. Approval is enforced server-side by `AnnouncementPolicy` |
| Project calendar: month grid, project filter, previous, next, today | `frontend/src/features/dashboard/CalendarPanel.tsx` | Improved | Adds week and agenda views, reads `GET /api/v1/calendar` |
| Calendar events: start dates, deadlines, action item due dates, legend | `frontend/src/features/dashboard/CalendarPanel.tsx` | Improved | Selecting an event opens the related project |
| Upcoming deadlines list and Edit dates | `frontend/src/features/dashboard/CalendarPanel.tsx` | Preserved | Edits now persist through the API |
| Project lifecycle matrix (projects by ten stages, colour and tooltip) | `frontend/src/pages/DashboardPage.tsx` | Improved | Adds a text label or icon beside colour. Reads live data |
| Stage summary bars across all projects | `frontend/src/pages/DashboardPage.tsx` | Preserved | Same bars, now from live project data |
| Analytics: projects completed per month, action items per week, projects per stage, open items per owner, on-time rate | `frontend/src/features/dashboard/AnalyticsSection.tsx` | Improved | New (spec `tracker-2-phase2-extras`, Requirement 6). Lazy loaded below the existing charts, with a range switch, a text summary and a data table for each chart. Every existing card, chart, matrix, announcement and calendar panel is kept |

## Projects

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Project list: name, client, start, deadline, time left, current stage, status | `frontend/src/pages/ProjectsPage.tsx` | Improved | Stored in MySQL, paginated, loading, error and empty states |
| Create and edit project with name, client, dates, status per stage | `frontend/src/features/projects/ProjectDialog.tsx` | Improved | Server-side validation with field errors. Deadline before start returns 422 |
| Delete project | `frontend/src/pages/ProjectsPage.tsx` | Improved | New in the Projects UI with confirmation, transactional delete of stages and action items |
| Ten fixed lifecycle stages in original order | `frontend/src/config/lifecycle.ts`, `Tracker.html` | Preserved | Backend enum in `App\Enums` matches names and order |
| Five stage statuses (Complete, In progress, On hold, Not started, Not set) | `frontend/src/config/lifecycle.ts`, `Tracker.html` | Preserved | Backend enum matches |
| Derived project completion (all stages Complete) | `frontend/src/features/projects/deadline.ts` | Preserved | Status stays derived, not stored |
| "Now at" stage rule | `frontend/src/features/projects/deadline.ts` | Preserved | Unchanged |
| Deadline indicator: days left, due today, days overdue, completed, no deadline | `frontend/src/features/projects/deadline.ts` | Improved | Adds text or icon in addition to colour for overdue and at-risk |
| Open a project to see its action items with done count and progress bar | `frontend/src/pages/ProjectDetailPage.tsx` | Improved | Separate lifecycle progress and action item progress |
| Add, edit, delete action item (text, owner, due date, done) | `frontend/src/features/projects/detail/ActionItemsTab.tsx` | Improved | Persisted. Adds priority, completion timestamp, owner must be an active user |
| Tick action item done | `frontend/src/features/projects/detail/ActionItemsTab.tsx` | Improved | Persisted. Staff can only complete items assigned to them |
| Action item status tags (Done, Overdue, Open) | `frontend/src/features/projects/detail/ActionItemsTab.tsx` | Improved | Shows days overdue |
| Calendar shortcut from a project, and project open from the calendar | `frontend/src/pages/ProjectsPage.tsx`, `frontend/src/pages/CalendarPage.tsx` | Improved | The shortcut opens the Calendar page filtered to that project |
| Board and Timeline views next to the card list | `frontend/src/features/projects/views/` | Improved | New (`tracker-2-phase2-extras`, Requirement 1). The card list is kept as the List view with the same content and actions. The view lives in `?view=` and is remembered in local storage |
| Filter bar bound to the URL and saved views | `frontend/src/features/projects/ProjectFilterBar.tsx`, `SavedViewsMenu.tsx` | Improved | New (Requirement 2). Filters by search, status, stage, owner, client and deadline range. Saved views belong to the user (`/api/v1/project-views`) |
| Project detail page with Overview, Stages, Action items, Team, Activity, Files and Billing tabs | `frontend/src/pages/ProjectDetailPage.tsx` | Improved | New (Requirement 3). Route `/projects/:id`, tab in `?tab=`. Old `/projects?open=<id>` links redirect to it. Billing is shown to Managers only. A hidden project returns 404 |
| Action item drawer: description, subtasks, comments, history | `frontend/src/features/projects/detail/ActionItemDrawer.tsx` | Improved | New (Requirement 5). Comments are plain text. Staff still complete only items assigned to them |
| Project activity log and team members | `frontend/src/features/projects/detail/ActivityTab.tsx`, `TeamTab.tsx` | Improved | New (Requirements 3.6, 3.7, 4). Activity stores only allow-listed attributes, never secrets |

New in this slice, not part of the original: search, status and stage filters, sorting, and role-based visibility of projects.

## Leave

Served by `/api/v1/leaves` (`LeaveRequestController`, `LeaveRequestPolicy`).

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Apply for leave | `frontend/src/pages/LeavePage.tsx` | Improved | Persisted. Managers can apply on behalf of an employee |
| Leave types: Annual, Medical, Unpaid, Replacement | `frontend/src/lib/constants.ts` | Preserved | Backend enum `App\Enums\LeaveType` matches |
| From and to dates with end-before-start check | `frontend/src/pages/LeavePage.tsx` | Improved | Validated server-side. Working days exclude weekends; overlaps with your own open leave are refused |
| Period Full day, AM or PM, with single-day rule for AM and PM | `frontend/src/pages/LeavePage.tsx` | Preserved | Rule now enforced server-side. AM and PM count as half a day |
| Reason and optional attachment | `frontend/src/pages/LeavePage.tsx` | Improved | Attachments are real uploads on the private disk, downloaded only by the applicant and Managers. Reasons are never written to the audit log or shown on the shared roster |
| Optional relief person | `frontend/src/pages/LeavePage.tsx` | Improved | Chosen from active users instead of a fixed list |
| Edit and delete own applications | `frontend/src/pages/LeavePage.tsx` | Improved | Edit while Pending. Delete is replaced by Cancel so the approval history is kept |
| Managers see all applications, Staff see their own | `frontend/src/pages/LeavePage.tsx` | Improved | Enforced by the API, not just the UI. Status and type filters, paging |
| Daily leave roster with day navigation and Today | `frontend/src/pages/LeavePage.tsx` | Preserved | Shows approved leave to everyone; managers also see pending requests |

New in this slice: approval workflow (approve, reject with reason, ask for clarification, cancel), approval history, no self-approval, entitlement balances per type, overlap warnings for managers, and approved leave on the dashboard calendar.

## e-Attendance

Served by `/api/v1/attendance` (`AttendanceController`, `App\Support\LocationVerifier`).

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Clock in with working place WFO, WFH or OnSite | `frontend/src/pages/AttendancePage.tsx` | Improved | Persisted with the server timestamp, not the browser clock. Office and client sites can be picked |
| Google Maps link required for OnSite, validated | `frontend/src/pages/AttendancePage.tsx`, `frontend/src/lib/constants.ts` | Improved | Same rule, now also validated server-side |
| Browser geolocation with demo fallback | `frontend/src/pages/AttendancePage.tsx` | Improved | No fake fallback coordinates. A refused or failed reading is recorded as Location unavailable for review. GPS accuracy is captured |
| Clock out | `frontend/src/pages/AttendancePage.tsx` | Improved | Persisted, server timestamp |
| Prevent a second clock in while active | `frontend/src/pages/AttendancePage.tsx` | Improved | Enforced server-side inside a locked transaction |
| Status, working place and hours today cards | `frontend/src/pages/AttendancePage.tsx` | Improved | Adds a team attendance rate for managers |
| Attendance history with place, location link, in, out, duration | `frontend/src/pages/AttendancePage.tsx` | Improved | Date range and verification filters, paging, CSV export. Times shown in Malaysia time |
| Active session tag and live duration | `frontend/src/pages/AttendancePage.tsx` | Preserved | |
| Location panel with map preview and Open in Google Maps | `frontend/src/pages/AttendancePage.tsx` | Improved | Adds coordinates, accuracy and distance from the site. The map is still an illustration |
| Managers see all records, Staff see their own | `frontend/src/pages/AttendancePage.tsx` | Improved | Enforced by the API |

New in this slice: Haversine geofence check against configured sites (default 200 m) with the statuses Verified, Outside configured area, Low GPS accuracy, Location unavailable and Manual review required; manager review with a note. Flags prompt human review and are not treated as misconduct.

## Payroll

Payroll is the only module removed. See Requirement 1.

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Payroll page and navigation entry | `frontend/src/pages/PayrollPage.tsx`, `frontend/src/config/navigation.ts`, `Tracker.html` (`payroll()`) | Removed | The `/payroll` URL redirects to the Dashboard |
| Monthly payslip list with year, month and employee filters | `frontend/src/pages/PayrollPage.tsx`, `Tracker.html` | Removed | |
| Basic pay and allowance demo figures | `frontend/src/pages/PayrollPage.tsx`, `Tracker.html` | Removed | |
| Payslip view with earnings and deductions | `frontend/src/pages/PayrollPage.tsx`, `Tracker.html` (`psl()`) | Removed | |
| Print or save payslip as PDF | `frontend/src/pages/PayrollPage.tsx`, `Tracker.html` | Removed | |
| Total net pay for the selection | `frontend/src/pages/PayrollPage.tsx`, `Tracker.html` | Removed | |
| EPF rate constant | `frontend/src/lib/constants.ts` (`EPF_RATE`) | Removed | |
| SOCSO and EIS amount constant | `frontend/src/lib/constants.ts` (`SOCSO_EIS_SEN`) | Removed | |

## Relations

Served by `/api/v1/contacts` (`ContactController`, `ContactPolicy`).

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Contact groups Staff, Partner, Client with group switch | `frontend/src/pages/RelationsPage.tsx`, `frontend/src/lib/constants.ts` | Preserved | |
| Add contact | `frontend/src/pages/RelationsPage.tsx` | Improved | Persisted, validated server-side |
| Contact fields: name, designation, contact number, organisation, email | `frontend/src/pages/RelationsPage.tsx` | Improved | Adds department, website, address, tags, notes, relationship manager, linked projects and last interaction |
| Edit contact | `frontend/src/pages/RelationsPage.tsx` | Improved | Persisted |
| Delete contact with confirmation | `frontend/src/pages/RelationsPage.tsx` | Improved | Limited to managers and the person who added the contact. Archive and restore added |

| Contact photo or initials avatar | `frontend/src/components/Avatar.tsx`, `frontend/src/pages/RelationsPage.tsx` | Improved | New (Requirement 7). Upload, replace and remove a JPEG, PNG or WebP of up to 2 MB, re-encoded server side. A broken image falls back to initials. The Avatar is also used for project owners, team members and the leave roster |
New in this slice: debounced search, table and card views, detail slide-over with copy email, copy phone and email actions, archived filter and CSV export.

## Billing

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Outstanding billing and monthly subscription cost cards | `frontend/src/pages/BillingPage.tsx` | Improved | Overview tab from `GET /api/v1/finance/overview`: invoiced, collected, outstanding, overdue, expenses, net cash flow, monthly chart, revenue by project, expenses by category. Subscription cost stays on demo data |
| Invoices: add, edit, delete with project, amount, status, file | `frontend/src/pages/BillingPage.tsx`, `frontend/src/pages/InvoicePage.tsx`, `InvoiceController` | Improved | Stored on the server with line items, tax, discount, terms, notes, payments and balance; printable. Only drafts are deleted, issued invoices are cancelled. The old file-name field is replaced by real attachments: files are uploaded to `Finance/Invoices/{number}` in Directories from the invoice page, Managers only, and kept when the invoice is cancelled |
| Invoice statuses Pending, Paid, Overdue and unique invoice number | `app/Enums/InvoiceStatus.php`, `frontend/src/lib/constants.ts` | Improved | Draft, Sent, Partially paid, Paid, Cancelled, with Overdue derived from the due date. Numbers INV-00001 are assigned by the server |
| Subscriptions: add, edit, delete with vendor, amount, cycle, next billing, status | `frontend/src/features/billing/SubscriptionsTab.tsx`, `SubscriptionController` | Improved | Stored on the server in their own currency with the MYR value at the BNM (or labelled demo) rate; owner, department, project, reminder; renewals post a Software expense; cancelled rather than deleted once renewed |
| Monthly cost normalisation for Monthly, Quarterly, Yearly cycles | `app/Models/Subscription.php` | Improved | Computed on the server in MYR; yearly cost, upcoming renewals and spend by vendor and department |
| Transactions: add, edit, delete, sorted by date, Income and Expense sign | `frontend/src/pages/BillingPage.tsx`, `TransactionController` | Improved | Stored on the server with category, vendor or client, reference, payment method, project, invoice link and reconciliation; filters and CSV export. Invoice payments add their transaction automatically |
| Costing calculator (man-days, rate, other costs) | `frontend/src/features/billing/CostingTab.tsx`, `app/Support/Costing.php` | Improved | Cost lines by section, contingency, target margin, break-even, gross profit and margin; scenarios saved to projects; OpenDOSM inflation as a labelled reference |
| Amounts held in sen | `app/Support/InvoiceTotals.php`, `frontend/src/features/billing/money.ts` | Improved | Whole sen on the server too; ringgit input is parsed without floating point |
| Billing limited to CEO and Admin | `frontend/src/config/navigation.ts`, `app/Policies/FinancePolicy.php` | Improved | Enforced by the server as well |

## Directories

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Folder tree navigation with breadcrumbs and Up | `frontend/src/pages/DirectoriesPage.tsx`, `frontend/src/features/directories/FolderTree.tsx`, `path.ts` | Improved | Folders on the server, selected folder in `?folder=`, side tree, only folders the user may view |
| New folder with case-insensitive unique name | `frontend/src/pages/DirectoriesPage.tsx`, `FolderController` | Improved | Checked by the server too; needs Edit on the parent |
| Rename folder | `frontend/src/pages/DirectoriesPage.tsx`, `FolderController` | Improved | Needs Manage. Folders can also be moved |
| Delete folder with confirmation, stronger wording when not empty | `frontend/src/pages/DirectoriesPage.tsx` | Improved | The confirmation names how many folders and files go with it; everything goes to a 30-day Trash |
| Upload file with description | `frontend/src/features/directories/UploadZone.tsx`, `DocumentStore` | Improved | Many files at once, by picker or drag and drop, with per-file progress, Retry and new-version on a name clash. Type, real content, size and a scanner hook are checked on the server; files live on the private disk |
| View file (image, PDF, text preview) | `frontend/src/features/directories/FileViewer.tsx`, `DocumentFileController` | Improved | Served from the API after a permission check, text as text only, PDF sandboxed; Next and Previous with the arrow keys |
| Edit file name and description | `frontend/src/features/directories/EditDocumentDialog.tsx` | Improved | Adds tags with suggestions and a project link; versions with restore |
| Delete file with confirmation | `frontend/src/pages/DirectoriesPage.tsx` | Improved | Goes to the Trash, restorable by Managers for 30 days |
| Folder and file counts per folder | `frontend/src/features/directories/DocumentList.tsx` | Improved | Counts only what the user may see. List and grid layouts, sorting by name, type, size and date |

## Profile

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Profile header with photo or initial, name, role, email | `frontend/src/pages/ProfilePage.tsx` | Improved | Reads the signed-in user from `GET /api/me` |
| Change and remove photo (image under 2 MB) | `frontend/src/pages/ProfilePage.tsx`, `ProfileController` | Improved | JPG, PNG or WebP on the private disk, served through `/api/v1/users/{id}/photo` |
| Edit profile and edit single fields (name, phone, email) | `frontend/src/pages/ProfilePage.tsx`, `frontend/src/pages/SettingsPage.tsx` | Improved | Saved through `PATCH /api/v1/profile`; an email change needs the current password |
| Notification settings and remind-me lead time | `frontend/src/features/profile/NotificationPreferences.tsx` | Improved | Saved to the account: In-app and Email channels, one switch per category, lead time |
| Inbox of reminders and overdue invoice alerts | `frontend/src/pages/ProfilePage.tsx` | Improved | Five newest notifications from the API; demo overdue invoices for Managers only, labelled Demo |
| Set, edit, delete reminders | `frontend/src/pages/ProfilePage.tsx`, `ReminderController` | Improved | Stored on the server and delivered by the scheduler, in the app and by email to the simulated outbox |
| Send reminder through Gmail and Compose Gmail | `frontend/src/pages/ProfilePage.tsx`, `Tracker.html` (`gm()`) | Improved | Send via Gmail addresses the real recipient and no longer marks the reminder sent. With Gmail connected in Settings it sends from Tracker through the user's own Gmail (tracker-2-phase4-integrations); otherwise it keeps opening the browser compose window |
| Theme switch on the Profile page | `frontend/src/pages/ProfilePage.tsx` | Improved | Saved to the account, so it follows the user to every device |
| Log out and signed-in email | `frontend/src/pages/ProfilePage.tsx` | Preserved | Also on the Settings page, Security tab |

## Assistant

| Feature | Source | Status | Tracker 2.0 notes |
| --- | --- | --- | --- |
| Floating Assistant button and panel | `frontend/src/components/Assistant.tsx` | Improved | Same button and panel, with new chat, history and delete. Hidden when a Manager turns AI off |
| Ask a question and see the conversation | `frontend/src/components/Assistant.tsx`, `AssistantLoop` | Improved | Real replies from read-only tools over the user's projects, action items, leave, calendar and documents, with sources. Suggested changes are cards the user confirms. Labelled Demo output or AI generated |
| Welcome message | `frontend/src/components/Assistant.tsx` | Preserved | Text now says what the Assistant can do |
