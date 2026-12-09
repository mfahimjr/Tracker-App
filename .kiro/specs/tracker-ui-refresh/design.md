# Design Document

## Overview

Tracker UI Refresh is a frontend-only layout change. It moves the sidebar toggle into the sidebar header, puts the Announcements_Card and Summary_Cards at the top of the dashboard, adds a shared `TabSwitcher` component, and uses it on the Relations, Billing and Leave pages. No backend, API client, demo store or type changes are made (requirement 8).

### Design decisions

Every decision that the requirements deferred to this document is listed here with a one-line rationale.

| # | Decision | Requirement | Rationale |
|---|----------|-------------|-----------|
| D1 | Dashboard order: Welcome_Card, Announcements_Card, Summary_Cards row (Invoices, Subscriptions, Attendance), then the Dashboard_Lower_Sections in their current order. | 2.1, 2.2 | Announcements are the first thing users should read, and the glanceable summary cards follow them. |
| D2 | ARIA pattern: WAI-ARIA Tabs (`tablist`, `tab`, `tabpanel`, `aria-selected`, `aria-controls`, `aria-labelledby`) with roving `tabindex` and manual activation. | 3.4 to 3.7 | Arrow, Home and End navigation (3.5, 3.6) is the keyboard model of the tabs pattern. A group of `aria-pressed` buttons has no such model and would give screen reader users the wrong semantics. |
| D3 | Narrow viewport: tabs wrap onto extra lines. | 3.9 | The existing Relations row already uses `flex-wrap`. Wrapping never clips a label and needs no scroll affordance. Tab labels are short, so at most two lines occur. |
| D4 | The All Leave tab is labelled "All Leave" for a Manager and "My Leave" for Staff. The tab key is `all` for both. | 6.6, 6.7 | It matches the existing headings "All leave applications" and "My leave applications". A stable key keeps `?tab=all` links valid across roles. |
| D5 | The selected tab is synchronised with the `tab` query parameter on all three pages. | 7.1 | Reload and shared links keep the tab. The app already uses query parameters for filters (`/projects?status=ongoing`). |
| D6 | Collapsed header layout: Brand_Mark stacked above the Sidebar_Toggle, centred, both 36px. | 1.3 | The collapsed content width is 52px (72px minus 2 × 10px padding). A 36px mark and a 36px toggle cannot fit side by side, so they stack. |
| D7 | Tab-local state (costing inputs, roster date, dialogs) stays in the page component. Tab panels are rendered conditionally and hold no state. | 5.11, 6.10 | The page component stays mounted across tab changes, so its state survives. |
| D8 | Component tests use `@testing-library/react`, `@testing-library/user-event` and `jsdom`, with the jsdom environment selected per file. | 9.1 to 9.6 | The repo has only node-environment vitest tests and none of these packages (see Testing Strategy). |

### Research findings

- WAI-ARIA Authoring Practices "Tabs" pattern: the container has `role="tablist"` and an accessible name. Each tab has `role="tab"`, `aria-selected`, and `aria-controls` pointing at its panel. Each panel has `role="tabpanel"` and `aria-labelledby` pointing at its tab. Only the selected tab is in the tab order (`tabindex="0"`), and the others use `tabindex="-1"`. Left and Right Arrow move focus with wrap-around, and Home and End move to the first and last tab. In the manual-activation variant, focus moves without selecting, and Enter or Space selects. Requirements 3.5 and 3.7 describe this variant.
- React Router 7 `useSearchParams` returns `[searchParams, setSearchParams]`. The setter accepts an updater function and a `{ replace: true }` option, which satisfies requirements 7.2 and 7.5.
- Existing code facts that shape the design:
  - `Button` in `components/ui.tsx` spreads its props onto a `<button>`. In React 19 `ref` is an ordinary prop, so refs reach the DOM node without `forwardRef`. `Button` sets `type="button"` by default and has a `focus-visible` outline, which satisfies 3.8.
  - `Sidebar.tsx` is `fixed`, 256px (`w-64`) or 72px (`w-18`) wide, with `px-2.5` when collapsed. Its `FOCUS` constant is a white inset outline.
  - `useSidebarCollapsed` persists to `localStorage` under the key `tracker-sidebar` (`SIDEBAR_STORAGE_KEY`), with the values `collapsed` and `expanded`.
  - `frontend/package.json` has `vitest` and `fast-check` but no DOM testing library and no `jsdom`. `vite.config.ts` has no `test` block. The existing tests (`navigation.test.ts`, `deadline.*.test.ts`, `resolve.test.ts`, `api/projects*.test.ts`) are colocated with their source and run in the node environment.

