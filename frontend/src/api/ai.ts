import { api } from './client'
import type { DocumentDto } from './directories'

// tracker-2-phase4-ai. AI search, the privacy notice, Assistant conversations, proposals and settings.
// Everything an AI returns is shown as text (see features/assistant/SafeText).

export interface Citation {
  n: number
  document_id: number
  name: string
  folder_id: number
  folder_path: string[]
  version: number
  chunk_id: number
  snippet?: string
}

export interface AiSearchResult {
  results: { document: DocumentDto; snippet: string; score: number; citation: number }[]
  answer: string | null
  citations: Citation[]
  demo: boolean
  message: string | null
}

export type ProposalType = 'create_action_item' | 'create_reminder' | 'draft_leave' | 'create_meeting'

export interface Proposal {
  id: number
  type: ProposalType
  label: string
  params: Record<string, unknown>
  status: 'open' | 'confirmed' | 'dismissed' | 'expired'
  expires_at: string | null
  result: Record<string, unknown> | null
  conversation_id: number | null
  meeting_id: number | null
}

export interface ChatMessage {
  id: number
  role: 'user' | 'assistant'
  content: string
  citations: Citation[]
  demo: boolean
  created_at: string
  proposals?: Proposal[]
}

export interface Conversation {
  id: number
  title: string
  messages: ChatMessage[]
}

export interface ConversationSummary {
  id: number
  title: string
  updated_at: string
}

export interface AiSettings {
  enabled: boolean
  include_finance: boolean
  status: { mode: 'demo' | 'live'; configured: boolean; reason: string | null; provider: string }
  limits: { user_hourly: number; daily: number }
  index: { indexed: number; pending: number; failed: number; skipped: number }
  usage: { month: string; requests: number; tokens_in: number; tokens_out: number; by_feature: { feature: string; requests: number }[] }
}

export const aiApi = {
  notice: async () => (await api.get<{ data: { accepted_at: string | null } }>('/v1/ai/notice')).data,
  acceptNotice: async () => (await api.post<{ data: { accepted_at: string | null } }>('/v1/ai/notice')).data,
  search: async (input: { query: string; folder_id?: number; answer?: boolean }) =>
    (await api.post<{ data: AiSearchResult }>('/v1/ai/documents/search', input)).data,
  settings: async () => (await api.get<{ data: AiSettings }>('/v1/ai/settings')).data,
  updateSettings: async (input: Partial<Pick<AiSettings, 'enabled' | 'include_finance'>>) =>
    (await api.put<{ data: AiSettings }>('/v1/ai/settings', input)).data,
}

export const assistantApi = {
  list: async () => (await api.get<{ data: ConversationSummary[] }>('/v1/assistant/conversations')).data,
  create: async () => (await api.post<{ data: Conversation }>('/v1/assistant/conversations')).data,
  get: async (id: number) => (await api.get<{ data: Conversation }>(`/v1/assistant/conversations/${id}`)).data,
  send: async (id: number, content: string) =>
    (await api.post<{ data: { message: ChatMessage; proposals: Proposal[]; title: string } }>(`/v1/assistant/conversations/${id}/messages`, { content })).data,
  remove: (id: number) => api.delete(`/v1/assistant/conversations/${id}`),
  confirm: (id: number, params?: Record<string, unknown>) =>
    api.post<{ data: Proposal; result: Record<string, unknown> }>(`/v1/assistant/proposals/${id}/confirm`, params ? { params } : {}),
  dismiss: async (id: number) => (await api.post<{ data: Proposal }>(`/v1/assistant/proposals/${id}/dismiss`)).data,
}
