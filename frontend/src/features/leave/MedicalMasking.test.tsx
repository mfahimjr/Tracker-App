// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { UseQueryResult } from '@tanstack/react-query'
import { renderWithProviders } from '../../test/renderWithProviders'
import { today } from '../../lib/format'
import type { CalendarEvent } from '../../api/dashboard'
import type { CalendarLeaveEvent, LeaveDto, LeaveSummary, RosterRow } from '../../api/leaves'
import { CalendarPanel } from '../dashboard/CalendarPanel'
import LeavePage from '../../pages/LeavePage'
import { LeaveMonthCalendar } from './LeaveMonthCalendar'
import { LeaveSummaryPanel } from './LeaveSummaryPanel'
import { TYPE_COLOR } from './meta'

// Spec 11.8, 14.6: the API sends "Away" for another user's Medical leave. The UI must render that
// label as sent and never put "Medical" back through text, colour, tooltips or aria-labels.

const state = vi.hoisted(() => ({
  roster: [] as unknown[],
  dashboard: [] as unknown[],
  manager: false,
  // List rows (My Leave / All Leave and Approvals share useLeaves), the open detail and the summary.
  leaves: [] as unknown[],
  detail: undefined as unknown,
  summary: undefined as unknown,
}))

vi.mock('../../store/useMe', () => ({
  useMe: () => ({ name: 'Wei Ong', email: '', phone: '', role: state.manager ? 'Admin' : 'Staff', isManager: state.manager }),
}))

