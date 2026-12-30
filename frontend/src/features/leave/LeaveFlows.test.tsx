// @vitest-environment jsdom
// Gaps left by LeaveForm, DecisionPanel and LeaveActions tests (spec 14.12-14.14, 14.18, 16.9):
// every server error key on its own field, client date checks, keyboard decisions, and the
// cancel and role flows on the real page with only the API layer stubbed.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import { ApiError } from '../../api/client'
import {
  availabilityApi,
  calendarApi,
  entitlementsApi,
  leavesApi,
  summaryApi,
  type LeaveDto,
  type LeaveInput,
} from '../../api/leaves'
import { usersApi } from '../../api/users'
import { addDays, today } from '../../lib/format'
import LeavePage from '../../pages/LeavePage'
import { DecisionPanel } from './DecisionPanel'
import { LeaveForm } from './LeaveForm'

afterEach(() => vi.restoreAllMocks())

const people = [
  { id: 1, name: 'Test User' },
  { id: 2, name: 'Siti Noor' },
  { id: 3, name: 'Wei Ong' },
]

function leave(overrides: Partial<LeaveDto> = {}): LeaveDto {
  return {
    id: 7,
    employee: { id: 1, name: 'Test User' },
    type: 'Annual',
    period: 'Full',
    from: addDays(today(), 3),
    to: addDays(today(), 4),
    days: 2,
    reason: 'Trip',
    attachment_name: null,
    awaiting_document: false,
    relief: null,
    notes: null,
    status: 'Pending',
    decided_by: null,
    decided_at: null,
    created_at: null,
    history: [],
    can: { update: true, decide: false, cancel: true },
    overlaps: [],
    staffing_conflicts: [],
    relief_conflict: false,
    ...overrides,
  }
}

function renderForm(props: Partial<Parameters<typeof LeaveForm>[0]> = {}) {
  const onSubmit = vi.fn<(input: LeaveInput) => Promise<void>>().mockResolvedValue(undefined)
  renderWithProviders(
    <LeaveForm isManager currentUser={people[0]} people={people} onSubmit={onSubmit} onClose={() => {}} {...props} />,
  )
  return { onSubmit, user: userEvent.setup() }
}

// The text of everything a control's aria-describedby points at (hint and error).
function describedText(label: string) {
  const el = screen.getByLabelText(label)
  expect(el.getAttribute('aria-invalid')).toBe('true')
  return (el.getAttribute('aria-describedby') ?? '')
    .split(' ')
    .map((id) => document.getElementById(id)?.textContent ?? '')
    .join(' ')
}

describe('LeaveForm field errors (spec 14.12)', () => {
  it('puts every server error key under its own field, with nothing left over at the top', async () => {
    const messages: Record<string, [label: string, message: string]> = {
      user_id: ['Applicant', 'The selected applicant is not active.'],
      // Balance rule (spec 8.11) and Overlap (spec 9.1) come back on type and from.
      type: ['Leave type', 'Only 2 Annual leave day(s) remain for 2030.'],
      from: ['Start date', 'You already have leave on 4 Mar 2030.'],
      to: ['End date', 'The end date must be in the same year.'],
      period: ['Period', 'AM or PM leave must be a single day.'],
      reason: ['Reason', 'The reason may not be greater than 1000 characters.'],
      attachment: ['Supporting attachment (optional)', 'The attachment failed to upload.'],
      relief_user_id: ['Relief person (optional)', 'The relief person cannot be the applicant.'],
      notes: ['Notes (optional)', 'The notes may not be greater than 1000 characters.'],
    }
    const { user, onSubmit } = renderForm()
    onSubmit.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', Object.fromEntries(Object.entries(messages).map(([k, [, m]]) => [k, [m]]))),
    )
    await user.click(screen.getByRole('button', { name: 'Submit' }))

    for (const [label, message] of Object.values(messages)) {
      expect(describedText(label)).toContain(message)
    }
    // One alert per field and no general banner repeating them.
    expect(screen.getAllByRole('alert')).toHaveLength(Object.keys(messages).length)
    expect(screen.queryByText('The given data was invalid.')).toBeNull()
  })

  it('blocks submission when the end date is before the start date', async () => {
    // An application whose stored dates are reversed cannot be saved as it is.
    const { user, onSubmit } = renderForm({ leave: leave({ from: '2030-03-06', to: '2030-03-04' }) })
    await user.click(screen.getByRole('button', { name: 'Save' }))
    expect(describedText('End date')).toContain('The end date cannot be before the start date.')
    expect(onSubmit).not.toHaveBeenCalled()
  })

  it('pulls an earlier end date back to the start date, and blocks a missing start date', async () => {
    const { user, onSubmit } = renderForm()
    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2030-03-04' } })
    fireEvent.change(screen.getByLabelText('End date'), { target: { value: '2030-03-01' } })
    expect((screen.getByLabelText('End date') as HTMLInputElement).value).toBe('2030-03-04')

    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '' } })
    await user.click(screen.getByRole('button', { name: 'Submit' }))
    expect(describedText('Start date')).toContain('Choose the start date.')
    expect(onSubmit).not.toHaveBeenCalled()
  })
})

