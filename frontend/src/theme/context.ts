import { createContext } from 'react'
import type { ResolvedTheme, ThemePreference } from './resolve'

export interface ThemeState {
  preference: ThemePreference
  resolved: ResolvedTheme
  setPreference: (preference: ThemePreference) => void
}

export const ThemeContext = createContext<ThemeState | null>(null)
