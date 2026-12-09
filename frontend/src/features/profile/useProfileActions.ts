import { profileApi, type ProfileInput } from '../../api/profile'
import { useAuth } from '../../auth/useAuth'
import { useFeedback } from '../../feedback/useFeedback'
import { errorMessage } from '../../hooks/useProjects'

const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp']
const PHOTO_MAX_BYTES = 2 * 1024 * 1024

// Checked before upload; the server checks again (phase 2 completion 7.8).
export function photoProblem(file: File): string | null {
  if (!PHOTO_TYPES.includes(file.type)) return 'Choose a JPG, PNG or WebP image.'
  if (file.size > PHOTO_MAX_BYTES) return 'Choose an image of 2 MB or less.'
  return null
}

// Profile writes shared by the Profile and Settings pages. Each refreshes the cached user,
// so the top bar, sidebar and both pages show the change at once (phase 2 completion 7.3).
export function useProfileActions() {
  const { setUser } = useAuth()
  const { toast } = useFeedback()

  return {
    // Throws ApiError so forms can show field messages.
    async updateProfile(input: ProfileInput) {
      setUser(await profileApi.update(input))
      toast('Profile saved')
    },
    async uploadPhoto(file: File) {
      const problem = photoProblem(file)
      if (problem) return toast(problem)
      try {
        setUser(await profileApi.uploadPhoto(file))
        toast('Photo updated')
      } catch (e) {
        toast(errorMessage(e))
      }
    },
    async removePhoto() {
      try {
        setUser(await profileApi.removePhoto())
        toast('Photo removed')
      } catch (e) {
        toast(errorMessage(e))
      }
    },
  }
}
