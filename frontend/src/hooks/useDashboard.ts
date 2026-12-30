import { useQuery } from '@tanstack/react-query'
import { dashboardApi } from '../api/dashboard'

export const useDashboardSummary = () =>
  useQuery({ queryKey: ['dashboard-summary'], queryFn: dashboardApi.summary })

export const useCalendar = (from: string, to: string) =>
  useQuery({ queryKey: ['calendar', from, to], queryFn: () => dashboardApi.calendar(from, to) })
