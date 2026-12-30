import { keepPreviousData, useQuery } from '@tanstack/react-query'
import {
  availabilityApi,
  calendarApi,
  entitlementsApi,
  leavesApi,
  summaryApi,
  type EntitlementInput,
  type LeaveDto,
  type LeaveInput,
  type LeaveParams,
} from '../api/leaves'
import { fmtDate } from '../lib/format'
import { useApiMutation } from './useApiMutation'

// Every leave query key starts with 'leaves' (list, detail, roster, balances, calendar,
// availability, summary), so one prefix refreshes them all. Approved leave also shows on the
// dashboard calendar (['calendar', from, to]) and in the attendance summary's team.on_leave
// (['attendance-summary']), which the Dashboard and Attendance pages read (spec 14.17).
// Entitlements are keyed ['leaves', 'entitlements', year] for the same reason: used and pending change.
const INVALIDATE = ['leaves', 'calendar', 'attendance-summary']

export const useLeaves = (params: LeaveParams) =>
  useQuery({ queryKey: ['leaves', params], queryFn: () => leavesApi.list(params), placeholderData: keepPreviousData })

export const useLeave = (id: number | null) =>
  useQuery({ queryKey: ['leaves', 'detail', id], queryFn: () => leavesApi.get(id!), enabled: id !== null })

export const useLeaveRoster = (date: string) =>
  useQuery({ queryKey: ['leaves', 'roster', date], queryFn: () => leavesApi.roster(date) })

export const useLeaveBalances = (userId?: number) =>
  useQuery({ queryKey: ['leaves', 'balances', userId ?? 'me'], queryFn: () => leavesApi.balances(userId) })

// Previous data stays on screen while the month changes, instead of flashing skeletons.
export const useLeaveCalendar = (from: string, to: string) =>
  useQuery({ queryKey: ['leaves', 'calendar', from, to], queryFn: () => calendarApi.get(from, to), placeholderData: keepPreviousData })

// Managers only (spec 9.4); Staff get 403, so callers pass enabled=false for them.
export const useLeaveAvailability = (from: string, to: string, enabled: boolean) =>
  useQuery({
    queryKey: ['leaves', 'availability', from, to],
    queryFn: () => availabilityApi.get(from, to),
    enabled,
    placeholderData: keepPreviousData,
  })

export const useLeaveSummary = () =>
  useQuery({ queryKey: ['leaves', 'summary'], queryFn: () => summaryApi.get() })

// Managers only (spec 8.6, 8.8); Staff get 403, so callers pass enabled=false for them. Keyed
// under 'leaves' so every leave mutation refreshes the used and pending days shown here.
export const useLeaveEntitlements = (year: number, enabled: boolean) =>
  useQuery({ queryKey: ['leaves', 'entitlements', year], queryFn: () => entitlementsApi.get(year), enabled })

// A new Entitlement changes balances and remaining days, so the whole 'leaves' prefix refreshes.
// EntitlementsDialog shows the 422 (range, below used + pending) on the cell, so it is not toasted.
export const useSaveEntitlement = () =>
  useApiMutation((input: EntitlementInput) => entitlementsApi.put(input), {
    invalidate: ['leaves'],
    form: true,
    success: (res) => `${res.type} entitlement for ${res.user_name ?? 'user'} set to ${res.days} days`,
  })

// LeaveForm shows 422 errors beside its fields, so only other failures are toasted (form: true).
export const useSaveLeave = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: LeaveInput }) => (id ? leavesApi.update(id, input) : leavesApi.create(input)),
    { invalidate: INVALIDATE, form: true, success: (_, { id }) => (id ? 'Leave updated' : 'Leave application submitted') },
  )

type Decision = 'approve' | 'reject' | 'cancel' | 'requestClarification'

const DONE: Record<Decision, string> = {
  approve: 'Leave approved',
  reject: 'Leave rejected',
  cancel: 'Leave cancelled',
  requestClarification: 'Clarification requested',
}

// Spec 5.11: approval goes ahead on a Staffing_Conflict and the approve response names the dates.
const decisionToast = (res: LeaveDto, { action }: { action: Decision }) => {
  const days = action === 'approve' ? (res.staffing_conflicts ?? []) : []
  return days.length ? `${DONE[action]}. Staffing conflict on ${days.map(fmtDate).join(', ')}.` : DONE[action]
}

const decideLeave = ({ id, action, note }: { id: number; action: Decision; note?: string }) =>
  action === 'requestClarification' ? leavesApi.requestClarification(id, note ?? '') : leavesApi[action](id, note)
// Cancel from CancelLeaveDialog: no form, so 422 and 409 messages are toasted too.
export const useDecideLeave = () => useApiMutation(decideLeave, { invalidate: INVALIDATE, success: decisionToast })
// DecisionPanel shows the note's 422 and the already-decided 409 beside the form (spec 5.5-5.7, 5.10).
export const useLeaveDecision = () =>
  useApiMutation(decideLeave, { invalidate: INVALIDATE, success: decisionToast, silent: [409, 422] })
