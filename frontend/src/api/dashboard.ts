import { api } from './client'

export interface DashboardSummary {
  projects: { total: number; active: number; completed: number; overdue: number; on_hold: number }
  tasks: { pending: number; completed: number; overdue: number }
  upcoming_deadlines: { project_id: number; name: string; deadline: string; days_left: number }[]
  status_distribution: { status: string; count: number }[]
  // stages are indexes into STAGE_STATUSES
  matrix: { project_id: number; name: string; stages: number[] }[]
  generated_at: string
}

export interface CalendarEvent {
  id: string | number
  type: 'project_start' | 'project_deadline' | 'task_due' | 'leave' | 'reminder' | 'invoice_due' | 'renewal' | 'meeting'
  title: string
  date: string
  // Absent on leave and reminder events.
  project_id?: number
  task_id?: number
  leave_id?: number
  // Leave: whether the viewer may open the request; others open the daily roster.
  can_open?: boolean
  // Reminder: HH:mm in Malaysian time, and its status.
  reminder_id?: number
  time?: string
  status?: 'Scheduled' | 'Sent'
  // Invoice due events, for CEO and Admin only.
  invoice_id?: number
  subscription_id?: number
  // Meetings the viewer may read (tracker-2-phase4-ai 8.3), with time in Malaysian time.
  meeting_id?: number
}

export const dashboardApi = {
  summary: async () => (await api.get<{ data: DashboardSummary }>('/v1/dashboard/summary')).data,
  calendar: async (from: string, to: string) => {
    const res = await api.get<{ data: CalendarEvent[] }>(`/v1/calendar?from=${from}&to=${to}`)
    return res.data
  },
}
