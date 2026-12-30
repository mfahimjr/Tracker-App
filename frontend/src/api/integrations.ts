import { api, queryString } from './client'
import type { WorkLocationDto } from './attendance'

// tracker-2-phase4-integrations: weather and flood alerts, Gmail, work location editing and geocoding.

export type AlertSeverity = 'info' | 'watch' | 'warning' | 'danger'

export interface AlertDto {
  id: number
  type: 'weather' | 'flood'
  severity: AlertSeverity
  title: string
  body: string | null
  areas: string[]
  source: string
  source_url: string | null
  demo: boolean
  issued_at: string | null
  expires_at: string | null
  active: boolean
}

export interface AlertPage {
  data: AlertDto[]
  meta: {
    current_page: number
    last_page: number
    total: number
    states: string[]
    last_updated: { weather: string | null; flood: string | null }
    mode: { weather: 'demo' | 'live'; flood: 'demo' | 'live' }
  }
}

export interface GmailStatus {
  mode: 'simulator' | 'live'
  connected: boolean
  status: 'active' | 'needs_reconnect' | null
  email: string | null
  simulated: boolean
  limits: { daily: number; per_minute: number }
}

export interface GmailSendInput {
  to: string[]
  subject: string
  body: string
  related_type?: 'reminder' | 'contact'
  related_id?: number
}

export interface GmailMessageDto {
  id: number
  to: string[]
  subject: string
  status: 'queued' | 'sent' | 'failed'
  error_code: string | null
  simulated: boolean
  sent_at: string | null
  created_at: string
}

export interface GeocodeSuggestion {
  address: string
  state: string | null
  district: string | null
  source: string
  latitude: number | null
  longitude: number | null
}

export type WorkLocationInput = Partial<Omit<WorkLocationDto, 'id'>> & { is_active?: boolean }

export const alertsApi = {
  list: (params: { mine?: boolean; state?: string; type?: 'weather' | 'flood'; per_page?: number }) => api.get<AlertPage>(`/v1/alerts${queryString(params)}`),
  get: async (id: number) => (await api.get<{ data: AlertDto }>(`/v1/alerts/${id}`)).data,
  refresh: () => api.post<{ message: string }>('/v1/alerts/refresh'),
}

export const gmailApi = {
  status: async () => (await api.get<{ data: GmailStatus }>('/v1/gmail/status')).data,
  connect: async () => (await api.post<{ data: { url: string | null; connected: boolean } }>('/v1/gmail/connect')).data,
  disconnect: () => api.delete('/v1/gmail/connection'),
  send: async (input: GmailSendInput) => (await api.post<{ data: GmailMessageDto }>('/v1/gmail/send', input)).data,
  messages: async () => (await api.get<{ data: GmailMessageDto[] }>('/v1/gmail/messages')).data,
}

export const workLocationsApi = {
  create: async (input: WorkLocationInput) => (await api.post<{ data: WorkLocationDto }>('/v1/work-locations', input)).data,
  update: async (id: number, input: WorkLocationInput) => (await api.patch<{ data: WorkLocationDto }>(`/v1/work-locations/${id}`, input)).data,
  suggest: (address: string) => api.post<{ data: GeocodeSuggestion | null; demo: boolean }>('/v1/work-locations/suggest', { address }),
}
