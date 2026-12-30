import { api } from './client'

export interface AppConfig {
  workspace: string
  demo_logins: boolean
  // tracker-2-phase4-ai: AI features are hidden when off and labelled in demo mode.
  ai?: { enabled: boolean; mode: 'demo' | 'live' }
}

// Public endpoint; demo_logins is true only in the local backend environment.
export const getAppConfig = () => api.get<AppConfig>('/app-config')
