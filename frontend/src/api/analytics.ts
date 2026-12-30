import { api } from './client'

export const ANALYTICS_RANGES = [
  { value: '30d', label: '30 days' },
  { value: '90d', label: '90 days' },
  { value: '12m', label: '12 months' },
] as const

export type AnalyticsRange = (typeof ANALYTICS_RANGES)[number]['value']

// Matches DashboardAnalytics::build() on the backend (spec 6.2).
export interface DashboardAnalytics {
  range: AnalyticsRange
  projects_completed: { month: string; count: number }[]
  tasks_completed: { week_start: string; count: number }[]
  stage_bottlenecks: { stage: string; count: number }[]
  workload: { user_id: number; name: string; open: number; overdue: number }[]
  on_time_rate: number | null
}

export const analyticsApi = {
  get: async (range: AnalyticsRange) =>
    (await api.get<{ data: DashboardAnalytics }>(`/v1/dashboard/analytics?range=${range}`)).data,
}