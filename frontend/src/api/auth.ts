import { api } from './client'
import type { LeadTimeValue, NotificationCategory, ThemeValue } from '../lib/constants'

export type Role = 'CEO' | 'Admin' | 'Staff'

export interface Preferences {
  theme: ThemeValue
  lead_time: LeadTimeValue
  channels: { in_app: boolean; email: boolean }
  categories: Record<NotificationCategory, boolean>
}

// Derived on the server from the policies (phase 2 completion 21.1).
export interface Abilities {
  create_project: boolean
  create_task: boolean
  apply_leave: boolean
  create_contact: boolean
  create_reminder: boolean
  remind_others: boolean
  create_announcement: boolean
  manage_invitations: boolean
}

export interface User {
  id: number
  name: string
  email: string
  phone: string | null
  role: Role
  photo_url: string | null
  state?: string | null
  preferences?: Preferences
  // False until a theme is first saved to the account.
  theme_saved?: boolean
  abilities?: Abilities
}

export interface LoginInput {
  email: string
  password: string
  remember?: boolean
}

export const demoLogin = (role: Role) => authApi.demoLogin(role)

// Endpoints from the spec, section 7.5 (Auth), and the guest flows of phase 2 completion 22 and 24.
export const authApi = {
  me: () => api.get<{ data: User }>('/me'),
  login: (input: LoginInput) => api.post<{ data: User }>('/login', input),
  logout: () => api.post<void>('/logout'),
  // Local environment only; the backend rejects it elsewhere.
  demoLogin: (role: Role) => api.post<{ data: User }>('/demo-login', { role }),
  forgotPassword: (email: string) => api.post<{ message: string }>('/forgot-password', { email }),
  resetPassword: (input: { token: string; email: string; password: string; password_confirmation: string }) =>
    api.post<{ message: string }>('/reset-password', input),
  invitation: (token: string) =>
    api.get<{ data: { email: string; name: string; role: Role; expires_at: string } }>(`/invitations/${encodeURIComponent(token)}`),
  acceptInvitation: (token: string, input: { name?: string; password: string; password_confirmation: string }) =>
    api.post<{ data: User }>(`/invitations/${encodeURIComponent(token)}/accept`, input),
}
