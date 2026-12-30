# Implementation Plan: Tracker UI Refresh

## Overview

Frontend-only layout change in `frontend/src/`. The plan first adds component-test tooling, then builds the shared `useTabParam` hook and `TabSwitcher`/`TabPanel` component, moves Relations onto them, and adds tabs to Billing and Leave. It then edits the Sidebar header and reorders the Dashboard. Every test is example-based (requirement 9.7), and test sub-tasks are required because requirement 9 puts them in scope. No backend, `src/api/`, `store/demo.ts`, `store/types.ts`, route or navigation changes are made. Code style: no semicolons, single quotes, 2-space indent.

## Tasks

- [x] 1. Set up component test tooling
  - [x] 1.1 Install test dev dependencies
    - In `frontend/`, run `npm install -D @testing-library/react @testing-library/user-event jsdom`
    - Let npm update `package-lock.json`; do not edit the lock file by hand
    - Do not edit `vite.config.ts`; component tests select jsdom per file with a `// @vitest-environment jsdom` docblock
    - _Requirements: 8.1, 8.5, 9.1_

  - [x] 1.2 Create `src/test/renderWithProviders.tsx`
    - First read `DataProvider`, `FeedbackProvider`, `AuthProvider`/`useAuth` and `useMe`, and use the real providers where they work without network, mocks where they do not
    - Wrap the tree in `MemoryRouter` (accept an `initialEntries` option for `?tab=` cases), `QueryClientProvider` (retry disabled) and the data and feedback providers
    - Let tests choose Manager or Staff by mocking `useMe` (`vi.mock`)
    - Register `afterEach(cleanup)` because vitest globals are off
    - Keep the helper typed so `tsc -b` passes
    - _Requirements: 8.4, 8.5, 9.1_

- [x] 2. Implement the `useTabParam` hook
  - [x] 2.1 Create `src/hooks/useTabParam.ts`
    - Signature `useTabParam<K extends string>(keys: readonly K[], defaultKey: K): [K, (key: K) => void]`
    - Return the `tab` query value when it is in `keys`, otherwise `defaultKey`, without rewriting the URL
    - Setter copies existing params, sets `tab`, and uses `{ replace: true }`; wrap it in `useCallback`
    - _Requirements: 7.1, 7.2, 7.3, 7.4, 7.5_

  - [x] 2.2 Write unit tests in `src/hooks/useTabParam.test.tsx`
    - Use `renderHook` with a `MemoryRouter` wrapper and a `// @vitest-environment jsdom` docblock
    - Cover a valid `tab` value, an unknown value, a missing value, other params kept after setting (`?x=1`), and replace instead of push (history length unchanged)
    - _Requirements: 7.2, 7.3, 7.4, 7.5, 9.6_

- [x] 3. Implement the shared `TabSwitcher` and `TabPanel`
  - [x] 3.1 Create `src/components/TabSwitcher.tsx`
    - Export `TabDef<K>`, `TabSwitcher` and `TabPanel` as specified in the design
    - Render one `Button` per tab with `role="tab"`, `aria-selected`, `aria-controls`, `id`, roving `tabIndex` (0 on the selected tab, -1 on the others) and `variant="primary"` only on the selected tab
    - Wrap tabs in a `role="tablist"` container with the `aria-label` prop, using `flex-wrap`
    - Handle ArrowLeft, ArrowRight (with wrap), Home and End by moving focus only, and call `preventDefault` for those four keys only
    - Render the `actions` slot on the right of the Tab_Row
    - `TabPanel` renders `role="tabpanel"` with `id` and `aria-labelledby` derived from `tabsId` and `tabKey`
    - Use only existing Design_Tokens through `Button`
    - _Requirements: 3.1, 3.2, 3.3, 3.4, 3.5, 3.6, 3.7, 3.8, 3.9, 3.10, 3.11_

  - [x] 3.2 Write component tests in `src/components/TabSwitcher.test.tsx`
    - Cover tab order, selected-tab primary styling, click selection, and ArrowRight/ArrowLeft with wrap-around
    - Cover Home and End, and that arrow keys move focus without calling `onSelect`
    - Cover Enter and Space selecting a focused tab
    - Cover ARIA: `tablist` and its label, `aria-selected`, `aria-controls`, roving `tabIndex`, and `TabPanel` `aria-labelledby`
    - Cover the `actions` node rendering
    - _Requirements: 3.1, 3.2, 3.3, 3.4, 3.5, 3.6, 3.7, 3.11, 9.1_

- [x] 4. Refactor Relations onto the shared component
  - [x] 4.1 Edit `src/pages/RelationsPage.tsx`
    - Replace the group `useState` with `useTabParam(CONTACT_GROUPS, 'Staff')` and build the tabs from `CONTACT_GROUPS`
    - Render `TabSwitcher` with `actions` holding the "Add contact" button, and wrap the existing Card in `TabPanel`
    - Keep `save` selecting the saved contact's group, and leave add, edit and delete code unchanged
    - Confirm `CONTACT_GROUPS` types line up with the generics, using one typed cast only if needed
    - _Requirements: 4.1, 4.2, 4.3, 4.4, 4.5, 7.1_

  - [x] 4.2 Write component tests in `src/pages/RelationsPage.test.tsx`
    - Cover group tabs rendering through the switcher, "Add contact" beside them, a tab listing only its group, and saving a contact selecting its group tab
    - Cover `?tab=` loading with a valid and an unknown value
    - _Requirements: 4.1, 4.2, 4.3, 4.4, 9.6_

- [x] 5. Checkpoint - Shared component and Relations
  - Ensure all tests pass, ask the user if questions arise.

