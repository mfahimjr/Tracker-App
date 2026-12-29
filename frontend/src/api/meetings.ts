import { api, queryString } from './client'
import type { Proposal } from './ai'

// tracker-2-phase4-ai, requirement 8. Times from the server are UTC; inputs are Malaysian wall-clock time.

export interface MeetingDto {
  id: number
  title: string
  starts_at: string | null
  ends_at: string | null
  location: string | null
  project: { id: number; name: string } | null
  creator: { id: number; name: string } | null
  agenda: string | null
  status: 'scheduled' | 'completed'
  attendees?: { type: 'user' | 'contact'; id: number; name: string | null }[]
  has_transcript: boolean
  transcript?: string | null
  summary: string | null
  decisions: string[]
  summary_status: 'idle' | 'queued' | 'running' | 'done' | 'failed'
  summary_error: string | null
  summary_demo: boolean
  proposals?: Proposal[]
  can: { update: boolean; delete: boolean }
  updated_at: string
}

export interface MeetingInput {
  title?: string
  starts_at?: string
  ends_at?: string | null
  location?: string | null
  project_id?: number | null
  agenda?: string | null
  attendee_user_ids?: number[]
  attendee_contact_ids?: number[]
  transcript?: string | null
  summary?: string | null
  decisions?: string[]
}

export interface MeetingPage {
  data: MeetingDto[]
  meta?: { current_page: number; last_page: number; per_page: number; total: number }
}

export const meetingsApi = {
  list: (params: { scope?: 'upcoming' | 'past'; page?: number }) => api.get<MeetingPage>(`/v1/meetings${queryString(params)}`),
  get: async (id: number) => (await api.get<{ data: MeetingDto }>(`/v1/meetings/${id}`)).data,
  create: async (input: MeetingInput) => (await api.post<{ data: MeetingDto }>('/v1/meetings', input)).data,
  update: async (id: number, input: MeetingInput) => (await api.patch<{ data: MeetingDto }>(`/v1/meetings/${id}`, input)).data,
  remove: (id: number) => api.delete(`/v1/meetings/${id}`),
  summarise: async (id: number) => (await api.post<{ data: MeetingDto }>(`/v1/meetings/${id}/summarise`)).data,
}
