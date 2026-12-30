import { api, queryString } from './client'
import type { NotificationCategory } from '../lib/constants'

export interface RelatedRecord {
  type: 'leave' | 'reminder' | 'task' | 'project' | 'announcement' | 'attendance' | 'invoice' | 'subscription' | 'alert' | 'settings'
  // Absent on settings links.
  id?: number
  project_id?: number
  status?: string
  tab?: string
}

export interface AppNotification {
  id: string
  category: NotificationCategory
  type: string
  title: string
  description: string
  read: boolean
  read_at: string | null
  created_at: string
  // Null when the record is gone or no longer visible to the viewer.
  related: RelatedRecord | null
}

export interface NotificationPage {
  data: AppNotification[]
  meta: { current_page: number; last_page: number; total: number; per_page: number }
}

export interface NotificationParams {
  page?: number
  per_page?: number
  filter?: 'all' | 'unread'
  category?: NotificationCategory | ''
}

// Phase 2 completion, Requirement 15.
export const notificationsApi = {
  list: (params: NotificationParams = {}) => api.get<NotificationPage>(`/v1/notifications${queryString(params)}`),
  unreadCount: async () => (await api.get<{ data: { count: number } }>('/v1/notifications/unread-count')).data.count,
  markRead: async (id: string) => (await api.post<{ data: AppNotification }>(`/v1/notifications/${id}/read`)).data,
  markAllRead: async (category?: NotificationCategory) =>
    (await api.post<{ data: { marked: number } }>('/v1/notifications/read-all', category ? { category } : {})).data.marked,
}

// The page that opens a related record (phase 2 completion 27).
export function relatedPath(related: RelatedRecord): string {
  switch (related.type) {
    case 'leave':
      return `/leave?leave=${related.id}`
    case 'reminder':
      return `/profile?reminder=${related.id}`
    case 'task':
      return `/projects/${related.project_id}?tab=action-items&task=${related.id}`
    case 'project':
      return `/projects/${related.id}`
    case 'announcement':
      return `/?announcements=${related.status ?? 'Pending'}`
    case 'attendance':
      return '/attendance?review=1'
    case 'invoice':
      return `/billing/invoices/${related.id}`
    case 'subscription':
      return '/billing?tab=subscriptions'
    case 'alert':
      return `/?alert=${related.id}`
    case 'settings':
      return `/settings?tab=${related.tab ?? 'personal'}`
  }
}