## Architecture

All changes are in `frontend/src/`. One new component, one new hook and one new test helper are added. Five existing files are edited.

```mermaid
graph TD
  TS[components/TabSwitcher.tsx<br/>TabSwitcher, TabPanel]
  H[hooks/useTabParam.ts]
  R[pages/RelationsPage.tsx]
  B[pages/BillingPage.tsx]
  L[pages/LeavePage.tsx]
  D[pages/DashboardPage.tsx]
  S[layout/Sidebar.tsx]
  UI[components/ui.tsx<br/>Button, Card]
  RR[react-router-dom<br/>useSearchParams]

  R --> TS
  B --> TS
  L --> TS
  R --> H
  B --> H
  L --> H
  H --> RR
  TS --> UI
  D -. reorder only .-> D
  S -. header only .-> S
```

### Page layout after the change

```mermaid
graph TD
  subgraph TabbedPage[Billing / Leave / Relations]
    A[Billing only: Billing_Stats] --> TR
    TR[Tab_Row: TabSwitcher left, action button right] --> P[One Card with role=tabpanel]
  end
```

### Dashboard order

```mermaid
graph TD
  W[Welcome_Card] --> AN[Announcements_Card]
  AN --> SC[Summary_Cards: Invoices, Subscriptions, Attendance]
  SC --> LS[Dashboard_Lower_Sections, existing order:<br/>KPI cards, charts, Upcoming deadlines, calendar, Project lifecycle]
```

## Components and Interfaces

### 1. `components/TabSwitcher.tsx` (new)

The file follows the existing `components/` convention. It exports two function components and one type.

```tsx
export interface TabDef<K extends string = string> {
  key: K
  label: string
}

interface TabSwitcherProps<K extends string> {
  id: string                       // stable prefix for DOM ids, for example 'billing-tabs'
  label: string                    // accessible name of the tablist, for example 'Billing sections'
  tabs: readonly TabDef<K>[]
  selected: K
  onSelect: (key: K) => void
  actions?: ReactNode              // trailing area, right side of the Tab_Row (req 3.11)
}

export function TabSwitcher<K extends string>(props: TabSwitcherProps<K>): JSX.Element

export function TabPanel(props: { tabsId: string; tabKey: string; children: ReactNode }): JSX.Element
```

**Markup.**

```tsx
<div className="mb-4 flex flex-wrap items-center justify-between gap-2">
  <div role="tablist" aria-label={label} className="flex flex-wrap gap-1.5" onKeyDown={onKeyDown}>
    {tabs.map((t) => (
      <Button
        key={t.key}
        ref={...}                   // stored in a Map<string, HTMLButtonElement | null>
        role="tab"
        id={`${id}-tab-${t.key}`}
        aria-selected={t.key === selected}
        aria-controls={`${id}-panel-${t.key}`}
        tabIndex={t.key === selected ? 0 : -1}
        variant={t.key === selected ? 'primary' : 'default'}
        onClick={() => onSelect(t.key)}
      >
        {t.label}
      </Button>
    ))}
  </div>
  {actions}
</div>
```

`TabPanel` renders `<div role="tabpanel" id={`${tabsId}-panel-${tabKey}`} aria-labelledby={`${tabsId}-tab-${tabKey}`}>`. Pages place the Card inside the TabPanel, so a page renders exactly one Card below the Tab_Row (requirements 5.4, 6.3).

**Behaviour.**

| Input | Behaviour | Requirement |
|-------|-----------|-------------|
| Click, Enter or Space on a tab | Calls `onSelect(key)`. Enter and Space work through the native `<button>` click, so no extra handler is needed. | 3.3, 3.7 |
| ArrowRight | Moves focus to the next tab. From the last tab it wraps to the first. Focus moves and selection does not change. | 3.5 |
| ArrowLeft | Moves focus to the previous tab. From the first tab it wraps to the last. | 3.5 |
| Home or End | Moves focus to the first or last tab. | 3.6 |
| Other keys | Ignored. The handler calls `preventDefault` only for the four navigation keys. | none |

