import { useQuery } from '@tanstack/react-query'
import { analyticsApi, type AnalyticsRange } from '../api/analytics'

export const useDashboardAnalytics = (range: AnalyticsRange) =>
  useQuery({ queryKey: ['dashboard-analytics', range], queryFn: () => analyticsApi.get(range) })