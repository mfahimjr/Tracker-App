// @vitest-environment jsdom
import type { ReactNode } from 'react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, cleanup, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../api/client'
import { leavesApi, type LeaveDto } from '../api/leaves'
import { FeedbackContext } from '../feedback/context'
import { fmtDate } from '../lib/format'
import { useDecideLeave, useLeaveDecision, useSaveLeave } from './useLeaves'

const leave = (overrides: Partial<LeaveDto> = {}): LeaveDto => ({
  id: 7,
  employee: { id: 2, name: 'Siti Noor' },
  type: 'Annual',
  period: 'Full',
  from: '2030-06-03',
  to: '2030-06-04',
  days: 2,
  awaiting_document: false,
  relief: null,
  status: 'Pending',
  decided_by: null,
  decided_at: null,
  created_at: null,
  can: { update: true, decide: true, cancel: true },
  ...overrides,
})

const input = { type: 'Annual', period: 'Full', from: '2030-06-03', to: '2030-06-04' } as const

// Leave keys plus the dashboard calendar and attendance summary, which show approved leave (spec 14.17).
const KEYS = [['leaves'], ['calendar'], ['attendance-summary']]

let qc: QueryClient
const toast = vi.fn()

function setup<T>(hook: () => T) {
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={qc}>
      <FeedbackContext.Provider value={{ toast, confirm: async () => true }}>{children}</FeedbackContext.Provider>
    </QueryClientProvider>
  )
  return renderHook(hook, { wrapper })
}

const invalidated = (spy: { mock: { calls: unknown[][] } }) => spy.mock.calls.map((c) => (c[0] as { queryKey: unknown[] }).queryKey)

beforeEach(() => {
  qc = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })
  toast.mockReset()
})

afterEach(() => {
  cleanup()
  vi.restoreAllMocks()
})

describe('leave mutations', () => {
  it.each([
    ['submits', undefined, 'create', 'Leave application submitted'],
    ['updates', 7, 'update', 'Leave updated'],
  ] as const)('%s a leave application, refreshes leave data and toasts once', async (_, id, method, message) => {
    const api = vi.spyOn(leavesApi, method).mockResolvedValue(leave())
    const spy = vi.spyOn(qc, 'invalidateQueries')
    const { result } = setup(useSaveLeave)
    await act(() => result.current.mutateAsync({ id, input }))
    expect(api).toHaveBeenCalled()
    expect(invalidated(spy)).toEqual(KEYS)
    expect(toast.mock.calls).toEqual([[message]])
  })

  it.each([
    ['approve', 'Leave approved', undefined],
    ['reject', 'Leave rejected', 'Team is short'],
    ['requestClarification', 'Clarification requested', 'Which project?'],
    ['cancel', 'Leave cancelled', undefined],
  ] as const)('%s refreshes leave data and toasts once', async (action, message, note) => {
    const api = vi.spyOn(leavesApi, action).mockResolvedValue(leave({ staffing_conflicts: [] }))
    const spy = vi.spyOn(qc, 'invalidateQueries')
    for (const hook of [useDecideLeave, useLeaveDecision]) {
      spy.mockClear()
      toast.mockReset()
      const { result } = setup(hook)
      await act(() => result.current.mutateAsync({ id: 7, action, note }))
      expect(invalidated(spy)).toEqual(KEYS)
      expect(toast.mock.calls).toEqual([[message]])
    }
    expect(api).toHaveBeenCalledWith(7, note)
  })

  it('names the staffing conflict dates from the approve response (spec 5.11)', async () => {
    vi.spyOn(leavesApi, 'approve').mockResolvedValue(leave({ status: 'Approved', staffing_conflicts: ['2030-06-04'] }))
    const { result } = setup(useLeaveDecision)
    await act(() => result.current.mutateAsync({ id: 7, action: 'approve' }))
    expect(toast.mock.calls).toEqual([[`Leave approved. Staffing conflict on ${fmtDate('2030-06-04')}.`]])
  })

  it('marks every cached leave query stale, including roster and balances', async () => {
    for (const key of [['leaves', { page: 1 }], ['leaves', 'roster', '2030-06-03'], ['leaves', 'balances', 'me'], ['calendar', 'a', 'b']]) {
      qc.setQueryData(key, {})
    }
    vi.spyOn(leavesApi, 'cancel').mockResolvedValue(leave({ status: 'Cancelled' }))
    const { result } = setup(useDecideLeave)
    await act(() => result.current.mutateAsync({ id: 7, action: 'cancel' }))
    expect(qc.getQueryCache().getAll().every((q) => q.state.isInvalidated)).toBe(true)
  })

  it('does not toast errors the form or panel shows inline, and toasts the rest once', async () => {
    const run = async <V,>(hook: () => { mutateAsync: (v: V) => Promise<unknown> }, vars: V) => {
      toast.mockReset()
      const { result } = setup(hook)
      await act(() => result.current.mutateAsync(vars).catch(() => {}))
      return toast.mock.calls.length
    }
    const invalid = new ApiError(422, 'Invalid', { from: ['Required'] })
    const conflict = new ApiError(409, 'Only pending applications can be decided.')
    const server = new ApiError(500, 'Server error')

    vi.spyOn(leavesApi, 'create').mockRejectedValueOnce(invalid).mockRejectedValueOnce(server)
    expect(await run(useSaveLeave, { input })).toBe(0)
    expect(await run(useSaveLeave, { input })).toBe(1)

    // DecisionPanel shows 409 and 422 beside the form.
    vi.spyOn(leavesApi, 'approve').mockRejectedValueOnce(conflict).mockRejectedValueOnce(invalid).mockRejectedValueOnce(server)
    expect(await run(useLeaveDecision, { id: 7, action: 'approve' as const })).toBe(0)
    expect(await run(useLeaveDecision, { id: 7, action: 'approve' as const })).toBe(0)
    expect(await run(useLeaveDecision, { id: 7, action: 'approve' as const })).toBe(1)

    // CancelLeaveDialog has nowhere to show the reason, so the hook toasts it.
    vi.spyOn(leavesApi, 'cancel').mockRejectedValueOnce(conflict)
    expect(await run(useDecideLeave, { id: 7, action: 'cancel' as const })).toBe(1)
  })
})