describe('DecisionPanel (spec 14.14)', () => {
  const managerView = () => leave({ employee: { id: 2, name: 'Siti Noor' }, can: { update: false, decide: true, cancel: true } })

  it('does not send a clarification request with a whitespace-only question', async () => {
    const ask = vi.spyOn(leavesApi, 'requestClarification').mockResolvedValue(managerView())
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={managerView()} initialAction="requestClarification" />)
    const send = screen.getByRole('button', { name: 'Send question' }) as HTMLButtonElement

    await user.type(screen.getByLabelText('Question (required)'), '   ')
    expect(send.disabled).toBe(true)
    await user.click(send)
    expect(ask).not.toHaveBeenCalled()

    await user.type(screen.getByLabelText('Question (required)'), 'Which project covers you?')
    expect(send.disabled).toBe(false)
    await user.click(send)
    expect(ask).toHaveBeenCalledWith(7, 'Which project covers you?')
  })

  it('can be operated by keyboard alone (spec 14.21)', async () => {
    const reject = vi.spyOn(leavesApi, 'reject').mockResolvedValue(managerView())
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={managerView()} />)

    await user.tab()
    expect(document.activeElement).toBe(screen.getByRole('radio', { name: 'Approve' }))
    await user.keyboard('{ArrowRight}')
    expect((screen.getByRole('radio', { name: 'Reject' }) as HTMLInputElement).checked).toBe(true)

    await user.tab()
    expect(document.activeElement).toBe(screen.getByLabelText(/Reason/))
    await user.keyboard('Team is short')
    await user.tab()
    expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Reject' }))
    await user.keyboard('{Enter}')
    expect(reject).toHaveBeenCalledWith(7, 'Team is short')
  })
})

// The real page and hooks, with only the API functions stubbed.
function stubApi(rows: LeaveDto[], detail?: LeaveDto) {
  vi.spyOn(leavesApi, 'list').mockResolvedValue({ data: rows, meta: { current_page: 1, last_page: 1, per_page: 20, total: rows.length } })
  vi.spyOn(leavesApi, 'get').mockResolvedValue(detail ?? rows[0])
  vi.spyOn(leavesApi, 'roster').mockResolvedValue([])
  vi.spyOn(leavesApi, 'balances').mockResolvedValue({ data: [], year: 2030 })
  vi.spyOn(calendarApi, 'get').mockResolvedValue([])
  vi.spyOn(availabilityApi, 'get').mockResolvedValue({ threshold: 0, days: {}, overlap_groups: [] })
  vi.spyOn(summaryApi, 'get').mockResolvedValue({ date: today(), roster: [], upcoming: [], balances: { year: 2030, items: [] } })
  vi.spyOn(entitlementsApi, 'get').mockResolvedValue([])
  vi.spyOn(usersApi, 'options').mockResolvedValue(people)
  return vi.spyOn(leavesApi, 'cancel').mockResolvedValue(leave({ status: 'Cancelled' }))
}

