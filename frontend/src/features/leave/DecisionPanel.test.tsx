// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderWithProviders } from '../../test/renderWithProviders'
import { ApiError } from '../../api/client'
import { leavesApi, type LeaveDto } from '../../api/leaves'
import { fmtDate } from '../../lib/format'
import { DecisionPanel } from './DecisionPanel'
import { showDecisionPanel } from './leaveActions'

function leave(overrides: Partial<LeaveDto> = {}): LeaveDto {
  return {
    id: 7,
    employee: { id: 2, name: 'Siti Noor' },
    type: 'Annual',
    period: 'Full',
    from: '2030-06-03',
    to: '2030-06-04',
    days: 2,
    reason: 'Trip',
    attachment_name: null,
    awaiting_document: false,
    relief: { id: 4, name: 'Aminah' },
    notes: null,
    status: 'Pending',
    decided_by: null,
    decided_at: null,
    created_at: null,
    history: [],
    can: { update: false, decide: true, cancel: true },
    overlaps: [],
    staffing_conflicts: [],
    relief_conflict: false,
    ...overrides,
  }
}

afterEach(() => vi.restoreAllMocks())

describe('showDecisionPanel', () => {
  it('shows the panel only to a Manager who may decide a Pending application (spec 14.14, 5.8, 5.9)', () => {
    expect(showDecisionPanel(leave(), true)).toBe(true)
    // Staff never get it, even if a flag were set.
    expect(showDecisionPanel(leave(), false)).toBe(false)
    // The Manager's own application: LeaveRequestPolicy::decide returns false.
    expect(showDecisionPanel(leave({ can: { update: true, decide: false, cancel: true } }), true)).toBe(false)
    expect(showDecisionPanel(leave({ status: 'Approved' }), true)).toBe(false)
  })
})

describe('DecisionPanel', () => {
  it('requires a note to reject or request clarification, but not to approve', async () => {
    const reject = vi.spyOn(leavesApi, 'reject').mockResolvedValue(leave({ status: 'Rejected' }))
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={leave()} />)
    expect((screen.getByRole('button', { name: 'Approve' }) as HTMLButtonElement).disabled).toBe(false)

    await user.click(screen.getByRole('radio', { name: 'Reject' }))
    const submit = screen.getByRole('button', { name: 'Reject' }) as HTMLButtonElement
    expect(submit.disabled).toBe(true)
    expect(screen.getByText('Enter a reason to reject this application.')).toBeTruthy()

    await user.click(screen.getByRole('radio', { name: 'Request clarification' }))
    expect((screen.getByRole('button', { name: 'Send question' }) as HTMLButtonElement).disabled).toBe(true)
    expect(screen.getByText('Enter your question for the applicant.')).toBeTruthy()

    await user.click(screen.getByRole('radio', { name: 'Reject' }))
    // Whitespace alone does not count as a note.
    await user.type(screen.getByLabelText(/Reason/), '   ')
    expect(submit.disabled).toBe(true)
    await user.type(screen.getByLabelText(/Reason/), 'Team is short')
    expect(submit.disabled).toBe(false)
    await user.click(submit)
    expect(reject).toHaveBeenCalledWith(7, 'Team is short')
  })

  it('shows overlap, staffing and relief warnings with text labels', () => {
    renderWithProviders(
      <DecisionPanel
        leave={leave({
          overlaps: [{ leave_id: 9, employee: 'Wei Ong', from: '2030-06-04', to: '2030-06-04' }],
          staffing_conflicts: ['2030-06-04'],
          relief_conflict: true,
        })}
      />,
    )
    const warnings = within(screen.getByRole('list', { name: 'Decision warnings' }))
    expect(warnings.getByText('Overlap:').parentElement?.textContent).toContain(`Wei Ong, ${fmtDate('2030-06-04')}`)
    expect(warnings.getByText('Staffing conflict:').parentElement?.textContent).toContain(fmtDate('2030-06-04'))
    expect(warnings.getByText('Relief conflict:').parentElement?.textContent).toContain('Aminah')
    expect(warnings.queryByText('No overlaps or staffing conflicts')).toBeNull()
  })

  it('names the staffing conflict dates in the approval toast (spec 5.11)', async () => {
    // The approve response carries staffing_conflicts computed after the decision; it wins over the show prediction.
    const approved = leave({ status: 'Approved', overlaps: undefined, staffing_conflicts: ['2030-06-04'], relief_conflict: undefined })
    const approve = vi.spyOn(leavesApi, 'approve').mockResolvedValue(approved)
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={leave({ staffing_conflicts: [] })} />)
    await user.click(screen.getByRole('button', { name: 'Approve' }))
    expect(approve).toHaveBeenCalledWith(7, undefined)
    expect(await screen.findByText(`Leave approved. Staffing conflict on ${fmtDate('2030-06-04')}.`)).toBeTruthy()
  })

  it('maps a 422 note error to the field', async () => {
    vi.spyOn(leavesApi, 'reject').mockRejectedValue(new ApiError(422, 'Invalid', { note: ['The note may not be greater than 1000 characters.'] }))
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={leave()} initialAction="reject" />)
    await user.type(screen.getByLabelText(/Reason/), 'No')
    await user.click(screen.getByRole('button', { name: 'Reject' }))
    expect(await screen.findByText('The note may not be greater than 1000 characters.')).toBeTruthy()
    expect(screen.getByLabelText(/Reason/).getAttribute('aria-invalid')).toBe('true')
  })

  it('tells the user to refresh when another Manager decided first (409)', async () => {
    vi.spyOn(leavesApi, 'approve').mockRejectedValue(new ApiError(409, 'Only pending applications can be decided.'))
    const onRefresh = vi.fn()
    const user = userEvent.setup()
    renderWithProviders(<DecisionPanel leave={leave()} onRefresh={onRefresh} />)
    await user.click(screen.getByRole('button', { name: 'Approve' }))
    const alert = await screen.findByRole('alert')
    expect(alert.textContent).toContain('already decided')
    expect(alert.textContent).toContain('Refresh')
    await user.click(within(alert).getByRole('button', { name: 'Refresh' }))
    expect(onRefresh).toHaveBeenCalled()
  })
})
