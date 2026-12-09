import { api } from './client'
import type { UserOption } from './users'
import type { InvitationStatus } from '../lib/constants'

export interface Invitation {
  id: number
  email: string
  name: string
  role: 'Admin' | 'Staff'
  invited_by: UserOption | null
  sent_at: string
  expires_at: string
  status: InvitationStatus
}

export interface InvitationInput {
  email: string
  name: string
  role: 'Admin' | 'Staff'
}

// Phase 2 completion, Requirement 23. Managers only.
export const invitationsApi = {
  list: async () => (await api.get<{ data: Invitation[] }>('/v1/invitations?per_page=100')).data,
  create: async (input: InvitationInput) => (await api.post<{ data: Invitation }>('/v1/invitations', input)).data,
  resend: async (id: number) => (await api.post<{ data: Invitation }>(`/v1/invitations/${id}/resend`)).data,
  revoke: async (id: number) => (await api.post<{ data: Invitation }>(`/v1/invitations/${id}/revoke`)).data,
}
