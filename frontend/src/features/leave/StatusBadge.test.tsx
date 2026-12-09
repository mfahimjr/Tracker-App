// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { UseQueryResult } from '@tanstack/react-query'
import { renderWithProviders } from '../../test/renderWithProviders'
import {
  availabilityApi,
  calendarApi,
  entitlementsApi,
  leavesApi,
  summaryApi,
  type CalendarLeaveEvent,
  type LeaveDto,
  type LeaveStatus,
  type LeaveSummary,
  type RosterRow,
} from '../../api/leaves'
import { usersApi } from '../../api/users'
import { LEAVE_STATUSES } from '../../lib/constants'
import { today } from '../../lib/format'
import LeavePage from '../../pages/LeavePage'
import { LeaveMonthCalendar } from './LeaveMonthCalendar'
import { LeaveSummaryPanel } from './LeaveSummaryPanel'
import { LeaveTable } from './LeaveTable'
import { StatusBadge } from './StatusBadge'

afterEach(() => {
  cleanup()
  vi.restoreAllMocks()
})

// Spec 14.11: every Leave_Status carries a visible text label, not colour alone.
describe('StatusBadge', () => {
  it.each(LEAVE_STATUSES)('renders %s as visible text with a decorative icon', (status) => {
    const { container } = render(<StatusBadge status={status} />)
    const badge = container.firstElementChild!
    expect(badge.textContent).toBe(status)
    expect(badge.querySelector('svg')?.getAttribute('aria-hidden')).toBe('true')
  })

  it('falls back to neutral text for a value outside LEAVE_STATUSES', () => {
    const { container } = render(<StatusBadge status="Archived" />)
    expect(container.textContent).toBe('Archived')
    cleanup()
    const empty = render(<StatusBadge status="" />)
    expect(empty.container.textContent).toBe('Unknown status')
  })
})

const STATUSES = LEAVE_STATUSES as readonly LeaveStatus[]
const NAMES = ['Siti Noor', 'Wei Ong', 'Arif Rahman', 'Mei Tan']

// One application per status, each with its own applicant so rows and cards are easy to find.
const leaves: LeaveDto[] = STATUSES.map((status, i) => ({
  id: i + 1,
  employee: { id: i + 2, name: NAMES[i] },
  type: 'Annual',
  period: 'Full',
  from: '2030-03-04',
  to: '2030-03-05',
  days: 2,
  reason: null,
  attachment_name: null,
  awaiting_document: false,
  relief: null,
  notes: null,
  status,
  decided_by: null,
  decided_at: null,
  created_at: null,
  history: [],
  can: { update: false, decide: false, cancel: false },
}))

const rosterRow = (status: LeaveStatus, i: number): RosterRow => ({
  id: i + 1,
  employee: { id: i + 2, name: NAMES[i] },
  type: 'Annual',
  period: 'Full',
  from: today(),
  to: today(),
  relief: null,
  status,
})

// The real page and hooks, with only the API functions stubbed.
function stubApi(roster: RosterRow[] = []) {
  vi.spyOn(leavesApi, 'list').mockResolvedValue({ data: leaves, meta: { current_page: 1, last_page: 1, per_page: 20, total: leaves.length } })
  vi.spyOn(leavesApi, 'get').mockImplementation(async (id) => leaves.find((l) => l.id === id)!)
  vi.spyOn(leavesApi, 'roster').mockResolvedValue(roster)
  vi.spyOn(leavesApi, 'balances').mockResolvedValue({ data: [], year: 2030 })
  vi.spyOn(calendarApi, 'get').mockResolvedValue([])
  vi.spyOn(availabilityApi, 'get').mockResolvedValue({ threshold: 0, days: {}, overlap_groups: [] })
  vi.spyOn(summaryApi, 'get').mockResolvedValue({ date: today(), roster: [], upcoming: [], balances: { year: 2030, items: [] } })
  vi.spyOn(entitlementsApi, 'get').mockResolvedValue([])
  vi.spyOn(usersApi, 'options').mockResolvedValue([])
}

const query = <T,>(data: T) =>
  ({ data, isPending: false, isError: false, isFetching: false, refetch: vi.fn() }) as unknown as UseQueryResult<T>