The `onKeyDown` handler on the tablist reads the index of `document.activeElement` among the tab refs, computes the target with modular arithmetic, and calls `.focus()` on that button.

**Styling.** The component adds no new colour classes. It reuses `Button` variants (`bg-grad-primary`, `border-bd`, `bg-card`, `text-tx`), which use the Design_Tokens and work in both themes (3.8, 3.10). Focus visibility comes from the `focus-visible` outline in `Button`.

**Trade-off recorded.** `TabPanel` is a separate component so that `aria-controls` and `aria-labelledby` both derive from the same `id` prop. A page that forgot the panel would leave a dangling `aria-controls`. This is accepted because three pages use it and tests cover each page.

### 2. `hooks/useTabParam.ts` (new)

```ts
export function useTabParam<K extends string>(
  keys: readonly K[],
  defaultKey: K,
): [K, (key: K) => void]
```

- Reads `searchParams.get('tab')`. If the value is in `keys`, it returns that key. Otherwise it returns `defaultKey` (requirements 7.3, 7.4). An unknown value is not rewritten in the URL, and the page just renders the default tab.
- The setter calls `setSearchParams((prev) => { const next = new URLSearchParams(prev); next.set('tab', key); return next }, { replace: true })`. It keeps every other parameter and replaces the history entry (7.2, 7.5).
- The setter is wrapped in `useCallback`.
- Clicking the default tab writes `?tab=<default>` to the URL. This keeps the code simple, and the result is a valid, explicit link.

### 3. `layout/Sidebar.tsx` (edit)

The bottom toggle button and its wrapper are removed (1.1). The header becomes:

```tsx
<div className={`mb-6 flex ${collapsed ? 'flex-col items-center gap-2' : 'items-center gap-2.5 px-2'}`}>
  <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-grad-primary ...">T</span>
  {!collapsed && <span className="text-lg font-semibold tracking-tight text-white">Tracker</span>}
  <button
    type="button"
    onClick={onToggle}
    aria-expanded={!collapsed}
    aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
    className={`grid size-9 shrink-0 place-items-center rounded-lg text-navt hover:bg-white/5 hover:text-white ${FOCUS} ${collapsed ? '' : 'ml-auto'}`}
  >
    {collapsed ? <PanelLeftOpen className="size-4" aria-hidden="true" /> : <PanelLeftClose className="size-4" aria-hidden="true" />}
  </button>
</div>
```

- Expanded (256px, 14px side padding): mark (36px), title, and toggle (36px, `ml-auto`) fit on one row (1.2).
- Collapsed (72px, 10px side padding, 52px content): the mark sits above the toggle, and both are 36px wide, centred. Nothing is clipped or overlaps (1.3, D6).
- The toggle is always in the DOM and always visible, and nothing depends on hover (1.4).
- `aria-expanded` and `aria-label` keep today's logic (1.5, 1.6).
- `onToggle` is the existing `useSidebarCollapsed.toggle`, which persists the state (1.7).
- Widths `w-64` and `w-18` are unchanged (1.8). The `FOCUS` white inset outline is kept, and it is visible on the dark `bg-nav` in both themes (1.9).
- `MobileDrawer` is not touched (1.10).
- The nav list keeps `flex-1` so it still fills the column, and the `overflow-y-auto` on `<nav>` is unchanged.

### 4. `pages/DashboardPage.tsx` (edit)

The Announcements `Card` and the three-card `div` (Invoices, Subscriptions, Attendance) are moved, unchanged and in that order, to directly after the Welcome_Card and above the `summary.isError ? ... : ...` block.

- They sit outside the `summary.isError` ternary and outside any `loading` branch. They depend only on `useData`, so they render while the summary request is loading or has failed (2.7).
- The Announcements `Card` is placed directly after the Welcome_Card and before the summary row (D1). Its handlers (`post`, `decide`) and the `posting` dialog at the bottom of the file are untouched (2.6).
- Values, the `DemoTag` and the lower sections keep their current code and order (2.3, 2.4, 2.5, 2.8).
- The `Card` component adds `mb-4`, and the summary row already has `mb-4`, so vertical spacing stays consistent.