const table = () => within(screen.getByRole('table'))
const rowOf = async (type: string) => (await table().findByText(type)).closest('tr') as HTMLElement

describe('LeavePage role-based actions (spec 14.13, 14.14, 16.9)', () => {
  // A flag set by mistake must not give Staff the decision panel either.
  const pending = leave({ can: { update: true, decide: true, cancel: true } })

  it('gives Staff no Approvals tab and no decision panel', async () => {
    stubApi([pending])
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })
    expect(screen.queryByRole('tab', { name: 'Approvals' })).toBeNull()

    await user.click(within(await rowOf('Annual')).getByRole('button', { name: 'Details' }))
    const detail = screen.getByRole('dialog', { name: 'Leave application' })
    expect(await within(detail).findByRole('button', { name: 'Edit' })).toBeTruthy()
    expect(within(detail).queryByRole('heading', { name: 'Decision' })).toBeNull()
    expect(within(detail).queryByRole('radio')).toBeNull()
  })

  it('gives a Manager the decision panel on someone else’s Pending application', async () => {
    stubApi([{ ...pending, employee: { id: 2, name: 'Siti Noor' } }])
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Admin' })
    expect(screen.getByRole('tab', { name: 'Approvals' })).toBeTruthy()

    await user.click(within(await rowOf('Annual')).getByRole('button', { name: 'Details' }))
    const detail = screen.getByRole('dialog', { name: 'Leave application' })
    expect(await within(detail).findByRole('heading', { name: 'Decision' })).toBeTruthy()
    expect(within(detail).getByRole('radio', { name: 'Reject' })).toBeTruthy()
  })

  it('shows Edit only on Pending, and Cancel on Approved leave only until it has ended', async () => {
    stubApi([
      leave({ id: 1, type: 'Annual' }),
      leave({ id: 2, type: 'Medical', status: 'Approved', from: addDays(today(), -2), to: today() }),
      leave({ id: 3, type: 'Unpaid', status: 'Approved', from: addDays(today(), -3), to: addDays(today(), -1) }),
      leave({ id: 4, type: 'Replacement', status: 'Rejected' }),
    ])
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })
    const actions = async (type: string) =>
      within(await rowOf(type)).getAllByRole('button').map((b) => b.textContent)

    expect(await actions('Annual')).toEqual(['Details', 'Edit', 'Cancel'])
    expect(await actions('Medical')).toEqual(['Details', 'Cancel'])
    expect(await actions('Unpaid')).toEqual(['Details'])
    expect(await actions('Replacement')).toEqual(['Details'])
  })
})

describe('LeavePage cancel confirmation (spec 14.18)', () => {
  it('cancels nothing on Escape or Keep, and sends the note to the API after confirmation', async () => {
    const cancel = stubApi([leave()])
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'], role: 'Staff' })
    const openCancel = async () => user.click(within(await rowOf('Annual')).getByRole('button', { name: 'Cancel' }))
    const dialog = () => screen.queryByRole('dialog', { name: 'Cancel leave application' })

    await openCancel()
    expect(dialog()).toBeTruthy()
    await user.keyboard('{Escape}')
    expect(dialog()).toBeNull()

    await openCancel()
    await user.click(within(dialog()!).getByRole('button', { name: 'Keep' }))
    expect(dialog()).toBeNull()
    expect(cancel).not.toHaveBeenCalled()

    await openCancel()
    await user.type(within(dialog()!).getByLabelText('Note (optional)'), 'Plans changed')
    await user.click(within(dialog()!).getByRole('button', { name: 'Cancel leave' }))
    expect(cancel).toHaveBeenCalledTimes(1)
    expect(cancel).toHaveBeenCalledWith(7, 'Plans changed')
    expect(await screen.findByText('Leave cancelled')).toBeTruthy()
    await waitFor(() => expect(dialog()).toBeNull())
  })
})
