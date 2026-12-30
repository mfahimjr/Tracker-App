import { useCallback, useContext, useEffect } from 'react'
import { profileApi } from '../api/profile'
import { AuthContext } from '../auth/context'
import { FeedbackContext } from '../feedback/context'
import type { ThemePreference } from './resolve'
import { useTheme } from './useTheme'

// Theme follows the account (phase 2 completion 5.1, 5.4): apply at once, keep the local copy,
// then save to the user's Preferences. A failed save keeps the theme and shows a toast.
export function useSaveTheme() {
  const { setPreference } = useTheme()
  const auth = useContext(AuthContext)
  const feedback = useContext(FeedbackContext)

  return useCallback(
    async (theme: ThemePreference) => {
      setPreference(theme)
      const user = auth?.user
      if (!user) return
      try {
        const preferences = await profileApi.updatePreferences({ theme })
        auth.setUser({ ...user, preferences, theme_saved: true })
      } catch {
        feedback?.toast('Could not save your theme to your account. It still applies on this device.')
      }
    },
    [auth, feedback, setPreference],
  )
}

// Phase 2 completion 5.2: when the signed-in user loads, their saved theme wins. An account
// that never saved a theme takes this browser's current one instead, so nothing changes on first sign-in.
export function useApplyAccountTheme() {
  const { preference, setPreference } = useTheme()
  const saveTheme = useSaveTheme()
  const auth = useContext(AuthContext)
  const user = auth?.user
  const theme = user?.preferences?.theme
  const saved = user?.theme_saved ?? true
  useEffect(() => {
    if (!theme) return
    if (saved) setPreference(theme)
    else if (preference !== theme) void saveTheme(preference)
    // Only react to the account's values; the local preference is read once per change.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [theme, saved])
}
