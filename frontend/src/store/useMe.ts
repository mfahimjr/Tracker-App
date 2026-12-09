import { useAuth } from '../auth/useAuth'

// The signed-in person as the server returns them (phase 2 completion 28.4), so profile edits
// show everywhere once the cached user is updated.
export function useMe() {
  const { user } = useAuth()
  const role = user?.role ?? 'Staff'
  return {
    id: user?.id ?? 0,
    name: user?.name ?? '',
    email: user?.email ?? '',
    phone: user?.phone ?? '',
    photoUrl: user?.photo_url ?? null,
    role,
    isManager: role !== 'Staff',
    abilities: user?.abilities,
    preferences: user?.preferences,
  }
}