### 5. `pages/RelationsPage.tsx` (edit)

```tsx
const TABS = CONTACT_GROUPS.map((g) => ({ key: g, label: g }))
const [group, setGroup] = useTabParam(CONTACT_GROUPS, 'Staff')
...
<TabSwitcher id="relations-tabs" label="Contact groups" tabs={TABS} selected={group} onSelect={setGroup}
  actions={<Button variant="primary" onClick={() => setEditing('new')}>Add contact</Button>} />
<TabPanel tabsId="relations-tabs" tabKey={group}><Card>...</Card></TabPanel>
```

- The `useState` for `group` is replaced by `useTabParam`. The tab keys equal the `CONTACT_GROUPS` values, so no mapping is needed. The default stays `'Staff'`, as today (4.1, 4.2, 4.3).
- `save` still calls the setter with the saved contact's group (4.4). The add, edit and delete code is unchanged (4.5).
- The implementation task must confirm that `CONTACT_GROUPS` is a readonly tuple of `Contact['group']` so the generic types line up. If it is a wider type, the page uses a typed cast at this one spot.

### 6. `pages/BillingPage.tsx` (edit)

```tsx
type BillingTab = 'invoices' | 'subscriptions' | 'transactions' | 'costing'
const TABS: TabDef<BillingTab>[] = [
  { key: 'invoices', label: 'Invoices' },
  { key: 'subscriptions', label: 'Subscriptions' },
  { key: 'transactions', label: 'Transactions' },
  { key: 'costing', label: 'Costing' },
]
const [tab, setTab] = useTabParam(TAB_KEYS, 'invoices')
```

- The Billing_Stats `div` stays at the top and above the Tab_Row, so it is visible on every tab. Its values are computed from `data` and do not depend on `tab` (5.1, 5.12).
- The `actions` slot is chosen from the selected tab: `+ Add invoice`, `+ Add subscription`, `+ Add transaction`, or `undefined` for Costing. The button labels and `onClick` handlers are the current ones (5.5 to 5.9).
- The four `Card` blocks become four conditionally rendered blocks inside one `TabPanel`. Only the selected block renders, so there is exactly one `Card` below the Tab_Row (5.4). The inner `<h3>` headings and the per-card "Add" buttons are removed because the tab and the Tab_Row carry that information. The Subscriptions tab keeps the "Active subscriptions cost about ... per month" note (5.6).
- Table markup, empty states, validation messages and `money` formatting are not edited (5.10).
- The `days`, `rate` and `other` `useState` calls stay in `BillingPage`, above the tab switch. `NumberField` and the Costing block hold no state, so switching tabs keeps the inputs for the page visit (5.11, D7). The three dialog states also stay in the page.

### 7. `pages/LeavePage.tsx` (edit)

```tsx
type LeaveTab = 'daily' | 'all'
const tabs: TabDef<LeaveTab>[] = [
  { key: 'daily', label: 'Daily Leave' },
  { key: 'all', label: me.isManager ? 'All Leave' : 'My Leave' },
]
const [tab, setTab] = useTabParam(['daily', 'all'] as const, 'daily')
```

- The intro paragraph and the standalone "Apply for leave" button row are replaced by the Tab_Row. The button is passed as `actions` and is the same on both tabs, enabled, and opens the same form dialog (6.8, 6.9).
- The Daily Leave panel holds the roster Card with its previous-day, date picker, next-day and Today controls. The All Leave panel holds the applications Card. The heading inside that Card keeps the current text ("All leave applications" or "My leave applications") (6.4, 6.5).
- The `rows` filter (`me.isManager || l.who === me.name`) is unchanged, so Manager sees all and Staff sees their own (6.6, 6.7).
- `rosterDay` and `editing` state stay in `LeavePage`, so the selected roster date survives a switch to All Leave and back (6.10, D7). Validation messages and empty states are unchanged (6.11).
- The intro sentence "Apply for leave and see who is away each day." is removed. This is a small copy change that follows from the Tab_Row layout, and the page title in the top bar already names the page.

