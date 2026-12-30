// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router-dom'
import { renderWithProviders } from '../test/renderWithProviders'
import type { AppNotification } from '../api/notifications'
import type { Reminder } from '../api/reminders'
import { countLabel } from '../features/notifications/countLabel'
import { NotificationBell } from '../layout/NotificationBell'
import { CommandPalette } from '../layout/CommandPalette'
import { QuickCreateMenu } from '../layout/QuickCreateMenu'
import NotificationsPage from './NotificationsPage'
import ProfilePage from './ProfilePage'
import SettingsPage from './SettingsPage'
import CalendarPage from './CalendarPage'

const state = vi.hoisted(() => ({
  notifications: [] as unknown[],
  unread: 0,
  reminders: [] as unknown[],
  markAll: vi.fn(),
  markRead: vi.fn(),
  search: vi.fn(),
  calendar: [] as unknown[],
  calendarRange: null as unknown,
}))

vi.mock('../hooks/useNotifications', () => ({
  useUnreadCount: () => ({ data: state.unread }),
  useNotifications: () => ({ data: { data: state.notifications, meta: { current_page: 1, last_page: 1, total: state.notifications.length, per_page: 20 } }, isPending: false, isError: false }),
  useMarkRead: () => ({ mutate: state.markRead }),
  useMarkAllRead: () => ({ mutate: state.markAll, isPending: false }),
}))
vi.mock('../hooks/useReminders', () => ({
  useReminders: () => ({ data: { data: state.reminders, meta: { current_page: 1, last_page: 1, total: state.reminders.length, per_page: 10 } }, isPending: false, isError: false }),
  useReminder: () => ({ data: undefined, isError: false }),
  useSaveReminder: () => ({ mutateAsync: vi.fn() }),
  useDeleteReminder: () => ({ mutate: vi.fn() }),
}))
vi.mock('../hooks/useUserOptions', () => ({ useUserOptions: () => ({ data: [{ id: 1, name: 'Test User' }, { id: 2, name: 'Aina Rahman' }] }) }))
vi.mock('../hooks/useProjects', () => ({
  useProjects: () => ({ data: { projects: [{ id: '7', name: 'Alpha portal' }] } }),
  errorMessage: () => 'error',
}))
vi.mock('../hooks/useDashboard', () => ({
  useCalendar: (from: string, to: string) => {
    state.calendarRange = { from, to }
    return { data: state.calendar, isPending: false, isError: false, isFetching: false }
  },
}))
vi.mock('../api/search', async (orig) => ({
  ...(await orig<typeof import('../api/search')>()),
  searchApi: { search: (q: string) => state.search(q) },
}))
vi.mock('../api/invitations', () => ({ invitationsApi: { list: async () => [] } }))
// The theme switcher needs ThemeProvider and is covered by its own tests.
vi.mock('../layout/ThemeSwitcher', () => ({ ThemeSwitcher: () => null }))

function notification(overrides: Partial<AppNotification> = {}): AppNotification {
  return {
    id: 'n1', category: 'reminders', type: 'reminder', title: 'Reminder from Aina', description: 'Call the client',
    read: false, read_at: null, created_at: '2026-12-09T01:00:00Z', related: { type: 'reminder', id: 3 }, ...overrides,
  }
}

function reminder(overrides: Partial<Reminder> = {}): Reminder {
  return {
    id: 3, text: 'Call the client', recipient: { id: 1, name: 'Test User' }, creator: { id: 1, name: 'Test User' },
    recipient_email: 'test@example.com', remind_at: '2026-12-10T01:30:00Z', send_email: true, status: 'Scheduled',
    sent_at: null, can_edit: true, can_delete: true, ...overrides,
  }
}

beforeEach(() => {
  state.notifications = []
  state.unread = 0
  state.reminders = []
  state.calendar = []
  state.markAll.mockReset()
  state.markRead.mockReset()
  state.search.mockReset()
})

describe('Notification bell', () => {
  it('labels the count and caps the badge at 9+', () => {
    expect(countLabel(4)).toBe('4')
    expect(countLabel(12)).toBe('9+')
    state.unread = 12
    renderWithProviders(<NotificationBell />)
    expect(screen.getByRole('button', { name: 'Notifications, 12 unread' }).textContent).toContain('9+')
  })

  it('opens a panel with mark all and closes on Escape, returning focus', async () => {
    state.unread = 1
    state.notifications = [notification()]
    renderWithProviders(<NotificationBell />)
    const bell = screen.getByRole('button', { name: /Notifications/ })
    await userEvent.click(bell)
    expect(screen.getByRole('dialog', { name: 'Notifications' })).toBeTruthy()
    expect(screen.getByText('· Unread')).toBeTruthy()
    await userEvent.click(screen.getByRole('button', { name: 'Mark all as read' }))
    expect(state.markAll).toHaveBeenCalled()
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).toBeNull()
    expect(document.activeElement).toBe(bell)
  })
})

