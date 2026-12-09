import { useState } from 'react'
import { profileApi, type PreferencesInput } from '../../api/profile'
import { errorMessage } from '../../hooks/useProjects'
import { useAuth } from '../../auth/useAuth'
import { useFeedback } from '../../feedback/useFeedback'

// Saves a Preferences change and refreshes the cached user, so every page shows it (phase 2 completion 6.7, 7.3).
export function useSavePreferences() {
  const { user, setUser } = useAuth()
  const { toast } = useFeedback()
  const [saving, setSaving] = useState(false)

  async function save(input: PreferencesInput) {
    if (!user) return
    setSaving(true)
    try {
      const preferences = await profileApi.updatePreferences(input)
      setUser({ ...user, preferences })
      toast('Preferences saved')
    } catch (e) {
      toast(errorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  return { save, saving }
}