vi.mock('../../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [] }) }))

vi.mock('../../hooks/useDashboard', async (importOriginal) => ({
  ...(await importOriginal<object>()),
  useCalendar: () => ({ data: state.dashboard, isPending: false, isError: false, isFetching: false }),
}))

vi.mock('../../hooks/useLeaves', async (importOriginal) => {
  const ok = (data: unknown) => ({ data, isPending: false, isError: false, isFetching: false })
  return {
    ...(await importOriginal<object>()),
    useLeaves: () => ok({ data: state.leaves, meta: { current_page: 1, last_page: 1, per_page: 20, total: state.leaves.length } }),
    useLeave: () => ok(state.detail),
    useLeaveRoster: () => ok(state.roster),
    useLeaveBalances: () => ok({ data: [], year: 2030 }),
    useLeaveCalendar: () => ok([]),
    useLeaveAvailability: () => ok({ threshold: 0, days: {}, overlap_groups: [] }),
    useLeaveSummary: () => ok(state.summary),
    useSaveLeave: () => ({ mutateAsync: vi.fn() }),
    useDecideLeave: () => ({ mutate: vi.fn() }),
  }
})

const awayRow = (overrides: Partial<RosterRow> = {}): RosterRow => ({
  id: 9,
  employee: { id: 2, name: 'Siti Noor' },
  type: 'Away',
  period: 'Full',
  from: today(),
  to: today(),
  relief: null,
  status: 'Approved',
  ...overrides,
})

const query = <T,>(data: T) =>
  ({ data, isPending: false, isError: false, isFetching: false, refetch: vi.fn() }) as unknown as UseQueryResult<T>

// Every visible text, title and aria-label inside `el`.
function exposed(el: Element) {
  const attrs = [...el.querySelectorAll('[title], [aria-label]')].flatMap((n) => [n.getAttribute('title'), n.getAttribute('aria-label')])
  return [el.textContent ?? '', ...attrs.filter((a): a is string => !!a)].join(' | ')
}

// The Tag with this exact label, and its background colour.
const tagColor = (el: HTMLElement, label: string) => (within(el).getByText(label) as HTMLElement).getAttribute('style') ?? ''

function resetState() {
  state.roster = []
  state.dashboard = []
  state.manager = false
  state.leaves = []
  state.detail = undefined
  state.summary = { date: today(), roster: [], upcoming: [], balances: { year: 2030, items: [] } } satisfies LeaveSummary
}

describe('Medical masking to "Away"', () => {
  beforeEach(resetState)

  it('gives Away its own colour, so the colour does not reveal Medical', () => {
    expect(TYPE_COLOR.Away).not.toBe(TYPE_COLOR.Medical)
  })

  it('shows "Away" in the Daily Leave roster for another user’s masked Medical leave', () => {
    state.roster = [awayRow()]
    renderWithProviders(<LeavePage />, { role: 'Staff' })
    const table = screen.getByRole('table')
    const row = within(table).getAllByRole('row')[1]
    expect(within(row).getByText('Away')).toBeTruthy()
    expect(tagColor(row, 'Away')).toContain(TYPE_COLOR.Away)
    expect(exposed(table)).not.toMatch(/Medical/)
  })

  it('shows "Away" in the summary lists, today and upcoming', () => {
    const summary: LeaveSummary = {
      date: today(),
      roster: [awayRow()],
      upcoming: [awayRow({ id: 10, from: '2030-03-04', to: '2030-03-05' })],
      balances: { year: 2030, items: [] },
    }
    renderWithProviders(<LeaveSummaryPanel summary={query(summary)} />)
    for (const name of ['On leave today', 'Upcoming leave (next 14 days)']) {
      const region = screen.getByRole('region', { name })
      expect(within(region).getByText('Away')).toBeTruthy()
      expect(tagColor(region, 'Away')).toContain(TYPE_COLOR.Away)
      expect(exposed(region)).not.toMatch(/Medical/)
    }
  })

  it('labels the month calendar chip "Away" in its tooltip and colour', () => {
    const events: CalendarLeaveEvent[] = [
      { id: 5, employee: { id: 2, name: 'Siti Noor' }, type: 'Away', period: 'Full', from: today(), to: today(), status: 'Approved', pending: false },
    ]
    const { container } = renderWithProviders(<LeaveMonthCalendar day={today()} onSelect={() => {}} events={query(events)} />)
    const chip = screen.getByTitle('Siti Noor · Away')
    expect(chip.getAttribute('style')).toContain(TYPE_COLOR.Away)
    // The grid is everything but the legend, which names all types as a key, not as an item.
    const grid = container.querySelector('.grid') as HTMLElement
    expect(exposed(grid)).not.toMatch(/Medical/)
  })

  it('renders the dashboard calendar leave event title as the API sent it', () => {
    state.dashboard = [
      { id: `leave-5-${today()}`, type: 'leave', title: 'Siti Noor · Away', date: today(), leave_id: 5 },
    ] satisfies CalendarEvent[]
    const { container } = renderWithProviders(<CalendarPanel />)
    expect(screen.getByTitle('Leave · Siti Noor · Away')).toBeTruthy()
    expect(exposed(container)).toContain('Siti Noor · Away')
    expect(exposed(container)).not.toMatch(/Medical/)
  })
})

function medical(overrides: Partial<LeaveDto> = {}): LeaveDto {
  return {
    id: 21,
    employee: { id: 2, name: 'Siti Noor' },
    type: 'Medical',
    period: 'Full',
    from: '2030-03-04',
    to: '2030-03-05',
    days: 2,
    reason: 'Fever',
    attachment_name: 'mc-sample.pdf',
    awaiting_document: false,
    relief: null,
    notes: 'Back on Thursday',
    status: 'Pending',
    decided_by: null,
    decided_at: null,
    created_at: null,
    history: [],
    can: { update: false, decide: true, cancel: false },
    ...overrides,
  }
}

// The value cell next to a <dt> label in the leave detail.
const detailValue = (dialog: HTMLElement, label: string) => within(dialog).getByText(label, { selector: 'dt' }).nextElementSibling?.textContent

// Masking is for other Staff only (spec 11.8): Managers and the Applicant see the real type.
describe('Medical type where the viewer may see details', () => {
  beforeEach(resetState)

  it('shows Managers "Medical" in the Upcoming list and on the Approvals card', async () => {
    state.manager = true
    state.summary = {
      date: today(),
      roster: [],
      upcoming: [awayRow({ id: 21, type: 'Medical', from: '2030-03-04', to: '2030-03-05' })],
      balances: { year: 2030, items: [] },
    } satisfies LeaveSummary
    state.leaves = [medical()]
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />)

    const upcoming = screen.getByRole('region', { name: 'Upcoming leave (next 14 days)' })
    expect(within(upcoming).getByText('Medical')).toBeTruthy()
    expect(tagColor(upcoming, 'Medical')).toContain(TYPE_COLOR.Medical)
    expect(within(upcoming).queryByText('Away')).toBeNull()

    await user.click(screen.getByRole('tab', { name: 'Approvals' }))
    const panel = screen.getByRole('tabpanel')
    expect(within(panel).getByText('Siti Noor')).toBeTruthy()
    expect(within(panel).getByText('Medical')).toBeTruthy()
    expect(tagColor(panel, 'Medical')).toContain(TYPE_COLOR.Medical)
    expect(within(panel).queryByText('Away')).toBeNull()
  })

  it('shows the Applicant their own Medical leave in My Leave and in the detail', async () => {
    const own = medical({ employee: { id: 1, name: 'Test User' }, can: { update: true, decide: false, cancel: true } })
    state.leaves = [own]
    state.detail = own
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })

    const row = within(screen.getByRole('table')).getAllByRole('row')[1]
    expect(within(row).getByText('Medical')).toBeTruthy()
    expect(exposed(row)).not.toMatch(/Away/)

    await user.click(within(row).getByRole('button', { name: 'Details' }))
    const dialog = screen.getByRole('dialog', { name: 'Leave application' })
    expect(detailValue(dialog, 'Type')).toBe('Medical · Full day')
    expect(detailValue(dialog, 'Reason')).toBe('Fever')
    expect(detailValue(dialog, 'Attachment')).toBe('mc-sample.pdf')
    expect(detailValue(dialog, 'Notes')).toBe('Back on Thursday')
    expect(exposed(dialog)).not.toMatch(/Away/)
  })

  it('leaves out reason, notes and attachment of another user’s Medical leave when the API omits them (spec 11.4, 11.5)', async () => {
    // The API drops the keys entirely for viewers without detail rights.
    const restricted = medical({ can: { update: false, decide: false, cancel: false } })
    delete restricted.reason
    delete restricted.notes
    delete restricted.attachment_name
    state.leaves = [restricted]
    state.detail = restricted
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })

    await user.click(within(screen.getByRole('table')).getByRole('button', { name: 'Details' }))
    const dialog = screen.getByRole('dialog', { name: 'Leave application' })
    expect(detailValue(dialog, 'Employee')).toBe('Siti Noor')
    expect(detailValue(dialog, 'Reason')).toBe('-')
    expect(detailValue(dialog, 'Attachment')).toBe('none')
    expect(within(dialog).queryByText('Notes', { selector: 'dt' })).toBeNull()
    expect(within(dialog).queryByRole('link')).toBeNull()
    for (const secret of [/Fever/, /mc-sample/, /Back on Thursday/]) expect(exposed(dialog)).not.toMatch(secret)
  })
})
