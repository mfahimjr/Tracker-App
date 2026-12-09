// @vitest-environment jsdom
// Tab switching, loading/error states and reload persistence of the Leave page (spec 14.3, 14.4, 14.5, 14.20).
// Cases already in LeavePage.test.tsx (tab lists, summary/list retry, ?tab= fallbacks) are not repeated here.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useLocation } from 'react-router-dom'
import { renderWithProviders } from '../test/renderWithProviders'
import { addDays, today } from '../lib/format'
import { monthGrid } from '../features/leave/meta'
import LeavePage from './LeavePage'

type Key = 'roster' | 'calendar' | 'availability' | 'summary' | 'list' | 'balances'

const me = vi.hoisted(() => ({ isManager: true }))
const state = vi.hoisted(() => ({
  mode: {} as Record<string, string>,
  refetch: {} as Record<string, () => void>,
  rosterDays: [] as string[],
  calendarRanges: [] as [string, string][],
  availabilityRanges: [] as [string, string, boolean][],
  listParams: [] as Record<string, unknown>[],
}))

// Each query hook returns a TanStack-like result in the mode chosen for its section.
function result(key: string, data: unknown) {
  const mode = state.mode[key] ?? 'ok'
  if (mode === 'pending') return { data: undefined, isPending: true, isError: false, isFetching: true, refetch: state.refetch[key] }
  if (mode === 'error') return { data: undefined, isPending: false, isError: true, isFetching: false, refetch: state.refetch[key] }
  return { data, isPending: false, isError: false, isFetching: false, refetch: state.refetch[key] }
}

vi.mock('../store/useMe', () => ({
  useMe: () => ({ name: 'Test User', email: '', phone: '', role: me.isManager ? 'Admin' : 'Staff', isManager: me.isManager }),
}))

vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [{ id: 1, name: 'Test User' }] }) }))

vi.mock('../hooks/useLeaves', () => ({
  useLeaves: (params: Record<string, unknown>) => {
    state.listParams.push(params)
    // The Approvals tab's own query (from=today) always succeeds; only the list tab is under test.
    if (params.per_page === 100) return { data: { data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } }, isPending: false, isError: false }
    return result('list', { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } })
  },
  useLeave: () => ({ data: undefined, isPending: true, isError: false }),
  useLeaveRoster: (day: string) => {
    state.rosterDays.push(day)
    return result('roster', [])
  },
  useLeaveBalances: () =>
    result('balances', { data: [{ type: 'Annual', entitled: 14, used: 0, pending: 0, remaining: 14 }], year: 2030 }),
  useLeaveCalendar: (from: string, to: string) => {
    state.calendarRanges.push([from, to])
    return result('calendar', [])
  },
  useLeaveAvailability: (from: string, to: string, enabled: boolean) => {
    state.availabilityRanges.push([from, to, enabled])
    return result('availability', { threshold: 2, days: {}, overlap_groups: [] })
  },
  useLeaveSummary: () =>
    result('summary', { date: '', roster: [], upcoming: [], balances: { year: 2030, items: [] }, pending: { count: 3, oldest: [] } }),
  useSaveLeave: () => ({ mutateAsync: vi.fn() }),
  useDecideLeave: () => ({ mutate: vi.fn() }),
  decisionMessage: () => 'done',
}))

const tab = (name: string) => screen.getByRole('tab', { name })
const selected = () => screen.getByRole('tab', { selected: true }).textContent
const panel = () => screen.getByRole('tabpanel')
const skeletons = (el: Element) => el.querySelectorAll('.animate-pulse').length
const search = () => new URLSearchParams(screen.getByTestId('search').textContent ?? '')

function LocationProbe() {
  const location = useLocation()
  return <output data-testid="search">{location.search}</output>
}

beforeEach(() => {
  me.isManager = true
  state.mode = {}
  for (const k of ['roster', 'calendar', 'availability', 'summary', 'list', 'balances']) state.refetch[k] = vi.fn()
  state.rosterDays = []
  state.calendarRanges = []
  state.availabilityRanges = []
  state.listParams = []
})

