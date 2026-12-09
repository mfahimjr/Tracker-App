import { api } from './client'

export interface AppConfig {
  workspace: string
  demo_logins: boolean
}

// Public endpoint; demo_logins is true only in the local backend environment.
export const getAppConfig = () => api.get<AppConfig>('/app-config')