## Data Models

No data model, store, API or type changes. The only new types are UI-level:

```ts
// components/TabSwitcher.tsx
export interface TabDef<K extends string = string> { key: K; label: string }

// per page, local
type BillingTab = 'invoices' | 'subscriptions' | 'transactions' | 'costing'
type LeaveTab = 'daily' | 'all'
```

URL contract (D5): `?tab=<key>`, where `<key>` is one of the keys of the page.

| Page | Valid `tab` values | Default |
|------|--------------------|---------|
| Relations | `Staff`, `Partner`, `Client` (values of `CONTACT_GROUPS`) | `Staff` |
| Billing | `invoices`, `subscriptions`, `transactions`, `costing` | `invoices` |
| Leave | `daily`, `all` | `daily` |

## Correctness Properties

This section does not apply to the feature, so the design defines no properties and the workflow's prework step was skipped. The change is layout and fixed-choice UI state. Its behaviour is a small closed set of cases (four Billing tabs, two Leave tabs, two sidebar states, two roles) with no input-dependent logic over a large input space, so a universal "for all inputs" statement would only restate a handful of examples. Requirement 9.7 also asks for example-based tests. The one piece of non-trivial logic, wrap-around index arithmetic, is covered with explicit first, last and middle cases.

## Error Handling

| Situation | Handling |
|-----------|----------|
| `?tab=` holds an unknown or empty value | `useTabParam` returns the default tab. The URL is not rewritten (7.4). |
| `?tab=` is missing | The default tab is selected (5.3, 6.2). |
| Other query parameters are present | The setter copies the existing parameters and changes only `tab` (7.2). |
| Dashboard summary request is loading or failed | The Summary_Cards and Announcements_Card render because they sit outside that request's branches. The existing skeleton and `ErrorState` for the lower sections are unchanged (2.7, 2.8). |
| `localStorage` unavailable | Unchanged. `useSidebarCollapsed` already falls back to in-memory state. |
| Arrow key pressed while no tab ref matches the active element | The handler returns without doing anything. |
| Billing tab switched while a dialog is open | Dialogs are modal, so the Tab_Row cannot be reached while one is open. Dialog state lives in the page regardless. |

## Testing Strategy

### Approach

Example-based component tests only, with vitest (requirement 9.7). Property-based testing does not apply (see Correctness Properties). The existing `fast-check` dependency is not used here.

### Test infrastructure (gap found)

The repository has no component-test setup. Task creation must include this work, and it is limited to `frontend/` (requirement 8.1):

1. Add dev dependencies with `npm install -D @testing-library/react @testing-library/user-event jsdom`. The lock file is updated by npm, not by hand.
2. Select the jsdom environment per file with a `// @vitest-environment jsdom` docblock at the top of each component test. Existing node tests keep running unchanged, and `vite.config.ts` is not edited.
3. Without vitest globals, Testing Library does not auto-clean. The shared helper registers `afterEach(cleanup)`.
4. Add `src/test/renderWithProviders.tsx` (new). It wraps the tree in `MemoryRouter` (with an `initialEntries` option for `?tab=` cases), `QueryClientProvider`, the existing data provider and the feedback provider. It mocks `useMe` (`vi.mock('../store/useMe')`) so a test can choose Manager or Staff. Tests for pages that call `useProjects` or `useDashboardSummary` mock those hooks, and the Dashboard test also mocks `CalendarPanel` and the chart components so jsdom does not need layout. The implementing task must read `DataProvider`, `FeedbackProvider` and `useAuth` first and use the real providers where they work without network, and mocks where they do not.
5. `npm test`, `npm run lint` and `npm run build` must pass (8.5). `tsc -b` type-checks the test files, so the helper is typed.

### Tests mapped to requirement 9