describe('Notifications page', () => {
  it('offers Attendance to Managers only and shows an empty state', () => {
    renderWithProviders(<NotificationsPage />, { role: 'Staff' })
    const options = Array.from(screen.getByLabelText('Category').querySelectorAll('option')).map((o) => o.textContent)
    expect(options).not.toContain('Attendance')
    expect(screen.getByText('No notifications')).toBeTruthy()
  })

  it('marks one notification read and opens its record', async () => {
    state.notifications = [notification()]
    renderWithProviders(
      <Routes>
        <Route path="/notifications" element={<NotificationsPage />} />
        <Route path="/profile" element={<p>Profile opened</p>} />
      </Routes>,
      { role: 'Admin', initialEntries: ['/notifications'] },
    )
    // All, plus one per category including weather and flood alerts.
    expect(screen.getByLabelText('Category').querySelectorAll('option').length).toBe(9)
    await userEvent.click(screen.getByText('Reminder from Aina'))
    expect(state.markRead).toHaveBeenCalledWith('n1')
    expect(await screen.findByText('Profile opened')).toBeTruthy()
  })
})

describe('Profile page on live data', () => {
  it('lists reminders in Malaysian time with text status and Gmail actions', () => {
    state.reminders = [reminder(), reminder({ id: 4, status: 'Sent', can_edit: false, text: 'Sent one' })]
    renderWithProviders(<ProfilePage />, { role: 'Staff' })
    expect(screen.getAllByText(/10 Dec 2026.*9:30/)).toHaveLength(2)
    expect(screen.getByText('Scheduled')).toBeTruthy()
    expect(screen.getByText('Sent')).toBeTruthy()
    expect(screen.getAllByRole('button', { name: 'Edit' })).toHaveLength(1)
    expect(screen.getByRole('button', { name: 'Compose Gmail' })).toBeTruthy()
    expect(screen.getAllByRole('button', { name: 'Send via Gmail' })).toHaveLength(2)
  })

  it('shows an empty state and lets Staff remind colleagues', async () => {
    renderWithProviders(<ProfilePage />, { role: 'Staff' })
    expect(screen.getByText('No reminders yet')).toBeTruthy()
    await userEvent.click(screen.getAllByRole('button', { name: 'Set reminder' })[0])
    const options = Array.from(screen.getByLabelText('Send to').querySelectorAll('option')).map((o) => o.textContent)
    expect(options).toEqual(['Test User (me)', 'Aina Rahman'])
    expect(screen.getByLabelText('When (Malaysia time)')).toBeTruthy()
  })

  it('asks for the current password when editing the email', async () => {
    renderWithProviders(<ProfilePage />, { role: 'Staff' })
    await userEvent.click(screen.getByRole('button', { name: 'Edit email' }))
    expect(screen.getByLabelText('Current password (needed to change your email)')).toBeTruthy()
  })
})

describe('Settings page', () => {
  it('shows Invitations to Managers only and keeps the tab in the URL', async () => {
    const { unmount } = renderWithProviders(<SettingsPage />, { role: 'Staff' })
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).toEqual(['Personal information', 'Appearance', 'Security', 'Notification preferences', 'Email (Gmail)'])
    unmount()

    renderWithProviders(<SettingsPage />, { role: 'Admin', initialEntries: ['/settings?tab=security'] })
    // Invitations and AI (tracker-2-phase4-ai 9.4) are Managers only.
    expect(screen.getAllByRole('tab')).toHaveLength(7)
    expect(screen.getByRole('tab', { name: 'Security' }).getAttribute('aria-selected')).toBe('true')
    expect(screen.getByLabelText('Current password')).toBeTruthy()
    expect(screen.getAllByRole('button', { name: 'Show password' }).length).toBe(3)
  })

  it('validates the password form before calling the server', async () => {
    renderWithProviders(<SettingsPage />, { role: 'Staff', initialEntries: ['/settings?tab=security'] })
    await userEvent.click(screen.getByRole('button', { name: 'Change password' }))
    expect(screen.getByText('Enter your current password.')).toBeTruthy()
  })

  it('asks for the current password only when the email changes', async () => {
    renderWithProviders(<SettingsPage />, { role: 'Staff' })
    expect(screen.queryByLabelText(/Current password/)).toBeNull()
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'new@example.com' } })
    expect(screen.getByLabelText(/Current password/)).toBeTruthy()
  })
})