// The status text is the badge's own text, with only a decorative icon beside it.
function expectBadge(scope: HTMLElement, status: string) {
  const badge = within(scope).getByText(status, { selector: 'span' })
  expect(badge.textContent).toBe(status)
  expect(badge.querySelector('svg')?.getAttribute('aria-hidden')).toBe('true')
}

describe('Leave status shown as text wherever it appears (spec 14.11)', () => {
  it('labels every status in the All Leave table', () => {
    renderWithProviders(<LeaveTable rows={leaves} loading={false} showApplicant actions={{ onDetails: () => {}, onEdit: () => {}, onCancel: () => {} }} />)
    const rows = within(screen.getByRole('table')).getAllByRole('row').slice(1)
    const statusCol = within(screen.getByRole('table')).getAllByRole('columnheader').findIndex((h) => h.textContent === 'Status')
    STATUSES.forEach((status, i) => {
      const cell = within(rows[i]).getAllByRole('cell')[statusCol]
      expect(cell.textContent).toBe(status)
      expectBadge(cell, status)
    })
  })

  it('labels every status in the leave detail', async () => {
    stubApi()
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })
    // My Leave has no Applicant column, so rows are found in API order.
    await within(screen.getByRole('table')).findAllByRole('button', { name: 'Details' })
    for (const [i, status] of STATUSES.entries()) {
      const row = within(screen.getByRole('table')).getAllByRole('row')[i + 1]
      await user.click(within(row).getByRole('button', { name: 'Details' }))
      const dialog = screen.getByRole('dialog', { name: 'Leave application' })
      const dt = await within(dialog).findByText('Status', { selector: 'dt' })
      expect(dt.nextElementSibling?.textContent).toBe(status)
      await user.keyboard('{Escape}')
      expect(screen.queryByRole('dialog')).toBeNull()
    }
  })

  it('labels every status on the Approvals cards', async () => {
    stubApi()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=approvals'], role: 'Admin' })
    const panel = screen.getByRole('tabpanel')
    for (const [i, status] of STATUSES.entries()) {
      const card = (await within(panel).findByText(NAMES[i])).parentElement!
      expectBadge(card, status)
    }
  })

  it('labels every status in the Managers’ Daily Leave roster', async () => {
    stubApi(STATUSES.map(rosterRow))
    renderWithProviders(<LeavePage />, { role: 'Admin' })
    const table = screen.getByRole('table')
    for (const [i, status] of STATUSES.entries()) {
      const row = (await within(table).findByText(NAMES[i])).closest('tr')!
      expect(within(row).getAllByRole('cell').at(-1)?.textContent).toBe(status)
    }
  })

  // The summary only lists Approved leave plus, for Managers, Pending leave (spec 10.1, 10.2).
  it('labels Pending leave in the summary so it is not read as approved', () => {
    const summary: LeaveSummary = {
      date: today(),
      roster: [rosterRow('Approved', 0), rosterRow('Pending', 1)],
      upcoming: [],
      balances: { year: 2030, items: [] },
    }
    renderWithProviders(<LeaveSummaryPanel summary={query(summary)} />)
    const items = within(screen.getByRole('region', { name: 'On leave today' })).getAllByRole('listitem')
    expectBadge(items[1], 'Pending')
    expect(within(items[0]).queryByText(/Pending|Approved/)).toBeNull()
  })

  // The calendar shows Approved leave and, for Managers, Pending leave (spec 9.3).
  it('marks a pending calendar chip with "(pending)" text, not only a dashed border', () => {
    const events: CalendarLeaveEvent[] = [
      { id: 1, employee: { id: 2, name: 'Siti Noor' }, type: 'Annual', period: 'Full', from: today(), to: today(), status: 'Approved', pending: false },
      { id: 2, employee: { id: 3, name: 'Wei Ong' }, type: 'Annual', period: 'Full', from: today(), to: today(), status: 'Pending', pending: true },
    ]
    renderWithProviders(<LeaveMonthCalendar day={today()} onSelect={() => {}} events={query(events)} />)
    const pending = screen.getByTitle('Wei Ong · Annual (pending)')
    expect(pending.textContent).toBe('Wei Ong (pending)')
    expect(screen.getByTitle('Siti Noor · Annual').textContent).toBe('Siti Noor')
    // Below 768px the chips hide, so the day button names the count.
    expect(screen.getByRole('button', { name: /2 on leave, 1 pending/ })).toBeTruthy()
  })
})