| File | Covers | Cases |
|------|--------|-------|
| `components/TabSwitcher.test.tsx` | 9.1, 3.1 to 3.8, 3.11 | Tabs render in the given order. The selected tab has the primary gradient class and the others do not. Click calls `onSelect` with the key. ArrowRight and ArrowLeft move focus, including wrap from last to first and first to last. Home and End move focus. Arrow keys move focus without calling `onSelect`. Enter and Space on a focused tab call `onSelect`. ARIA: the container has `role="tablist"` and the given `aria-label`. Each tab has `role="tab"`, `aria-selected` true only for the selected tab, `aria-controls` equal to the panel id, and `tabIndex` 0 only for the selected tab. `TabPanel` has `role="tabpanel"` and `aria-labelledby` equal to the tab id. The `actions` node renders. |
| `hooks/useTabParam.test.tsx` | 9.6, 7.2 to 7.5 | Valid `tab` value is selected. Unknown value gives the default. Missing value gives the default. Setting a tab keeps other params (`?x=1` stays). Setting a tab does not add a history entry (history length unchanged after a `replace`). Uses `renderHook` with a `MemoryRouter` wrapper. |
| `pages/BillingPage.test.tsx` | 9.2, 5.1 to 5.8, 5.11 | Tab order is Invoices, Subscriptions, Transactions, Costing. The default is Invoices. The buttons "Add invoice", "Add subscription" and "Add transaction" show on their own tabs. No add button on Costing. Both Stat tiles stay in the document after switching tabs. Costing inputs keep an edited value after switching away and back. `?tab=costing` and `?tab=bogus` open Costing and Invoices. |
| `pages/LeavePage.test.tsx` | 9.3, 6.1 to 6.8, 6.10 | Tab order is Daily Leave, All Leave. The default is Daily Leave. "Apply for leave" is present and enabled on both tabs. Manager sees "All Leave" and every leave row. Staff sees "My Leave" and only their own rows. The roster date survives a round trip between tabs. |
| `layout/Sidebar.test.tsx` | 9.4, 1.1 to 1.7 | Exactly one element matches the toggle name and it is inside the header container. It is not the last child of `<nav>`. Expanded state: `aria-expanded="true"` and label "Collapse sidebar". Collapsed state: `aria-expanded="false"` and label "Expand sidebar". Using a small harness that calls `useSidebarCollapsed`, clicking the toggle flips the state and writes `collapsed` to `localStorage` under `SIDEBAR_STORAGE_KEY`. |
| `pages/DashboardPage.test.tsx` | 9.5, 2.1, 2.7 | With `compareDocumentPosition`, the "Invoices", "Subscriptions" and "Attendance" cards and the "Announcements" heading precede the "Active projects" KPI. The Announcements heading precedes the Invoices, Subscriptions and Attendance cards. With the summary hook mocked as pending and as failed, the summary cards and Announcements still render. |
| `pages/RelationsPage.test.tsx` (small) | 4.1 to 4.4 | Group tabs render through the switcher, "Add contact" sits beside them, a tab shows only its group, and saving a contact selects its group tab. Added because the Relations page is a regression risk for the shared component. |

Requirements 1.3 (no clipping at 72px), 3.9 (wrapping), 3.10 and 8.6 (light and dark rendering) are visual. jsdom has no layout engine, so they are verified by manual inspection at 72px and at a viewport narrower than 768px in both themes. They are not automated.

## Traceability

| Requirement | Design element |
|-------------|----------------|
| 1.1 to 1.9 | Sidebar header edit (section 3), D6 |
| 1.10 | `MobileDrawer` not edited |
| 2.1 to 2.8 | Dashboard reorder (section 4), D1 |
| 3.1 to 3.8, 3.11 | `TabSwitcher` and `TabPanel` (section 1), D2 |
| 3.9 | D3, wrapping tablist |
| 3.10 | Reuse of `Button` variants and Design_Tokens |
| 4.1 to 4.5 | Relations wiring (section 5) |
| 5.1 to 5.12 | Billing wiring (section 6), D7 |
| 6.1 to 6.11 | Leave wiring (section 7), D4, D7 |
| 7.1 to 7.5 | `useTabParam` (section 2), D5 |
| 8.1 to 8.4 | Scope: only `frontend/` files; no changes to `api/`, `store/demo.ts`, `store/types.ts`, `config/navigation.ts` or routes |
| 8.5, 8.6 | Test infrastructure, manual theme check |
| 9.1 to 9.7 | Testing Strategy table |
