# Requirements Document

## Introduction

Tracker UI Refresh is a frontend-only layout change to the existing React 19, TypeScript and Tailwind 4 app in `frontend/`. It makes four changes: the sidebar toggle moves to the top, the dashboard puts the summary cards and announcements first, and the Billing and Leave pages switch from stacked cards to a tab switcher like the one on the Relations page. A shared tab switcher component is built so Relations, Billing and Leave look and behave identically.

The scope is limited to layout. No backend, API, data model, demo store or module behaviour changes. Later specs for Leave, e-Attendance, Relations, Finance, AI and Integrations (each with dummy data) are out of scope here.

Files in scope: `frontend/src/layout/Sidebar.tsx`, `frontend/src/pages/DashboardPage.tsx`, `frontend/src/pages/BillingPage.tsx`, `frontend/src/pages/LeavePage.tsx`, `frontend/src/pages/RelationsPage.tsx`, and a new shared tab switcher component placed following the existing component file convention (`frontend/src/components/`).

## Glossary

- **Tracker_App**: The React single-page application in `frontend/`.
- **Sidebar**: The primary navigation panel in `Sidebar.tsx`, shown at 768px viewport width and above.
- **Sidebar_Toggle**: The button that collapses or expands the Sidebar, with `aria-expanded` and an `aria-label` of "Collapse sidebar" or "Expand sidebar".
- **Brand_Mark**: The square "T" logo in the Sidebar header.
- **Brand_Title**: The text "Tracker" shown beside the Brand_Mark when the Sidebar is expanded.
- **Sidebar_Header**: The top area of the Sidebar containing the Brand_Mark, the Brand_Title and the Sidebar_Toggle.
- **Collapsed_State**: The Sidebar state persisted by `useSidebarCollapsed.ts`, with widths of 256px (expanded) and 72px (collapsed).
- **Mobile_Drawer**: The navigation drawer used below 768px viewport width.
- **Dashboard_Page**: The page in `DashboardPage.tsx`.
- **Welcome_Card**: The gradient greeting banner at the top of the Dashboard_Page.
- **Summary_Cards**: The three Dashboard_Page cards titled Invoices, Subscriptions and Attendance.
- **Announcements_Card**: The Dashboard_Page card titled Announcements, with its post, approve and reject actions.
- **Dashboard_Lower_Sections**: The KPI cards, the two charts, the Upcoming deadlines card, the calendar card and the Project lifecycle matrix card.
- **Tab_Switcher**: The new shared component that renders a row of tab buttons, where the selected tab uses the primary button variant.
- **Tab_Row**: The single horizontal row on a page that holds the Tab_Switcher on the left and the page action button on the right.
- **Billing_Page**: The page in `BillingPage.tsx`.
- **Billing_Stats**: The two Stat tiles on the Billing_Page: Outstanding billing and Active subscriptions / month.
- **Leave_Page**: The page in `LeavePage.tsx`.
- **Relations_Page**: The page in `RelationsPage.tsx`.
- **Manager**: A user for whom `useMe().isManager` is true (CEO or Admin).
- **Staff**: A user for whom `useMe().isManager` is false.
- **Design_Tokens**: The existing Tailwind and CSS variable tokens (for example `bg-card`, `border-bd`, `text-mu`, `bg-ac`) that define light and dark theme colours.
- **Narrow_Viewport**: A viewport narrower than 768px.

## Requirements

### Requirement 1: Sidebar toggle in the header

**User Story:** As a user, I want the collapse and expand button at the top of the sidebar beside the logo, so that I can find it where I expect it.

#### Acceptance Criteria

