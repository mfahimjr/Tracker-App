export type ThemePreference = 'light' | 'dark' | 'system'
export type ResolvedTheme = 'light' | 'dark'

export const THEME_STORAGE_KEY = 'tracker-theme'

// Req 3.4-3.6: explicit light/dark wins; anything else (including null) follows the OS.
export function resolveTheme(stored: string | null, systemDark: boolean): ResolvedTheme {
  if (stored === 'dark') return 'dark'
  if (stored === 'light') return 'light'
  return systemDark ? 'dark' : 'light'
}

export function toPreference(stored: string | null): ThemePreference {
  return stored === 'light' || stored === 'dark' ? stored : 'system'
}
