import { LEAVE_PERIODS, LEAVE_TYPES } from '../lib/constants'
import { api, queryString } from './client'
import type { Paginated } from './projects'

export type LeaveType = (typeof LEAVE_TYPES)[number]
export type LeavePeriod = (typeof LEAVE_PERIODS)[number]
export type LeaveStatus = 'Pending' | 'Approved' | 'Rejected' | 'Cancelled'
// Roster, calendar and summary show Medical as "Away" unless the viewer may see details (spec 11.8).
export type MaskedLeaveType = LeaveType | 'Away'

interface Person {
  id: number
  name: string
}

export interface LeaveHistoryEntry {
  action: string
  by: string | null
  note: string | null
  at: string | null
}

// One day another holding request overlaps this one (spec 9.6).
export interface LeaveOverlap {
  leave_id: number
  employee: string
  from: string
  to: string
}

// Matches backend LeaveRequestResource. reason, attachment_name and notes are omitted when the
// viewer may not see details (spec 11.4, 11.5). The decision aids are only on GET /v1/leaves/{id}.
export interface LeaveDto {
  id: number
  employee: Person | null
  type: LeaveType
  period: LeavePeriod
  from: string
  to: string
  days: number
  reason?: string | null
  attachment_name?: string | null
  // Spec 2.9: Medical leave without an attachment yet.
  awaiting_document: boolean
  relief: Person | null
  notes?: string | null
  status: LeaveStatus
  decided_by: string | null
  decided_at: string | null
  created_at: string | null
  history?: LeaveHistoryEntry[]
  can: { update: boolean; decide: boolean; cancel: boolean }
  // Show only: filled for a Manager viewing a Pending request, empty otherwise (spec 9.6, 9.7).
  overlaps?: LeaveOverlap[]
  // Also on the approve response, listing the dates now over the threshold (spec 5.11).
  staffing_conflicts?: string[]
  relief_conflict?: boolean
}

export interface RosterRow {
  id: number
  employee: Person
  type: MaskedLeaveType
  period: LeavePeriod
  from: string
  to: string
  relief: string | null
  status: LeaveStatus
}

export interface LeaveBalance {
  type: LeaveType
  entitled: number | null
  used: number
  pending: number
  remaining: number | null
}

// GET /v1/leaves/summary (spec 10.1, 10.2, 10.5). `pending` is present for Managers only.
export interface LeaveSummary {
  date: string
  roster: RosterRow[]
  upcoming: RosterRow[]
  balances: { year: number; items: LeaveBalance[] }
  pending?: {
    count: number
    oldest: (RosterRow & { days: number; submitted_at: string | null })[]
  }
}

// One day of GET /v1/leaves/availability; `days` is keyed by ISO date (spec 9.4, 9.5).
export interface AvailabilityDay {
  active: number
  approved: number
  pending: number
  conflict: boolean
}

export interface LeaveAvailability {
  threshold: number
  days: Record<string, AvailabilityDay>
  overlap_groups: { date: string; requests: number[] }[]
}

// GET /v1/leaves/calendar item. Staff only receive Approved leave (spec 9.3).
export interface CalendarLeaveEvent {
  id: number
  employee: Person
  type: MaskedLeaveType
  period: LeavePeriod
  from: string
  to: string
  status: LeaveStatus
  pending: boolean
}

// Matches backend LeaveEntitlementResource. Unpaid has no Entitlement (spec 8.10).
export type EntitledLeaveType = Exclude<LeaveType, 'Unpaid'>

export interface Entitlement {
  user_id: number
  user_name: string | null
  year: number
  type: EntitledLeaveType
  days: number
  used: number | null
  pending: number | null
  remaining: number | null
  is_default: boolean
}

export interface EntitlementInput {
  user_id: number
  year: number
  type: EntitledLeaveType
  days: number
}

export interface LeaveParams {
  status?: LeaveStatus
  type?: LeaveType
  period?: LeavePeriod
  user_id?: number
  mine?: boolean
  from?: string
  to?: string
  search?: string
  page?: number
  per_page?: number
}

// Matches StoreLeaveRequest. attachment_name is set by the server from the upload.
export interface LeaveInput {
  user_id?: number
  type: LeaveType
  period: LeavePeriod
  from: string
  to: string
  reason?: string | null
  attachment?: File | null
  relief_user_id?: number | null
  notes?: string | null
}

// JSON unless a file is attached. Multipart cannot be sent as PATCH to Laravel, so updates go as
// POST with _method=PATCH. Null becomes '' and Laravel's ConvertEmptyStringsToNull reads it as null.
function leaveBody(input: LeaveInput, method?: 'PATCH'): LeaveInput | FormData {
  // JSON.stringify drops the undefined key, so a JSON edit keeps the stored attachment.
  if (!input.attachment) return { ...input, attachment: undefined }
  const form = new FormData()
  for (const [key, value] of Object.entries(input)) {
    if (value === undefined) continue
    form.append(key, value instanceof File ? value : value === null ? '' : String(value))
  }
  if (method) form.append('_method', method)
  return form
}

type One = { data: LeaveDto }

export const leavesApi = {
  list: (params: LeaveParams = {}) => api.get<Paginated<LeaveDto>>(`/v1/leaves${queryString(params)}`),
  get: async (id: number) => (await api.get<One>(`/v1/leaves/${id}`)).data,
  create: async (input: LeaveInput) => (await api.post<One>('/v1/leaves', leaveBody(input))).data,
  update: async (id: number, input: LeaveInput) => {
    const body = leaveBody(input, 'PATCH')
    const res = body instanceof FormData
      ? await api.post<One>(`/v1/leaves/${id}`, body)
      : await api.patch<One>(`/v1/leaves/${id}`, body)
    return res.data
  },
  approve: async (id: number, note?: string) => (await api.post<One>(`/v1/leaves/${id}/approve`, { note })).data,
  reject: async (id: number, note?: string) => (await api.post<One>(`/v1/leaves/${id}/reject`, { note })).data,
  requestClarification: async (id: number, note: string) => (await api.post<One>(`/v1/leaves/${id}/request-clarification`, { note })).data,
  cancel: async (id: number, note?: string) => (await api.post<One>(`/v1/leaves/${id}/cancel`, { note })).data,
  balances: async (userId?: number) =>
    (await api.get<{ data: LeaveBalance[]; year: number }>(`/v1/leaves/balances${queryString({ user_id: userId })}`)),
  roster: async (date: string) => (await api.get<{ data: RosterRow[] }>(`/v1/leaves/roster?date=${date}`)).data,
}

// For an <a href>: the browser sends the session cookie, and the endpoint streams the private file (spec 11.3).
export const getAttachmentUrl = (id: number) => `/api/v1/leaves/${id}/attachment`

export const calendarApi = {
  get: async (from: string, to: string) =>
    (await api.get<{ data: CalendarLeaveEvent[] }>(`/v1/leaves/calendar${queryString({ from, to })}`)).data,
}

export const availabilityApi = {
  get: async (from: string, to: string) =>
    (await api.get<{ data: LeaveAvailability }>(`/v1/leaves/availability${queryString({ from, to })}`)).data,
}

export const summaryApi = {
  get: async () => (await api.get<{ data: LeaveSummary }>('/v1/leaves/summary')).data,
}

export const entitlementsApi = {
  get: async (year?: number) =>
    (await api.get<{ data: Entitlement[] }>(`/v1/leave-entitlements${queryString({ year })}`)).data,
  put: async (input: EntitlementInput) => (await api.put<{ data: Entitlement }>('/v1/leave-entitlements', input)).data,
}