1. THE Sidebar SHALL render the Sidebar_Toggle inside the Sidebar_Header and SHALL NOT render a Sidebar_Toggle at the bottom of the Sidebar.
2. WHILE the Sidebar is expanded, THE Sidebar_Header SHALL show the Brand_Mark, the Brand_Title and the Sidebar_Toggle on one row, with the Sidebar_Toggle at the trailing end of the row.
3. WHILE the Sidebar is collapsed, THE Sidebar_Header SHALL show both the Brand_Mark and the Sidebar_Toggle fully inside the 72px Sidebar width, without horizontal clipping or overlap.
4. WHILE the Sidebar is collapsed, THE Sidebar_Toggle SHALL remain visible without requiring pointer hover, so that keyboard users can reach and see it.
5. THE Sidebar_Toggle SHALL expose `aria-expanded` set to true when the Sidebar is expanded and false when the Sidebar is collapsed.
6. THE Sidebar_Toggle SHALL expose an `aria-label` of "Collapse sidebar" while the Sidebar is expanded and "Expand sidebar" while the Sidebar is collapsed.
7. WHEN the user activates the Sidebar_Toggle, THE Sidebar SHALL switch between expanded and collapsed and SHALL persist the new Collapsed_State through `useSidebarCollapsed.ts`.
8. THE Sidebar SHALL keep a width of 256px when expanded and 72px when collapsed.
9. WHILE the Sidebar_Toggle has keyboard focus, THE Sidebar SHALL show a visible focus indicator that is distinguishable against the Sidebar background.
10. THE Mobile_Drawer SHALL keep its current layout and behaviour.

### Requirement 2: Dashboard summary and announcements first

**User Story:** As a user, I want the summary cards and announcements at the top of the dashboard, so that I see them as soon as the page loads.

#### Acceptance Criteria

1. THE Dashboard_Page SHALL render the Summary_Cards and the Announcements_Card directly below the Welcome_Card and above the Dashboard_Lower_Sections.
2. THE Dashboard_Page SHALL render the Summary_Cards, the Announcements_Card and the Dashboard_Lower_Sections in one fixed vertical order, with the relative order of the Summary_Cards and the Announcements_Card defined in the design document.
3. THE Dashboard_Page SHALL keep the existing relative order of the Dashboard_Lower_Sections.
4. THE Summary_Cards SHALL show the same values as before this change: outstanding invoice total with unpaid count, active subscription count with total count, and clocked-in count with attendance record count.
5. THE Summary_Cards SHALL keep their "Demo data" tag.
6. WHEN a user posts, approves or rejects an announcement, THE Announcements_Card SHALL behave as before this change, including the pending-approval label and the Manager-only approve and reject actions.
7. WHILE the dashboard summary request is loading or has failed, THE Dashboard_Page SHALL still render the Summary_Cards and the Announcements_Card, because those cards do not depend on that request.
8. THE Dashboard_Page SHALL keep the KPI cards, charts, deadlines, calendar and lifecycle matrix loading, error and empty states unchanged.

### Requirement 3: Shared Tab_Switcher component

**User Story:** As a user, I want tabbed pages to look and behave the same everywhere, so that I do not have to relearn the control on each page.

#### Acceptance Criteria

1. THE Tab_Switcher SHALL render one Button per tab in the order supplied by the page, using the existing `Button` component from `components/ui.tsx`.
2. THE Tab_Switcher SHALL render the selected tab with `variant="primary"` and every other tab with the default variant.
3. WHEN the user clicks a tab, THE Tab_Switcher SHALL report the chosen tab key to the owning page.
4. THE Tab_Switcher SHALL expose its tabs with one consistent ARIA pattern, defined in the design document, that identifies the group, the label of the group and which tab is selected.
5. WHEN the user presses the Left Arrow or Right Arrow key while a tab has focus, THE Tab_Switcher SHALL move focus to the previous or next tab, wrapping from the last tab to the first and from the first tab to the last.
6. WHEN the user presses the Home or End key while a tab has focus, THE Tab_Switcher SHALL move focus to the first or last tab.
7. WHEN the user presses Enter or Space on a focused tab, THE Tab_Switcher SHALL select that tab.
8. THE Tab_Switcher SHALL show a visible focus indicator on the focused tab.
9. WHILE the viewport is a Narrow_Viewport, THE Tab_Row SHALL keep every tab reachable by wrapping onto additional lines or by horizontal scrolling, as defined in the design document, without clipping any tab label.
10. THE Tab_Switcher SHALL use only Design_Tokens for colour, so that light and dark themes both render with readable contrast.
11. THE Tab_Switcher SHALL accept a trailing action area so that a page can place its action button on the right of the Tab_Row.