- [x] 6. Add tabs to the Billing page
  - [x] 6.1 Edit `src/pages/BillingPage.tsx`
    - Add tabs Invoices, Subscriptions, Transactions, Costing using `useTabParam` with default `invoices`
    - Keep the Billing_Stats above the Tab_Row and independent of the selected tab
    - Pass the per-tab Add button (`Add invoice`, `Add subscription`, `Add transaction`, none for Costing) as `actions`, with the existing handlers and dialogs
    - Render exactly one Card inside one `TabPanel`, remove the inner headings and per-card Add buttons, and keep the Subscriptions monthly-cost note
    - Keep the costing `useState` values, dialog state, tables, empty states, validation and money formatting in the page
    - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7, 5.8, 5.9, 5.10, 5.11, 5.12_

  - [x] 6.2 Write component tests in `src/pages/BillingPage.test.tsx`
    - Cover tab order, default Invoices tab, the Add button label on each of the first three tabs, and no Add button on Costing
    - Cover both Billing_Stats tiles staying visible after a tab change, and edited Costing inputs surviving a switch away and back
    - Cover `?tab=costing` and `?tab=bogus`
    - _Requirements: 5.1, 5.2, 5.3, 5.5, 5.6, 5.7, 5.8, 5.11, 9.2, 9.6_

- [x] 7. Add tabs to the Leave page
  - [x] 7.1 Edit `src/pages/LeavePage.tsx`
    - Add tabs Daily Leave and "All Leave" (Manager) or "My Leave" (Staff) with stable keys `daily` and `all`, using `useTabParam` with default `daily`
    - Remove the intro sentence "Apply for leave and see who is away each day." (approved copy change)
    - Pass the "Apply for leave" button as `actions`, enabled on both tabs, opening the existing form dialog
    - Render the roster Card on Daily Leave and the applications Card on the second tab inside one `TabPanel`
    - Keep `rosterDay`, `editing` state, the `rows` filter, validation and empty states in the page
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 6.7, 6.8, 6.9, 6.10, 6.11_

  - [x] 7.2 Write component tests in `src/pages/LeavePage.test.tsx`
    - Cover tab order, default Daily Leave tab, and "Apply for leave" present and enabled on both tabs
    - Cover Manager seeing the "All Leave" label and every row, Staff seeing "My Leave" and only own rows
    - Cover the roster date surviving a switch to the second tab and back
    - Cover `?tab=all` and `?tab=bogus`
    - _Requirements: 6.1, 6.2, 6.6, 6.7, 6.8, 6.10, 9.3, 9.6_

- [x] 8. Move the Sidebar toggle into the header
  - [x] 8.1 Edit `src/layout/Sidebar.tsx`
    - Remove the bottom toggle and its wrapper
    - Put the toggle in the header: one row with `ml-auto` when expanded, brand mark stacked above the toggle (both `size-9`, centred) when collapsed
    - Keep `aria-expanded`, `aria-label`, `onToggle`, the `FOCUS` outline, widths `w-64` and `w-18`, and the `MobileDrawer` unchanged
    - _Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 1.6, 1.7, 1.8, 1.9, 1.10_

  - [x] 8.2 Write component tests in `src/layout/Sidebar.test.tsx`
    - Cover exactly one toggle located inside the header and not at the end of `<nav>`
    - Cover `aria-expanded` and `aria-label` values in both states
    - Cover a harness using `useSidebarCollapsed` where activating the toggle flips the state and writes `collapsed` under `SIDEBAR_STORAGE_KEY`
    - _Requirements: 1.1, 1.5, 1.6, 1.7, 9.4_

- [x] 9. Reorder the Dashboard
  - [x] 9.1 Edit `src/pages/DashboardPage.tsx`
    - Move the Announcements_Card, then the Summary_Cards row (Invoices, Subscriptions, Attendance), to directly below the Welcome_Card and above the summary loading/error branch
    - Keep them outside the summary request branches, and keep their values, "Demo data" tag, handlers, dialog and the lower sections' order and states unchanged
    - _Requirements: 2.1, 2.2, 2.3, 2.4, 2.5, 2.6, 2.7, 2.8_

  - [x] 9.2 Write component tests in `src/pages/DashboardPage.test.tsx`
    - Mock the summary hook, `CalendarPanel` and chart components as the design describes
    - Using `compareDocumentPosition`, check that the three Summary_Cards precede the Announcements heading and that both precede the "Active projects" KPI
    - Check that the Summary_Cards and Announcements render while the summary request is pending and when it has failed
    - _Requirements: 2.1, 2.2, 2.7, 9.5_

- [x] 10. Final checkpoint - Lint, test and build
  - In `frontend/`, run `npm run lint`, `npm test` and `npm run build`; all three must complete without errors
  - Ensure all tests pass, ask the user if questions arise.
  - _Requirements: 8.5_

## Notes

- Test sub-tasks are required because requirement 9 makes them part of the scope; all tests are example-based (requirement 9.7).
- Visual requirements (1.3, 3.9, 3.10, 8.6) cannot be checked in jsdom and need a manual check at 72px sidebar width and at a viewport under 768px, in light and dark themes.
- No backend, `src/api/`, `store/demo.ts`, `store/types.ts`, route or `config/navigation.ts` changes are allowed (requirements 8.1 to 8.3).

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1"] },
    { "id": 1, "tasks": ["1.2", "2.1", "3.1"] },
    { "id": 2, "tasks": ["2.2", "3.2"] },
    { "id": 3, "tasks": ["4.1"] },
    { "id": 4, "tasks": ["4.2"] },
    { "id": 5, "tasks": ["5"] },
    { "id": 6, "tasks": ["6.1", "7.1", "8.1", "9.1"] },
    { "id": 7, "tasks": ["6.2", "7.2", "8.2", "9.2"] },
    { "id": 8, "tasks": ["10"] }
  ]
}
```
