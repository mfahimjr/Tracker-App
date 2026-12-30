// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useLocation, useNavigationType } from 'react-router-dom'
import { renderWithProviders } from '../test/renderWithProviders'
import { addDays, today } from '../lib/format'
import type { CalendarLeaveEvent, LeaveAvailability, LeaveBalance, LeaveDto, LeaveSummary, RosterRow } from '../api/leaves'
import LeavePage from './LeavePage'

const me = vi.hoisted(() => ({ isManager: true, name: 'Daniel Lee' }))
const state = vi.hoisted(() => ({
  leaves: [] as unknown[],
  roster: [] as unknown[],
  calendar: [] as unknown[],
  availability: { threshold: 2, days: {}, overlap_groups: [] } as LeaveAvailability,
  summary: { date: '', roster: [], upcoming: [], balances: { year: 2030, items: [] } } as LeaveSummary,
  summaryError: false,
  refetchSummary: vi.fn(),
  decide: vi.fn(),
  detail: undefined as unknown,
  listParams: [] as Record<string, unknown>[],
  lastPage: 1,
  listError: false,
  refetchList: vi.fn(),
  balances: [] as unknown[],
  balanceUsers: [] as (number | undefined)[],
}))

vi.mock('../store/useMe', () => ({
  useMe: () => ({ name: me.name, email: '', phone: '', role: me.isManager ? 'Admin' : 'Staff', isManager: me.isManager }),
}))

vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [{ id: 1, name: 'Test User' }, { id: 2, name: 'Siti Noor' }] }) }))

vi.mock('../hooks/useLeaves', () => ({
  useLeaves: (params: Record<string, unknown>) => {
    state.listParams.push(params)
    // The Approvals tab's own query (per_page=100) never fails, so its tests are unaffected.
    if (state.listError && params.per_page !== 100) return { data: undefined, isPending: false, isError: true, refetch: state.refetchList }
    const page = Number(params.page ?? 1)
    return { data: { data: state.leaves, meta: { current_page: page, last_page: state.lastPage, per_page: 20, total: state.leaves.length } }, isPending: false, isError: false }
  },
  useLeave: () => ({ data: state.detail, isPending: !state.detail, isError: false }),
  useLeaveRoster: () => ({ data: state.roster, isPending: false, isError: false }),
  useLeaveBalances: (userId?: number) => {
    state.balanceUsers.push(userId)
    return { data: { data: state.balances, year: 2030 }, isPending: false, isError: false }
  },
  useLeaveCalendar: () => ({ data: state.calendar, isPending: false, isError: false, isFetching: false }),
  useLeaveAvailability: () => ({ data: state.availability, isPending: false, isError: false }),
  useLeaveSummary: () =>
    state.summaryError
      ? { data: undefined, isPending: false, isError: true, refetch: state.refetchSummary }
      : { data: state.summary, isPending: false, isError: false },
  useSaveLeave: () => ({ mutateAsync: vi.fn() }),
  useDecideLeave: () => ({ mutate: state.decide }),
  useLeaveDecision: () => ({ mutate: state.decide, isPending: false }),
  decisionMessage: () => 'done',
}))

function leave(overrides: Partial<LeaveDto>): LeaveDto {
  return {
    id: 1,
    employee: { id: 2, name: 'Siti Noor' },
    type: 'Annual',
    period: 'Full',
    from: addDays(today(), 3),
    to: addDays(today(), 4),
    days: 2,
    reason: 'Family trip',
    attachment_name: null,
    awaiting_document: false,
    relief: null,
    notes: null,
    status: 'Pending',
    decided_by: null,
    decided_at: null,
    created_at: null,
    can: { update: false, decide: true, cancel: true },
    ...overrides,
  }
}

const tab = (name: string) => screen.getByRole('tab', { name })

