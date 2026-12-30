import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { attendanceApi, type AttendanceParams, type ClockInInput } from '../api/attendance'
import { useApiMutation } from './useApiMutation'

const INVALIDATE = ['attendance', 'attendance-summary']

export const useAttendance = (params: AttendanceParams) =>
  useQuery({ queryKey: ['attendance', params], queryFn: () => attendanceApi.list(params), placeholderData: keepPreviousData })

export const useAttendanceSummary = () =>
  useQuery({ queryKey: ['attendance-summary'], queryFn: attendanceApi.summary, refetchInterval: 60_000 })

export const useWorkLocations = () =>
  useQuery({ queryKey: ['work-locations'], queryFn: attendanceApi.locations, staleTime: 10 * 60_000 })

export const useClockIn = () =>
  useApiMutation((input: ClockInInput) => attendanceApi.clockIn(input), { invalidate: INVALIDATE })

export const useClockOut = () =>
  useApiMutation(() => attendanceApi.clockOut(), { invalidate: INVALIDATE, success: 'Clocked out' })

export const useReviewAttendance = () =>
  useApiMutation(({ id, note }: { id: number; note: string }) => attendanceApi.review(id, note), {
    invalidate: INVALIDATE,
    success: 'Marked as reviewed',
    form: true,
  })

// The lookup runs in the queue, so the address appears on the next refresh of the list.
export const useRetryGeocode = () =>
  useApiMutation((id: number) => attendanceApi.geocode(id), { invalidate: INVALIDATE, success: 'Looking up the address again' })
