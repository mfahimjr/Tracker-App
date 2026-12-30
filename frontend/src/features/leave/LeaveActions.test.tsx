// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import { addDays, today } from '../../lib/format'
import type { LeaveDto } from '../../api/leaves'
import LeavePage from '../../pages/LeavePage'
import { CancelLeaveDialog } from './CancelLeaveDialog'
import { LeaveTable } from './LeaveTable'
import { canCancelLeave, canEditLeave } from './leaveActions'
import { dateRange } from './meta'

const state = vi.hoisted(() => ({ leaves: [] as unknown[], detail: undefined as unknown, decide: vi.fn() }))

vi.mock('../../store/useMe', () => ({
  useMe: () => ({ name: 'Test User', email: '', phone: '', role: 'Staff', isManager: false }),
}))
vi.mock('../../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [] }) }))
vi.mock('../../hooks/useLeaves', () => ({
  useLeaves: () => ({ data: { data: state.leaves, meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }, isPending: false, isError: false }),
  useLeave: () => ({ data: state.detail, isPending: !state.detail, isError: false }),
  useLeaveRoster: () => ({ data: [], isPending: false, isError: false }),
  useLeaveBalances: () => ({ data: { data: [], year: 2030 }, isPending: false, isError: false }),
  useLeaveCalendar: () => ({ data: [], isPending: false, isError: false, isFetching: false }),
  useLeaveAvailability: () => ({ data: undefined, isPending: false, isError: false }),
  useLeaveSummary: () => ({ data: undefined, isPending: true, isError: false }),
  useSaveLeave: () => ({ mutateAsync: vi.fn() }),
  useDecideLeave: () => ({ mutate: state.decide, isPending: false }),
  decisionMessage: () => 'Leave cancelled',
}))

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
    ...overrides,
  }
}

beforeEach(() => {
  state.leaves = []
  state.detail = undefined
  state.decide.mockReset()
})

describe('canEditLeave / canCancelLeave', () => {
  it('requires the backend flag as well as an open status', () => {
    expect(canEditLeave(leave())).toBe(true)
    expect(canEditLeave(leave({ can: { update: false, decide: false, cancel: true } }))).toBe(false)
    expect(canEditLeave(leave({ status: 'Approved' }))).toBe(false)

    expect(canCancelLeave(leave())).toBe(true)
    expect(canCancelLeave(leave({ can: { update: true, decide: false, cancel: false } }))).toBe(false)
    expect(canCancelLeave(leave({ status: 'Rejected' }))).toBe(false)
    expect(canCancelLeave(leave({ status: 'Cancelled' }))).toBe(false)
  })

  it('allows cancelling Approved leave until its end date has passed (spec 4.2, 4.6)', () => {
    const on = '2030-05-10'
    expect(canCancelLeave(leave({ status: 'Approved', from: '2030-05-08', to: '2030-05-10' }), on)).toBe(true)
    expect(canCancelLeave(leave({ status: 'Approved', from: '2030-05-08', to: '2030-05-09' }), on)).toBe(false)
  })
})

describe('LeaveTable actions', () => {
  const noop = { onDetails: vi.fn(), onEdit: vi.fn(), onCancel: vi.fn() }

  it('shows Edit and Cancel only where the row allows them', () => {
    render(
      <LeaveTable
        loading={false}
        showApplicant={false}
        actions={noop}
        rows={[
          leave({ id: 1 }),
          leave({ id: 2, status: 'Approved', can: { update: true, decide: false, cancel: true } }),
          leave({ id: 3, can: { update: false, decide: false, cancel: false } }),
        ]}
      />,
    )
    const [, pending, approved, other] = screen.getAllByRole('row')
    expect(within(pending).getByRole('button', { name: 'Edit' })).toBeTruthy()
    expect(within(pending).getByRole('button', { name: 'Cancel' })).toBeTruthy()
    expect(within(approved).queryByRole('button', { name: 'Edit' })).toBeNull()
    expect(within(approved).getByRole('button', { name: 'Cancel' })).toBeTruthy()
    expect(within(other).queryByRole('button', { name: 'Edit' })).toBeNull()
    expect(within(other).queryByRole('button', { name: 'Cancel' })).toBeNull()
  })
})