### Requirement 4: Relations page uses the Tab_Switcher

**User Story:** As a user, I want the Relations page to keep working exactly as it does now, so that the shared tab control causes no regression.

#### Acceptance Criteria

1. THE Relations_Page SHALL render its group tabs (the values of `CONTACT_GROUPS`) with the Tab_Switcher.
2. THE Relations_Page SHALL keep the "Add contact" button on the right of the Tab_Row.
3. WHEN the user selects a group tab, THE Relations_Page SHALL list only contacts of that group.
4. WHEN the user saves a contact, THE Relations_Page SHALL select the tab of the saved contact's group, as before this change.
5. THE Relations_Page SHALL keep its contact add, edit and delete behaviour unchanged.

### Requirement 5: Billing page tabs

**User Story:** As a finance user, I want Billing split into tabs, so that I see one table at a time instead of a long stack of cards.

#### Acceptance Criteria

1. THE Billing_Page SHALL render the Billing_Stats above the Tab_Row, and THE Billing_Stats SHALL remain visible on every tab.
2. THE Billing_Page SHALL render the Tab_Row with the tabs Invoices, Subscriptions, Transactions and Costing, in that order.
3. WHEN the Billing_Page first loads without a tab selection, THE Billing_Page SHALL select the Invoices tab.
4. THE Billing_Page SHALL render exactly one Card below the Tab_Row, containing only the content of the selected tab.
5. WHILE the Invoices tab is selected, THE Billing_Page SHALL show the invoices table and an "Add invoice" button on the right of the Tab_Row.
6. WHILE the Subscriptions tab is selected, THE Billing_Page SHALL show the subscriptions table, the "Active subscriptions cost about ... per month" note, and an "Add subscription" button on the right of the Tab_Row.
7. WHILE the Transactions tab is selected, THE Billing_Page SHALL show the transactions table and an "Add transaction" button on the right of the Tab_Row.
8. WHILE the Costing tab is selected, THE Billing_Page SHALL show the costing calculator and SHALL NOT show an Add button.
9. WHEN the user activates an Add button, THE Billing_Page SHALL open the same form dialog for the selected tab as before this change.
10. THE Billing_Page SHALL keep invoice, subscription and transaction add, edit and delete behaviour, validation messages, empty-state messages and money formatting unchanged.
11. WHEN the user switches tabs, THE Billing_Page SHALL keep the costing calculator inputs (Man-days, Rate, Other costs) for the rest of the page visit.
12. THE Billing_Stats values SHALL stay equal to the values calculated before this change, regardless of the selected tab.

### Requirement 6: Leave page tabs

**User Story:** As an employee, I want the daily roster and the leave applications on separate tabs, so that I can reach either one directly.

#### Acceptance Criteria

1. THE Leave_Page SHALL render the Tab_Row with the tabs Daily Leave and All Leave, in that order.
2. WHEN the Leave_Page first loads without a tab selection, THE Leave_Page SHALL select the Daily Leave tab.
3. THE Leave_Page SHALL render exactly one Card below the Tab_Row, containing only the content of the selected tab.
4. WHILE the Daily Leave tab is selected, THE Leave_Page SHALL show the daily leave roster with its previous-day, next-day, date picker and Today controls.
5. WHILE the All Leave tab is selected, THE Leave_Page SHALL show the leave applications table.
6. WHILE the user is a Manager, THE Leave_Page SHALL list all leave applications in the All Leave tab and SHALL label the tab "All Leave".
7. WHILE the user is Staff, THE Leave_Page SHALL list only that user's own leave applications in the All Leave tab, and the tab label SHALL be defined in the design document.
8. THE Leave_Page SHALL render the "Apply for leave" button on the right of the Tab_Row and SHALL keep it visible and enabled on both tabs.
9. WHEN the user activates "Apply for leave", THE Leave_Page SHALL open the same leave form dialog as before this change, regardless of the selected tab.
10. WHEN the user switches from the Daily Leave tab to the All Leave tab and back, THE Leave_Page SHALL keep the roster date that was selected before switching.
11. THE Leave_Page SHALL keep leave application add, edit and delete behaviour, validation messages and empty-state messages unchanged.