describe('Command palette', () => {
  it('filters pages, moves with arrows and opens with Enter', async () => {
    const onClose = vi.fn()
    renderWithProviders(
      <Routes>
        <Route path="/" element={<CommandPalette onClose={onClose} />} />
        <Route path="/calendar" element={<p>Calendar opened</p>} />
      </Routes>,
      { role: 'Staff' },
    )
    const input = screen.getByRole('combobox')
    expect(document.activeElement).toBe(input)
    await userEvent.type(input, 'cal')
    expect(screen.getByRole('option', { name: 'Calendar' })).toBeTruthy()
    expect(screen.queryByRole('option', { name: 'Billing' })).toBeNull()
    await userEvent.keyboard('{Enter}')
    expect(onClose).toHaveBeenCalled()
    expect(await screen.findByText('Calendar opened')).toBeTruthy()
  })

  it('searches the API after two characters and groups the results', async () => {
    state.search.mockResolvedValue({ projects: [{ type: 'project', id: 7, title: 'Alpha portal', subtitle: 'PRJ-0007' }], tasks: [], contacts: [], reminders: [] })
    renderWithProviders(<CommandPalette onClose={() => {}} />, { role: 'Staff' })
    await userEvent.type(screen.getByRole('combobox'), 'a')
    await new Promise((r) => setTimeout(r, 300))
    expect(state.search).not.toHaveBeenCalled()
    await userEvent.type(screen.getByRole('combobox'), 'l')
    await waitFor(() => expect(state.search).toHaveBeenCalledWith('al'))
    expect(await screen.findByText('Alpha portal')).toBeTruthy()
    expect(screen.getByText('Projects')).toBeTruthy()
  })

  it('shows No results and closes on Escape', async () => {
    const onClose = vi.fn()
    renderWithProviders(<CommandPalette onClose={onClose} />, { role: 'Staff' })
    await userEvent.type(screen.getByRole('combobox'), 'zz')
    state.search.mockResolvedValue({ projects: [], tasks: [], contacts: [], reminders: [] })
    expect(await screen.findByText('No results')).toBeTruthy()
    await userEvent.keyboard('{Escape}')
    expect(onClose).toHaveBeenCalled()
  })
})

describe('Quick-create menu', () => {
  it('offers only what the role may create and closes on Escape', async () => {
    renderWithProviders(<QuickCreateMenu />, { role: 'Staff' })
    const button = screen.getByRole('button', { name: 'New' })
    await userEvent.click(button)
    const items = screen.getAllByRole('menuitem').map((i) => i.textContent)
    expect(items).not.toContain('Project')
    expect(items).toContain('Reminder')
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('menu')).toBeNull()
    expect(document.activeElement).toBe(button)
  })

  it('gives Managers the Project entry', async () => {
    renderWithProviders(<QuickCreateMenu />, { role: 'CEO' })
    await userEvent.click(screen.getByRole('button', { name: 'New' }))
    expect(screen.getAllByRole('menuitem').map((i) => i.textContent)).toEqual(['Project', 'Action item', 'Leave application', 'Contact', 'Reminder', 'Announcement', 'Meeting'])
  })
})

describe('Calendar page', () => {
  it('reads the view, date and project from the URL and labels reminders with their time', () => {
    state.calendar = [
      { id: 'reminder-3', type: 'reminder', title: 'Call the client', date: '2026-12-10', time: '09:30', reminder_id: 3, status: 'Scheduled' },
      { id: 'project_deadline-7', type: 'project_deadline', title: 'Alpha portal', date: '2026-12-10', project_id: 7 },
      { id: 'project_deadline-8', type: 'project_deadline', title: 'Other project', date: '2026-12-10', project_id: 8 },
    ]
    renderWithProviders(<CalendarPage />, { initialEntries: ['/calendar?view=day&date=2026-12-10'] })
    expect(state.calendarRange).toEqual({ from: '2026-12-10', to: '2026-12-10' })
    expect(screen.getByRole('button', { name: 'Day' }).getAttribute('aria-pressed')).toBe('true')
    expect(screen.getByText('Reminder · 09:30')).toBeTruthy()
    expect(screen.getByText('Other project')).toBeTruthy()
  })

  it('filters to one project', () => {
    state.calendar = [
      { id: 'project_deadline-7', type: 'project_deadline', title: 'Alpha portal', date: '2026-12-10', project_id: 7 },
      { id: 'project_deadline-8', type: 'project_deadline', title: 'Other project', date: '2026-12-10', project_id: 8 },
    ]
    renderWithProviders(<CalendarPage />, { initialEntries: ['/calendar?view=agenda&date=2026-12-10&project=7'] })
    expect(screen.getByText('Alpha portal', { selector: 'b' })).toBeTruthy()
    expect(screen.queryByText('Other project')).toBeNull()
  })
})
