import { createContext } from 'react'
import type { LoginInput, Role, User } from '../api/auth'

export interface AuthState {
  user: User | null
  isLoading: boolean
  login: (input: LoginInput) => Promise<void>
  demoLogin: (role: Role) => Promise<void>
  logout: () => Promise<void>
  // Replaces the cached signed-in user, e.g. after a profile edit or accepting an invitation.
  setUser: (user: User) => void
}

export const AuthContext = createContext<AuthState | null>(null)