### Requirement 7: Tab selection persistence in the URL

**User Story:** As a user, I want a reload or a shared link to keep my tab, so that I land where I left off.

#### Acceptance Criteria

1. THE design document SHALL state whether the selected tab is synchronised with a `tab` query parameter, and SHALL apply the same decision to the Relations_Page, the Billing_Page and the Leave_Page.
2. WHERE the selected tab is synchronised with the `tab` query parameter, WHEN the user selects a tab, THE page SHALL update the `tab` query parameter without adding other query parameters to the URL or removing existing ones.
3. WHERE the selected tab is synchronised with the `tab` query parameter, WHEN a page loads with a `tab` value that matches a tab key of that page, THE page SHALL select that tab.
4. IF a page loads with a `tab` value that matches no tab key of that page, THEN THE page SHALL select its default tab.
5. WHERE the selected tab is synchronised with the `tab` query parameter, WHEN the user changes tab, THE page SHALL replace the current history entry instead of adding a new one, so that the Back button leaves the page.

### Requirement 8: Scope boundaries and non-regression

**User Story:** As the product owner, I want this change limited to layout, so that no module behaviour or data is altered.

#### Acceptance Criteria

1. THE change SHALL modify only files under `frontend/` and the `.kiro/specs/tracker-ui-refresh/` directory.
2. THE change SHALL leave the backend, the API client modules in `frontend/src/api/`, the demo store in `frontend/src/store/demo.ts` and the data types in `frontend/src/store/types.ts` unchanged.
3. THE change SHALL keep the routes and the navigation entries in `config/navigation.ts` unchanged.
4. THE change SHALL follow the frontend code style: no semicolons, single quotes, 2-space indent, function components with hooks, `.tsx` for components and `.ts` otherwise.
5. WHEN `npm run build`, `npm run lint` and `npm test` are run in `frontend/`, THE Tracker_App SHALL complete each command without errors.
6. THE Tracker_App SHALL render the changed pages and the Sidebar without visual defects in both the light and dark themes, using only Design_Tokens.

### Requirement 9: Automated test coverage

**User Story:** As a developer, I want focused tests on the new behaviour, so that later specs can change these pages without silent regressions.

#### Acceptance Criteria

1. THE Tab_Switcher SHALL have component tests, run with vitest, covering selected-tab styling, click selection, Arrow, Home and End key navigation with wrapping, and the ARIA attributes chosen in the design document.
2. THE Billing_Page SHALL have component tests covering the tab order, the default tab, the Add button label for each of the Invoices, Subscriptions and Transactions tabs, the absence of an Add button on the Costing tab, and the Billing_Stats staying visible after a tab change.
3. THE Leave_Page SHALL have component tests covering the tab order, the default tab, the presence of "Apply for leave" on both tabs, and the Staff versus Manager scope of the All Leave tab.
4. THE Sidebar SHALL have a component test covering the Sidebar_Toggle position in the Sidebar_Header, the `aria-expanded` and `aria-label` values in both states, and the persisted Collapsed_State after activation.
5. THE Dashboard_Page SHALL have a component test covering that the Summary_Cards and the Announcements_Card appear before the KPI cards in document order.
6. WHERE the design document selects `tab` query parameter synchronisation, THE Tab_Switcher or page tests SHALL cover loading with a valid `tab` value and with an unknown `tab` value.
7. THE test suite SHALL use example-based tests, because the changed behaviour is layout and fixed-choice UI state with no input-dependent logic that a universal property would describe.

## Out of Scope

- Backend, API, database and data model changes.
- Changes to the demo store or demo data.
- Approval workflows, new leave rules or balances, and other Leave module work (planned as a separate Leave spec).
- e-Attendance, Relations, Finance, AI and Integrations module work (each planned as a separate spec).
- Changes to the Mobile_Drawer.
- New navigation entries or routes.