describe('CancelLeaveDialog', () => {
  it('shows the type and dates and sends the trimmed note only on confirm', async () => {
    const l = leave()
    const onConfirm = vi.fn()
    const onClose = vi.fn()
    const user = userEvent.setup()
    render(<CancelLeaveDialog leave={l} onConfirm={onConfirm} onClose={onClose} />)
    const dialog = screen.getByRole('dialog', { name: 'Cancel leave application' })
    expect(within(dialog).getByText('Annual')).toBeTruthy()
    expect(within(dialog).getByText(dateRange(l.from, l.to))).toBeTruthy()

    await user.click(within(dialog).getByRole('button', { name: 'Keep' }))
    expect(onClose).toHaveBeenCalled()
    expect(onConfirm).not.toHaveBeenCalled()

    await user.type(within(dialog).getByLabelText('Note (optional)'), '  Plans changed  ')
    await user.click(within(dialog).getByRole('button', { name: 'Cancel leave' }))
    expect(onConfirm).toHaveBeenCalledWith('Plans changed')
  })

  it('sends no note when the field is left blank', async () => {
    const onConfirm = vi.fn()
    const user = userEvent.setup()
    render(<CancelLeaveDialog leave={leave()} onConfirm={onConfirm} onClose={vi.fn()} />)
    await user.click(screen.getByRole('button', { name: 'Cancel leave' }))
    expect(onConfirm).toHaveBeenCalledWith(undefined)
  })
})

describe('LeavePage cancel flow', () => {
  it('asks for confirmation before calling the backend from the list (spec 14.18)', async () => {
    state.leaves = [leave()]
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    await user.click(within(screen.getByRole('table')).getByRole('button', { name: 'Cancel' }))
    expect(state.decide).not.toHaveBeenCalled()

    const dialog = screen.getByRole('dialog', { name: 'Cancel leave application' })
    await user.click(within(dialog).getByRole('button', { name: 'Keep' }))
    expect(screen.queryByRole('dialog', { name: 'Cancel leave application' })).toBeNull()
    expect(state.decide).not.toHaveBeenCalled()

    await user.click(within(screen.getByRole('table')).getByRole('button', { name: 'Cancel' }))
    await user.type(screen.getByLabelText('Note (optional)'), 'No longer needed')
    await user.click(screen.getByRole('button', { name: 'Cancel leave' }))
    expect(state.decide).toHaveBeenCalledWith({ id: 7, action: 'cancel', note: 'No longer needed' }, expect.anything())
  })

  it('offers Edit and Cancel leave in the detail view when allowed', async () => {
    state.leaves = [leave()]
    state.detail = leave()
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    await user.click(screen.getByRole('button', { name: 'Details' }))
    const detail = screen.getByRole('dialog', { name: 'Leave application' })
    expect(within(detail).getByRole('button', { name: 'Edit' })).toBeTruthy()
    await user.click(within(detail).getByRole('button', { name: 'Cancel leave' }))
    expect(screen.queryByRole('dialog', { name: 'Leave application' })).toBeNull()
    expect(screen.getByRole('dialog', { name: 'Cancel leave application' })).toBeTruthy()
    expect(state.decide).not.toHaveBeenCalled()
  })

  it('hides both actions in the detail view for a closed application', async () => {
    state.leaves = [leave({ status: 'Rejected' })]
    state.detail = leave({ status: 'Rejected' })
    const user = userEvent.setup()
    renderWithProviders(<LeavePage />, { initialEntries: ['/leave?tab=all'] })
    await user.click(screen.getByRole('button', { name: 'Details' }))
    const detail = screen.getByRole('dialog', { name: 'Leave application' })
    expect(within(detail).queryByRole('button', { name: 'Edit' })).toBeNull()
    expect(within(detail).queryByRole('button', { name: 'Cancel leave' })).toBeNull()
  })
})
