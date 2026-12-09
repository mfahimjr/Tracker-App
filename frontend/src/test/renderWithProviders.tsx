import type { ReactElement, ReactNode } from 'react'
import { afterEach } from 'vitest'
import { cleanup, render, type RenderResult } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import type { Role, User } from '../api/auth'
import { AuthContext, type AuthState } from '../auth/context'
import { FeedbackProvider } from '../feedback/FeedbackProvider'
import { DataProvider } from '../store/DataProvider'

// Vitest globals are off, so testing-library cannot register its own cleanup.
afterEach(cleanup)

export interface RenderOptions {
  // Router entries, e.g. ['/billing?tab=costing'] for ?tab= cases.
  initialEntries?: string[]
  // Role of the signed-in user that DataProvider seeds the demo data from.
  // Pages read the role through useMe, so tests pick Manager or Staff by mocking useMe.
  role?: Role
}

function makeUser(role: Role): User {
  const manager = role !== 'Staff'
  return {
    id: 1,
    name: 'Test User',
    email: 'test@example.com',
    phone: null,
    role,
    photo_url: null,
    preferences: {
      theme: 'system',
      lead_time: 60,
      channels: { in_app: true, email: true },
      categories: { leave: true, reminders: true, action_items: true, project_deadlines: true, announcements: true, attendance: true, billing: true },
    },
    abilities: {
      create_project: manager,
      create_task: true,
      apply_leave: true,
      create_contact: true,
      create_reminder: true,
      remind_others: true,
      create_announcement: true,
      manage_invitations: manager,
    },
  }
}

// The real AuthProvider calls GET /me, so tests supply a static auth state instead.
function makeAuth(role: Role): AuthState {
  return {
    user: makeUser(role),
    isLoading: false,
    login: async () => {},
    demoLogin: async () => {},
    logout: async () => {},
    setUser: () => {},
  }
}

export function renderWithProviders(ui: ReactElement, options: RenderOptions = {}): RenderResult {
  const { initialEntries = ['/'], role = 'Admin' } = options
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })

  function Wrapper({ children }: { children: ReactNode }) {
    return (
      <MemoryRouter initialEntries={initialEntries}>
        <QueryClientProvider client={queryClient}>
          <AuthContext.Provider value={makeAuth(role)}>
            <FeedbackProvider>
              <DataProvider>{children}</DataProvider>
            </FeedbackProvider>
          </AuthContext.Provider>
        </QueryClientProvider>
      </MemoryRouter>
    )
  }

  return render(ui, { wrapper: Wrapper })
}
