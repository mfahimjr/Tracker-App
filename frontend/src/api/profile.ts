import { api } from './client'
import type { Preferences, User } from './auth'

export interface ProfileInput {
  name?: string
  email?: string
  phone?: string | null
  // tracker-2-phase4-integrations 4.2: the state used to match weather and flood alerts.
  state?: string | null
  current_password?: string
}

export interface PasswordInput {
  current_password: string
  password: string
  password_confirmation: string
}

export type PreferencesInput = Partial<Omit<Preferences, 'channels' | 'categories'>> & {
  channels?: Partial<Preferences['channels']>
  categories?: Partial<Preferences['categories']>
}

// Phase 2 completion, Requirements 1 to 4.
export const profileApi = {
  update: async (input: ProfileInput) => (await api.patch<{ data: User }>('/v1/profile', input)).data,
  uploadPhoto: async (file: File) => {
    const form = new FormData()
    form.append('photo', file)
    return (await api.post<{ data: User }>('/v1/profile/photo', form)).data
  },
  removePhoto: async () => (await api.delete<{ data: User }>('/v1/profile/photo')).data,
  changePassword: (input: PasswordInput) => api.put<void>('/v1/profile/password', input),
  updatePreferences: async (input: PreferencesInput) =>
    (await api.patch<{ data: Preferences }>('/v1/profile/preferences', input)).data,
}