describe('LeavePage tab switching', () => {
  it('shows each manager tab’s own content and records the tab in the URL', async () => {
    const user = userEvent.setup()
    renderWithProviders(<><LeavePage /><LocationProbe /></>, { initialEntries: ['/leave'] })
    expect(within(panel()).getByText(/Daily leave roster/)).toBeTruthy()

    await user.click(tab('All Leave'))
    expect(selected()).toBe('All Leave')
    expect(within(panel()).getByText('All leave applications')).toBeTruthy()
    expect(within(panel()).queryByText(/Daily leave roster/)).toBeNull()
    expect(search().get('tab')).toBe('all')

    await user.click(tab('Approvals'))
    expect(selected()).toBe('Approvals')
    expect(within(panel()).getByText('Pending applications (0)')).toBeTruthy()
    expect(search().get('tab')).toBe('approvals')

    await user.click(tab('Daily Leave'))
    expect(selected()).toBe('Daily Leave')
    expect(within(panel()).getByText(/Daily leave roster/)).toBeTruthy()
  })

  it('opens Approvals from the summary’s Review button', async () => {
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    await user.click(screen.getByRole('button', { name: 'Review' }))
    expect(selected()).toBe('Approvals')
  })

  it('lets staff switch to My Leave without any manager tab or control', async () => {
    me.isManager = false
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    expect(screen.queryByRole('tab', { name: 'Approvals' })).toBeNull()
    expect(screen.queryByRole('tab', { name: 'All Leave' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Review' })).toBeNull()
    // Availability is never requested for Staff (spec 14.7).
    expect(state.availabilityRanges.every(([, , enabled]) => !enabled)).toBe(true)

    await user.click(tab('My Leave'))
    expect(selected()).toBe('My Leave')
    expect(within(panel()).getByText('My leave applications')).toBeTruthy()
    expect(screen.queryByLabelText('Filter by applicant')).toBeNull()
  })
})

describe('LeavePage loading placeholders', () => {
  it('shows skeletons for the roster, calendar, availability and summary while they load', () => {
    state.mode = { roster: 'pending', calendar: 'pending', availability: 'pending', summary: 'pending' }
    renderWithProviders(<LeavePage />)
    expect(skeletons(screen.getByRole('table'))).toBeGreaterThan(0)
    expect(screen.queryByText('No one is on leave this day.')).toBeNull()
    // Calendar grid, availability strip and summary each mark their placeholder busy.
    const busy = Array.from(document.querySelectorAll('[aria-busy="true"]'))
    expect(busy).toHaveLength(3)
    for (const el of busy) expect(skeletons(el)).toBeGreaterThan(0)
    expect(screen.queryByRole('region', { name: 'On leave today' })).toBeNull()
    expect(screen.queryByRole('button', { name: /on leave$/ })).toBeNull()
  })

  it('shows skeletons for the leave list and every balance card while they load', () => {
    state.mode = { list: 'pending', balances: 'pending' }
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    const table = screen.getByRole('table')
    expect(skeletons(table)).toBe(3)
    expect(within(table).queryByText('No leave applications match.')).toBeNull()
    // One placeholder per Leave_Type until the balance arrives.
    expect(skeletons(screen.getByRole('region', { name: 'Leave balances' }))).toBe(4)
  })

  it('replaces the placeholders once the data arrives', () => {
    renderWithProviders(<LeavePage />)
    expect(document.querySelectorAll('[aria-busy="true"]')).toHaveLength(0)
    expect(screen.getByText('No one is on leave this day.')).toBeTruthy()
  })
})

describe('LeavePage error states', () => {
  const cases: { key: Key; title: string; url: string; staff?: boolean }[] = [
    { key: 'roster', title: 'Could not load the roster', url: '/leave' },
    { key: 'calendar', title: 'Could not load the leave calendar', url: '/leave' },
    { key: 'availability', title: 'Could not load availability', url: '/leave' },
    { key: 'balances', title: 'Could not load leave balances', url: '/leave?tab=all' },
    { key: 'balances', title: 'Could not load leave balances', url: '/leave?tab=all', staff: true },
    { key: 'roster', title: 'Could not load the roster', url: '/leave', staff: true },
  ]

  for (const c of cases) {
    it(`retries the ${c.key} query for ${c.staff ? 'staff' : 'managers'}`, async () => {
      me.isManager = !c.staff
      state.mode = { [c.key]: 'error' }
      const user = userEvent.setup()
      renderWithProviders(<LeavePage />, { initialEntries: [c.url] })
      // Only the failing section shows an error; the rest of the page still renders.
      const alert = screen.getByRole('alert')
      expect(within(alert).getByText(c.title)).toBeTruthy()
      await user.click(within(alert).getByRole('button', { name: 'Try again' }))
      expect(state.refetch[c.key]).toHaveBeenCalledTimes(1)
      for (const other of Object.keys(state.refetch)) {
        if (other !== c.key) expect(state.refetch[other]).not.toHaveBeenCalled()
      }
    })
  }

  it('shows one retry per failing section and each retries its own query', async () => {
    state.mode = { roster: 'error', calendar: 'error', summary: 'error' }
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    const alerts = screen.getAllByRole('alert')
    expect(alerts).toHaveLength(3)
    for (const [title, key] of [
      ['Could not load the roster', 'roster'],
      ['Could not load the leave calendar', 'calendar'],
      ['Could not load the leave summary', 'summary'],
    ] as const) {
      const alert = alerts.find((a) => within(a).queryByText(title))
      expect(alert).toBeTruthy()
      await user.click(within(alert as HTMLElement).getByRole('button', { name: 'Try again' }))
      expect(state.refetch[key]).toHaveBeenCalledTimes(1)
    }
  })
})

describe('LeavePage persistence across a reload', () => {
  // Interact, read the resulting URL, unmount, then mount fresh from that URL.
  async function reload(interact: (user: ReturnType<typeof userEvent.setup>) => Promise<void>) {
    const user = userEvent.setup()
    const first = renderWithProviders(<><LeavePage /><LocationProbe /></>, { initialEntries: ['/leave'] })
    await interact(user)
    const url = `/leave${screen.getByTestId('search').textContent ?? ''}`
    first.unmount()
    state.rosterDays = []
    state.calendarRanges = []
    state.availabilityRanges = []
    state.listParams = []
    renderWithProviders(<><LeavePage /><LocationProbe /></>, { initialEntries: [url] })
    return user
  }

  it('restores a manager’s tab and date and queries the restored date from the first render', async () => {
    const picked = addDays(today(), 45)
    const grid = monthGrid(picked)
    const user = await reload(async (u) => {
      fireEvent.change(screen.getByLabelText('Roster date'), { target: { value: picked } })
      await u.click(tab('All Leave'))
    })

    expect(selected()).toBe('All Leave')
    // No request for today's data before the URL is read.
    expect(state.rosterDays.length).toBeGreaterThan(0)
    expect(state.rosterDays.every((d) => d === picked)).toBe(true)
    expect(state.calendarRanges.every(([f, t]) => f === grid.from && t === grid.to)).toBe(true)
    expect(state.availabilityRanges.every(([f, t, on]) => f === grid.from && t === grid.to && on)).toBe(true)
    expect(state.listParams.some((p) => p.per_page !== 100)).toBe(true)

    await user.click(tab('Daily Leave'))
    expect((screen.getByLabelText('Roster date') as HTMLInputElement).value).toBe(picked)
    expect(state.rosterDays.at(-1)).toBe(picked)
  })

  it('restores a date reached with the day-step buttons on the Daily Leave tab', async () => {
    const stepped = addDays(today(), 2)
    await reload(async (u) => {
      await u.click(screen.getByRole('button', { name: 'Next day' }))
      await u.click(screen.getByRole('button', { name: 'Next day' }))
    })
    expect(selected()).toBe('Daily Leave')
    expect((screen.getByLabelText('Roster date') as HTMLInputElement).value).toBe(stepped)
    expect(state.rosterDays.every((d) => d === stepped)).toBe(true)
    expect(screen.getByText(/Daily leave roster/).textContent).not.toMatch(/\(today\)/)
  })

  it('restores the Approvals tab for managers', async () => {
    await reload(async (u) => {
      await u.click(tab('Approvals'))
    })
    expect(selected()).toBe('Approvals')
    expect(within(panel()).getByText('Pending applications (0)')).toBeTruthy()
  })

  it('restores My Leave for staff', async () => {
    me.isManager = false
    await reload(async (u) => {
      await u.click(tab('My Leave'))
    })
    expect(selected()).toBe('My Leave')
    expect(search().get('tab')).toBe('all')
    expect(within(panel()).getByText('My leave applications')).toBeTruthy()
  })
})
