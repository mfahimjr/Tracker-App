import { api, queryString } from './client'
import type { UserOption } from './users'

export interface Reminder {
  id: number
  text: string
  recipient: UserOption
  creator: UserOption
  recipient_email: string
  // UTC ISO instants ending in Z.
  remind_at: string
  send_email: boolean
  status: 'Scheduled' | 'Sent'
  sent_at: string | null
  can_edit: boolean
  can_delete: boolean
}

export interface ReminderInput {
  text: string
  recipient_id: number
  // 'YYYY-MM-DDTHH:mm' in Malaysian time.
  remind_at: string
  send_email: boolean
}

export interface ReminderPage {
  data: Reminder[]
  meta: { current_page: number; last_page: number; total: number; per_page: number }
}

export interface ReminderParams {
  page?: number
  per_page?: number
  scope?: 'created' | 'received'
  status?: 'Scheduled' | 'Sent'
}

// Phase 2 completion, Requirement 9.
export const remindersApi = {
  list: (params: ReminderParams = {}) => api.get<ReminderPage>(`/v1/reminders${queryString(params)}`),
  get: async (id: number) => (await api.get<{ data: Reminder }>(`/v1/reminders/${id}`)).data,
  create: async (input: ReminderInput) => (await api.post<{ data: Reminder }>('/v1/reminders', input)).data,
  update: async (id: number, input: Partial<ReminderInput>) =>
    (await api.patch<{ data: Reminder }>(`/v1/reminders/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/reminders/${id}`),
}