describe('LeavePage', () => {
  beforeEach(() => {
    me.isManager = true
    state.leaves = []
    state.roster = []
    state.calendar = []
    state.availability = { threshold: 2, days: {}, overlap_groups: [] }
    state.summary = { date: today(), roster: [], upcoming: [], balances: { year: 2030, items: [] } }
    state.summaryError = false
    state.refetchSummary.mockReset()
    state.decide.mockReset()
    state.detail = undefined
    state.listParams = []
    state.lastPage = 1
    state.listError = false
    state.refetchList.mockReset()
    state.balances = []
    state.balanceUsers = []
  })

  it('flags pending leave and staffing conflicts in the manager calendar', () => {
    state.calendar = [
      { id: 5, employee: { id: 3, name: 'Wei Ong' }, type: 'Annual', period: 'Full', from: today(), to: today(), status: 'Pending', pending: true },
    ] satisfies CalendarLeaveEvent[]
    state.availability = { threshold: 0, days: { [today()]: { active: 5, approved: 0, pending: 1, conflict: true } }, overlap_groups: [] }
    renderWithProviders(<LeavePage />)
    expect(screen.getByText('Wei Ong (pending)')).toBeTruthy()
    expect(screen.getByRole('button', { name: /staffing conflict/, pressed: true })).toBeTruthy()
    expect(screen.getByText('Conflict')).toBeTruthy()
  })

  it('shows today, upcoming leave and the pending count from the summary', () => {
    state.summary = {
      date: today(),
      roster: [{ id: 9, employee: { id: 2, name: 'Siti Noor' }, type: 'Away', period: 'Full', from: today(), to: today(), relief: null, status: 'Approved' }],
      upcoming: [{ id: 10, employee: { id: 3, name: 'Wei Ong' }, type: 'Annual', period: 'Full', from: addDays(today(), 2), to: addDays(today(), 3), relief: null, status: 'Approved' }],
      balances: { year: 2030, items: [] },
      pending: { count: 4, oldest: [] },
    }
    renderWithProviders(<LeavePage />)
    const todayList = screen.getByRole('region', { name: 'On leave today' })
    expect(within(todayList).getByText('Siti Noor')).toBeTruthy()
    expect(within(todayList).getByText('Away')).toBeTruthy()
    expect(within(screen.getByRole('region', { name: 'Upcoming leave (next 14 days)' })).getByText('Wei Ong')).toBeTruthy()
    expect(within(screen.getByRole('region', { name: 'Pending applications' })).getByText('4')).toBeTruthy()
  })

  it('hides availability and the pending count from staff', () => {
    me.isManager = false
    state.summary = { ...state.summary, pending: undefined }
    renderWithProviders(<LeavePage />)
    expect(screen.queryByText(/Staffing conflicts this month/)).toBeNull()
    expect(screen.queryByRole('region', { name: 'Pending applications' })).toBeNull()
  })

  it('offers a retry when the summary fails to load', async () => {
    state.summaryError = true
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    await user.click(within(screen.getByRole('alert')).getByRole('button', { name: 'Try again' }))
    expect(state.refetchSummary).toHaveBeenCalled()
  })

  it('shows managers Daily Leave, All Leave and Approvals, with Daily Leave selected', () => {
    renderWithProviders(<LeavePage />)
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Daily Leave', 'All Leave', 'Approvals'])
    expect(tab('Daily Leave').getAttribute('aria-selected')).toBe('true')
  })

  it('shows staff Daily Leave and My Leave only, even for an approvals link', () => {
    me.isManager = false
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=approvals'] })
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Daily Leave', 'My Leave'])
    expect(tab('Daily Leave').getAttribute('aria-selected')).toBe('true')
  })

  it('keeps Apply for leave enabled on every tab', async () => {
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    for (const name of ['Daily Leave', 'All Leave', 'Approvals']) {
      await user.click(tab(name))
      expect((screen.getByRole('button', { name: 'Apply for leave' }) as HTMLButtonElement).disabled).toBe(false)
    }
  })

  it('lists who is on leave in the roster', () => {
    state.roster = [{ id: 9, employee: { id: 2, name: 'Siti Noor' }, type: 'Medical', period: 'AM', from: today(), to: today(), relief: null, status: 'Approved' }] satisfies RosterRow[]
    renderWithProviders(<LeavePage />)
    const table = screen.getByRole('table')
    expect(within(table).getByText('Siti Noor')).toBeTruthy()
    expect(within(table).getByText('AM')).toBeTruthy()
  })

  it('shows managers the Requirement 14 columns with a text status label', async () => {
    state.leaves = [leave({ status: 'Approved', relief: { id: 1, name: 'Test User' } })]
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    await user.click(tab('All Leave'))
    const table = screen.getByRole('table')
    expect(within(table).getAllByRole('columnheader').map((h) => h.textContent)).toEqual(
      ['Applicant', 'Type', 'Dates', 'Period', 'Status', 'Relief person', 'Actions'],
    )
    const row = within(table).getAllByRole('row')[1]
    expect(within(row).getByText('Siti Noor')).toBeTruthy()
    expect(within(row).getByText('Approved')).toBeTruthy()
    expect(within(row).getByText('Full day')).toBeTruthy()
    expect(within(row).getByText('Test User')).toBeTruthy()
  })

  it('hides the applicant column from staff and keeps Edit', () => {
    me.isManager = false
    state.leaves = [leave({ can: { update: true, decide: false, cancel: true } })]
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    const table = screen.getByRole('table')
    expect(within(table).queryByText('Applicant')).toBeNull()
    expect(within(table).getByRole('button', { name: 'Edit' })).toBeTruthy()
    expect(screen.queryByLabelText('Filter by applicant')).toBeNull()
  })

  it('sends status, type, period and debounced search filters to the server and resets to page 1', async () => {
    state.lastPage = 3
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    const listCalls = () => state.listParams.filter((p) => p.per_page !== 100)
    await user.click(screen.getByRole('button', { name: 'Next' }))
    expect(listCalls().at(-1)).toMatchObject({ page: 2, per_page: 20 })

    await user.selectOptions(screen.getByLabelText('Filter by status'), 'Rejected')
    await user.selectOptions(screen.getByLabelText('Filter by type'), 'Medical')
    expect(listCalls().at(-1)).toMatchObject({ status: 'Rejected', type: 'Medical', page: 1 })

    await user.type(screen.getByLabelText('Search leave'), 'trip')
    // Debounced: the keystrokes have not reached the query yet.
    expect(listCalls().at(-1)?.search).toBeUndefined()
    await waitFor(() => expect(listCalls().at(-1)).toMatchObject({ search: 'trip', page: 1 }))

    // Period filter (spec 14.9) also starts again from page 1.
    await user.click(screen.getByRole('button', { name: 'Next' }))
    expect(listCalls().at(-1)).toMatchObject({ page: 2 })
    await user.selectOptions(screen.getByLabelText('Filter by period'), 'AM')
    expect(listCalls().at(-1)).toMatchObject({ period: 'AM', status: 'Rejected', type: 'Medical', page: 1 })
  })

  it('shows the balance per type, with no cap for Unpaid, and switches to the filtered applicant', async () => {
    state.balances = [
      { type: 'Annual', entitled: 14, used: 3, pending: 2, remaining: 9 },
      { type: 'Unpaid', entitled: null, used: 1, pending: 0, remaining: null },
    ] satisfies LeaveBalance[]
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    const balances = screen.getByRole('region', { name: 'Leave balances' })
    expect(within(balances).getByText('My balance · 2030')).toBeTruthy()
    expect(within(balances).getByText('14 days')).toBeTruthy()
    expect(within(balances).getByText('9 days')).toBeTruthy()
    expect(within(balances).getAllByText('No cap')).toHaveLength(2)
    expect(state.balanceUsers.at(-1)).toBeUndefined()

    await user.selectOptions(screen.getByLabelText('Filter by applicant'), 'Siti Noor')
    expect(state.balanceUsers.at(-1)).toBe(2)
    expect(state.listParams.filter((p) => p.per_page !== 100).at(-1)).toMatchObject({ user_id: 2 })
    expect(within(screen.getByRole('region', { name: 'Leave balances' })).getByText('Siti Noor’s balance · 2030')).toBeTruthy()
  })

  it('offers a retry when the leave list fails to load', async () => {
    state.listError = true
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    await user.click(within(screen.getByRole('alert')).getByRole('button', { name: 'Try again' }))
    expect(state.refetchList).toHaveBeenCalled()
  })

  it('loads Pending applications within the per_page cap and decides them through the panel', async () => {
    state.leaves = [leave({ id: 1 })]
    state.detail = leave({ id: 1, overlaps: [{ leave_id: 2, employee: 'Wei Ong', from: addDays(today(), 3), to: addDays(today(), 3) }] })
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=approvals'] })
    expect(state.listParams).toContainEqual({ status: 'Pending', per_page: 100 })
    await user.click(screen.getByRole('button', { name: 'Reject' }))
    const detail = screen.getByRole('dialog', { name: 'Leave application' })
    expect(within(detail).getByText(/Wei Ong/)).toBeTruthy()
    // The Reject button preselects that action, which needs a note.
    expect((within(detail).getByRole('radio', { name: 'Reject' }) as HTMLInputElement).checked).toBe(true)
    await user.click(within(detail).getByRole('radio', { name: 'Approve' }))
    await user.click(within(detail).getByRole('button', { name: 'Approve' }))
    expect(state.decide).toHaveBeenCalledWith({ id: 1, action: 'approve', note: undefined }, expect.anything())
  })

  it('does not offer decisions on a manager’s own application', () => {
    state.leaves = [leave({ can: { update: true, decide: false, cancel: true } })]
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=approvals'] })
    expect(screen.queryByRole('button', { name: 'Approve' })).toBeNull()
    expect(screen.getByText(/Another manager decides it/)).toBeTruthy()
  })

  it('keeps the roster date after switching to the other tab and back', async () => {
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)
    const picked = addDays(today(), 10)
    fireEvent.change(screen.getByLabelText('Roster date'), { target: { value: picked } })
    await user.click(tab('All Leave'))
    await user.click(tab('Daily Leave'))
    expect((screen.getByLabelText('Roster date') as HTMLInputElement).value).toBe(picked)
  })

  it('falls back to Daily Leave for an unknown ?tab= value', () => {
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=bogus'] })
    expect(tab('Daily Leave').getAttribute('aria-selected')).toBe('true')
  })

  it('restores the tab and roster date from the URL after a reload', async () => {
    const picked = addDays(today(), 10)
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: [`/leave?tab=all&date=${picked}`] })
    expect(tab('All Leave').getAttribute('aria-selected')).toBe('true')
    await user.click(tab('Daily Leave'))
    expect((screen.getByLabelText('Roster date') as HTMLInputElement).value).toBe(picked)
  })

  it('falls back to today for a missing or invalid ?date= value', () => {
    for (const date of ['2030-02-30', 'tomorrow']) {
      const { unmount } = renderWithProviders(<LeavePage />, { initialEntries: [`/leave?date=${date}`] })
      expect((screen.getByLabelText('Roster date') as HTMLInputElement).value).toBe(today())
      unmount()
    }
  })

  it('steps the date in place, keeping other query params', async () => {
    const start = addDays(today(), 5)
    const user = userEvent.setup()
    renderWithProviders(<><LeavePage /><LocationProbe /></>, { initialEntries: [`/leave?date=${start}&ref=cal`] })
    await user.click(screen.getByRole('button', { name: 'Next day' }))
    const params = new URLSearchParams(screen.getByTestId('search').textContent ?? '')
    expect(params.get('date')).toBe(addDays(start, 1))
    expect(params.get('ref')).toBe('cal')
    expect(screen.getByTestId('nav').textContent).toBe('REPLACE')
    await user.click(tab('All Leave'))
    expect(new URLSearchParams(screen.getByTestId('search').textContent ?? '').get('date')).toBe(addDays(start, 1))
  })
})

function LocationProbe() {
  const location = useLocation()
  return (
    <>
      <output data-testid="search">{location.search}</output>
      <output data-testid="nav">{useNavigationType()}</output>
    </>
  )
}
