import type { PlaceKey } from '../lib/constants'
import { api, queryString } from './client'
import type { Paginated } from './projects'

export const VERIFICATIONS = [
  'Verified',
  'Outside configured area',
  'Low GPS accuracy',
  'Location unavailable',
  'Manual review required',
] as const

export type Verification = (typeof VERIFICATIONS)[number]

// Matches backend AttendanceRecordResource. Timestamps are UTC ISO strings.
export interface AttendanceDto {
  id: number
  employee: { id: number; name: string } | null
  place: PlaceKey
  site: string | null
  work_location_id: number | null
  clock_in_at: string
  clock_out_at: string | null
  duration_seconds: number | null
  latitude: number | null
  longitude: number | null
  accuracy_m: number | null
  distance_m: number | null
  radius_m: number | null
  map_link: string | null
  verification: Verification
  review: { by: string | null; at: string; note: string | null } | null
  // tracker-2-phase4-integrations 2.4: informational address; state and district are sent to Managers only.
  address?: string | null
  geocode_source?: string | null
  state?: string | null
  district?: string | null
}

export interface AttendanceSummary {
  active: AttendanceDto | null
  today_seconds: number
  team: {
    active_staff: number
    on_leave: number
    present: number
    clocked_in_now: number
    attendance_rate: number | null
    needs_review: number
  } | null
}

export interface WorkLocationDto {
  id: number
  name: string
  address: string | null
  latitude: number
  longitude: number
  radius_m: number
  is_office: boolean
  // Used to match weather and flood alerts (tracker-2-phase4-integrations 4.1).
  state?: string | null
  district?: string | null
}

export interface AttendanceParams {
  from?: string
  to?: string
  user_id?: number
  verification?: Verification
  needs_review?: boolean
  page?: number
  per_page?: number
}

export interface ClockInInput {
  place: PlaceKey
  work_location_id?: number | null
  map_link?: string | null
  latitude?: number | null
  longitude?: number | null
  accuracy?: number | null
}

type One = { data: AttendanceDto }

export const attendanceApi = {
  list: (params: AttendanceParams = {}) => api.get<Paginated<AttendanceDto>>(`/v1/attendance${queryString(params)}`),
  summary: async () => (await api.get<{ data: AttendanceSummary }>('/v1/attendance/summary')).data,
  clockIn: async (input: ClockInInput) => (await api.post<One>('/v1/attendance/clock-in', input)).data,
  clockOut: async () => (await api.post<One>('/v1/attendance/clock-out')).data,
  review: async (id: number, note: string) => (await api.patch<One>(`/v1/attendance/${id}/review`, { note })).data,
  // Managers: queue the address lookup again (tracker-2-phase4-integrations 2.6). Answers 202 with the record.
  geocode: async (id: number) => (await api.post<One>(`/v1/attendance/${id}/geocode`)).data,
  locations: async () => (await api.get<{ data: WorkLocationDto[] }>('/v1/work-locations')).data,
  // Plain link: the browser sends the session cookie and saves the file.
  exportUrl: (params: AttendanceParams) => {
    const { page: _page, per_page: _perPage, ...rest } = params
    return `/api/v1/attendance/export${queryString(rest)}`
  },
}
